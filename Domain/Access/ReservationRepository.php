<?php

use LibreBooking\Domain\Reservation\InsufficientCreditsException;

require_once(ROOT_DIR . 'Domain/namespace.php');

class ReservationRepository implements IReservationRepository
{
    public function LoadById($reservationId)
    {
        Log::Debug('ReservationRepository::LoadById() - ReservationID: %s', $reservationId);

        return $this->Load(new GetReservationByIdCommand($reservationId));
    }

    public function LoadByReferenceNumber($referenceNumber)
    {
        Log::Debug('ReservationRepository::LoadByReferenceNumber() - ReferenceNumber: %s', $referenceNumber);

        return $this->Load(new GetReservationByReferenceNumberCommand($referenceNumber));
    }

    private function Load(SqlCommand $loadSeriesCommand)
    {
        $reader = ServiceLocator::GetDatabase()->Query($loadSeriesCommand);

        if ($reader->NumRows() != 1) {
            Log::Debug('Reservation not found');
            return null;
        }

        $series = $this->BuildSeries($reader);
        $this->PopulateInstances($series);
        $this->PopulateResources($series);
        $this->PopulateParticipants($series);
        $this->PopulateAccessories($series);
        $this->PopulateAttributeValues($series);
        $this->PopulateAttachmentIds($series);
        $this->PopulateReminders($series);
        $this->PopulateGuests($series);

        return $series;
    }

    public function Add(ReservationSeries $reservationSeries)
    {
        $database = ServiceLocator::GetDatabase();

        $seriesId = $this->InsertSeries($reservationSeries);

        $reservationSeries->SetSeriesId($seriesId);

        $instances = $reservationSeries->Instances();

        foreach ($instances as $reservation) {
            $command = new InstanceAddedEventCommand($reservation, $reservationSeries);
            $command->Execute($database);
        }
        $this->AddAttachmentsAfterSave($reservationSeries);
    }

    /** @return list<ExistingReservationSeries> Cancellation notices for skipped bookings. */
    public function Update(ExistingReservationSeries $reservationSeries): array
    {
        $removedInstances = [];
        $skippedInstances = [];
        $wholeSeries = $reservationSeries->SeriesUpdateScope() === SeriesUpdateScope::FullSeries;
        $ownerChanged = (int)$reservationSeries->OriginalUserId() !== (int)$reservationSeries->UserId();
        $resourcesChanged = false;
        $branchInstances = $reservationSeries->RequiresNewSeries() ? $reservationSeries->Instances() : [];
        $writtenInstances = [];
        foreach ($branchInstances as $instance) {
            if (!$reservationSeries->IsMarkedForDelete($instance->ReservationId())) {
                $writtenInstances[$instance->ReferenceNumber()] = $instance;
            }
        }
        foreach ($reservationSeries->GetEvents() as $event) {
            if ($event instanceof ResourceAddedEvent || $event instanceof ResourceRemovedEvent) {
                $resourcesChanged = true;
            }
            if ($event instanceof InstanceRemovedEvent && !$event->Instance()->IsNew()) {
                $removedInstances[] = $event->Instance();
                if ($event->skippedConflict) {
                    $skippedInstances[] = $event->Instance();
                }
            }
            if ($event instanceof InstanceAddedEvent || $event instanceof InstanceUpdatedEvent) {
                $instance = $event->Instance();
                if ($instance->IsNew() || !$reservationSeries->IsMarkedForDelete($instance->ReservationId())) {
                    $writtenInstances[$instance->ReferenceNumber()] = $instance;
                }
            }
        }

        $selectedWasSkipped = $reservationSeries->IsMarkedForDelete($reservationSeries->CurrentInstance()->ReservationId());
        if ($writtenInstances === [] && ($reservationSeries->RequiresNewSeries() || ($selectedWasSkipped && !array_any(
            array: $reservationSeries->Instances(),
            callback: static fn (Reservation $instance): bool => !$reservationSeries->IsMarkedForDelete($instance->ReservationId())
        )))) {
            return $removedInstances === [] ? [] : $this->PersistRemovalOnlyUpdate(
                series: $reservationSeries,
                removedInstances: $removedInstances
            );
        }

        $database = ServiceLocator::GetDatabase();
        $creditsEnabled = Configuration::Instance()->GetKey(configDef: ConfigKeys::CREDITS_ENABLED, converter: new BooleanConverter());
        $removeAttachmentsBeforeSharing = $this->RemovesAttachmentsBeforeSharing(
            series: $reservationSeries,
            writtenInstances: $writtenInstances
        );
        if ($removedInstances === [] && !$creditsEnabled && !$removeAttachmentsBeforeSharing
            && $reservationSeries->GetOriginalCreditsConsumed() == 0 && $reservationSeries->GetCreditsRequired() == 0) {
            $this->UpdateSeries($reservationSeries);
            $this->UpdateAttachmentsAfterSave(reservationSeries: $reservationSeries, database: $database);
            return [];
        }

        $originalSeriesId = $reservationSeries->SeriesId();
        $notices = [];
        try {
            $database->Transaction(function () use (
                $database,
                $reservationSeries,
                $removedInstances,
                $skippedInstances,
                $writtenInstances,
                $branchInstances,
                $wholeSeries,
                $creditsEnabled,
                $removeAttachmentsBeforeSharing,
                $ownerChanged,
                $resourcesChanged,
                &$notices
            ): void {
                $ownerId = (int)$reservationSeries->UserId();
                $originalOwnerId = (int)$reservationSeries->OriginalUserId();
                // Reservation-user inserts also lock their referenced users. Include them
                // in the same lock order so two owners can add each other without deadlocking.
                $userIds = [$originalOwnerId, $ownerId];
                foreach ($writtenInstances as $instance) {
                    array_push(
                        $userIds,
                        ...array_values($instance->AddedParticipants()),
                        ...array_values($instance->AddedInvitees())
                    );
                }
                $balances = $this->LockCreditOwners($userIds);
                [$refundableCredits, $lockedAt] = $this->LockAffectedInstances(
                    series: $reservationSeries,
                    instances: [...($wholeSeries ? $reservationSeries->_Instances() : $writtenInstances), ...$removedInstances],
                    wholeSeries: $wholeSeries,
                    checkStoredTimes: true
                );
                if ($ownerChanged || $resourcesChanged || ($creditsEnabled && $writtenInstances !== [])) {
                    $this->LockOriginalResources($reservationSeries);
                }
                // Use the same amounts for the ledger and the instance writes, even if a booking ends mid-save.
                $requiredCredits = [];
                $credited = 0.0;
                foreach ($writtenInstances as $reference => $instance) {
                    $paid = $instance->IsNew() ? 0.0 : $refundableCredits[(int)$instance->ReservationId()];
                    $requiredCredits[$reference] = $creditsEnabled
                        ? round(num: (float)$instance->GetCreditsRequired($lockedAt), precision: Reservation::CREDIT_PRECISION)
                        : (!$ownerChanged && $instance->EndDate()->GreaterThan($lockedAt) ? $paid : 0.0);
                    $credited += $paid;
                }
                $removedCredits = 0.0;
                foreach ($removedInstances as $instance) {
                    $removedCredits += $refundableCredits[(int)$instance->ReservationId()];
                }
                $required = array_sum($requiredCredits);
                $branched = $reservationSeries->RequiresNewSeries();
                if ($ownerChanged) {
                    // Transfer unchanged bookings at their stored price. For a split, only moved bookings change owner.
                    $unchangedCredits = $wholeSeries ? array_sum($refundableCredits) - $credited - $removedCredits : 0.0;
                    if ($creditsEnabled) {
                        $required += $unchangedCredits;
                    } elseif ($unchangedCredits > 0) {
                        // Unchanged rows are not written by UpdateSeries. The new owner paid nothing.
                        $database->Execute(new ClearFutureReservationCreditsCommand(
                            seriesId: $reservationSeries->SeriesId(),
                            after: $lockedAt
                        ));
                    }
                    $priorOwnerRefund = round(
                        num: $credited + $unchangedCredits + ($branched ? 0.0 : $removedCredits),
                        precision: Reservation::CREDIT_PRECISION
                    );
                    $adjustment = round(num: $required, precision: Reservation::CREDIT_PRECISION);
                } else {
                    $priorOwnerRefund = 0.0;
                    $adjustment = round(num: $required - $credited - ($branched ? 0.0 : $removedCredits), precision: Reservation::CREDIT_PRECISION);
                }
                $balance = $balances[$ownerId] ?? 0.0;
                $netDebit = round(
                    num: $adjustment - ($branched && !$ownerChanged ? $removedCredits : 0.0),
                    precision: Reservation::CREDIT_PRECISION
                );
                if ($reservationSeries->RequiresSufficientCredits() && $netDebit > 0 && $netDebit > $balance) {
                    throw new InsufficientCreditsException(Resources::GetInstance()->GetString(
                        key: 'CreditsRule',
                        args: [$required, $balance]
                    ));
                }

                $notices = $this->CancellationNotices(instances: $skippedInstances, cancelledBy: $reservationSeries->BookedBy());
                if ($priorOwnerRefund > 0) {
                    $database->Execute(new AdjustUserCreditsCommand(
                        userId: $originalOwnerId,
                        creditsToDeduct: -$priorOwnerRefund,
                        note: Resources::GetInstance()->GetString(
                            key: 'ReservationUpdatedLog',
                            args: $reservationSeries->CurrentInstance()->ReferenceNumber()
                        )
                    ));
                }

                if ($removeAttachmentsBeforeSharing) {
                    foreach ($reservationSeries->RemovedAttachmentIds() as $fileId) {
                        $database->Execute(new RemoveReservationAttachmentCommand($fileId));
                    }
                }
                $this->UpdateSeries(
                    reservationSeries: $reservationSeries,
                    creditUpdate: [
                        'adjustment' => $adjustment,
                        'refunds' => $refundableCredits,
                        'required' => $requiredCredits,
                        'branchInstances' => $branchInstances,
                    ]
                );
            });
        } catch (Throwable $exception) {
            $reservationSeries->WithSeriesId($originalSeriesId);
            throw $exception;
        }

        $this->UpdateAttachmentsAfterSave(
            reservationSeries: $reservationSeries,
            database: $database,
            removalsAlreadyPersisted: $removeAttachmentsBeforeSharing
        );
        return $notices;
    }

    /**
     * @param non-empty-list<Reservation> $removedInstances
     * @return list<ExistingReservationSeries>
     */
    private function PersistRemovalOnlyUpdate(ExistingReservationSeries $series, array $removedInstances): array
    {
        $database = ServiceLocator::GetDatabase();
        $keptInstances = array_filter(
            array: $series->_Instances(),
            callback: static fn (Reservation $instance): bool =>
                !$instance->IsNew() && !$series->IsMarkedForDelete($instance->ReservationId())
        );
        $notices = [];
        $database->Transaction(function () use ($database, $series, $removedInstances, $keptInstances, &$notices): void {
            $this->LockCreditOwners([(int)$series->OriginalUserId()]);
            [$refundableCredits] = $this->LockAffectedInstances(
                series: $series,
                instances: [...$removedInstances, ...$keptInstances],
                wholeSeries: true,
                checkStoredTimes: true
            );

            $notices = $this->CancellationNotices(instances: $removedInstances, cancelledBy: $series->BookedBy());
            $this->ExecuteEvents(
                existingReservationSeries: $series,
                lockedRefundableCredits: $refundableCredits,
                removalsOnly: true
            );
            if ($keptInstances === []) {
                $database->Execute(new DeleteSeriesCommand(
                    seriesId: $series->SeriesId(),
                    dateModified: Date::Now(),
                    lastActionBy: $series->BookedBy()?->UserId
                ));
            }
        });

        return $notices;
    }

    /**
     * Capture the saved recipients and dates before removing the bookings.
     * @param list<Reservation> $instances
     * @return list<ExistingReservationSeries>
     */
    private function CancellationNotices(array $instances, ?UserSession $cancelledBy): array
    {
        if ($instances === []) {
            return [];
        }

        $saved = $this->LoadById($instances[0]->ReservationId());
        if ($saved === null) {
            throw new RuntimeException('Reservation series changed before the update could be saved.');
        }
        $removedIds = [];
        foreach ($instances as $instance) {
            $removedIds[(int)$instance->ReservationId()] = true;
        }
        $notices = [];
        foreach ($saved->_Instances() as $instance) {
            if (isset($removedIds[(int)$instance->ReservationId()])) {
                $notices[] = $saved->CancellationNotice(instance: $instance, cancelledBy: $cancelledBy);
            }
        }
        return $notices;
    }

    /** @param Reservation[] $writtenInstances */
    private function RemovesAttachmentsBeforeSharing(ExistingReservationSeries $series, array $writtenInstances): bool
    {
        if ($series->RemovedAttachmentIds() === []) {
            return false;
        }
        $originalResourceIds = array_map(static fn (BookableResource $resource) => $resource->GetId(), $series->OriginalResources());
        if ((int)$series->OriginalUserId() !== (int)$series->UserId()
            || array_diff($series->AllResourceIds(), $originalResourceIds) !== []) {
            return true;
        }
        foreach ($writtenInstances as $instance) {
            if ($instance->AddedParticipants() !== [] || $instance->AddedInvitees() !== []) {
                return true;
            }
        }
        return false;
    }

    private function AddAttachmentsAfterSave(ReservationSeries $reservationSeries): void
    {
        // An attachment failure cannot undo the booking or its ledger entries.
        foreach ($reservationSeries->AddedAttachments() as $attachment) {
            try {
                $this->AddReservationAttachment($attachment);
            } catch (Throwable $exception) {
                $reservationSeries->MarkAttachmentChangesIncomplete();
                Log::Error(
                    'Could not add an attachment to saved reservation series %s: %s',
                    $reservationSeries->SeriesId(),
                    $exception
                );
            }
        }
    }

    private function UpdateAttachmentsAfterSave(ExistingReservationSeries $reservationSeries, Database $database, bool $removalsAlreadyPersisted = false): void
    {
        $this->AddAttachmentsAfterSave($reservationSeries);
        if ($reservationSeries->AttachmentChangesIncomplete() && !$removalsAlreadyPersisted) {
            // Keep existing files when any replacement failed.
            return;
        }
        foreach ($reservationSeries->GetEvents() as $event) {
            if ($event instanceof AttachmentRemovedEvent) {
                try {
                    $command = new AttachmentRemovedCommand($event);
                    $removed = $removalsAlreadyPersisted ? $command->RemoveFile() : $command->Execute($database);
                    if (!$removed) {
                        $reservationSeries->MarkAttachmentChangesIncomplete();
                    }
                } catch (Throwable $exception) {
                    $reservationSeries->MarkAttachmentChangesIncomplete();
                    Log::Error(
                        'Could not remove attachment %s from saved reservation series %s: %s',
                        $event->FileId(),
                        $reservationSeries->SeriesId(),
                        $exception
                    );
                }
            }
        }
    }

    /**
     * @param int[] $userIds
     * @return array<int, float>
     */
    private function LockCreditOwners(array $userIds): array
    {
        // Acquire exclusive locks before acquiring booking locks or writing the credit ledger.
        $database = ServiceLocator::GetDatabase();
        $reader = $database->Query(new LockCreditOwnersCommand(array_values(array_unique($userIds))));
        try {
            $balances = [];
            while ($row = $reader->GetRow()) {
                $balances[(int)$row[ColumnNames::USER_ID]] = (float)$row[ColumnNames::CREDIT_COUNT];
            }
            return $balances;
        } finally {
            $reader->Free();
        }
    }

    private function LockOriginalResources(ExistingReservationSeries $series): void
    {
        $expected = [];
        foreach ($series->OriginalResources() as $position => $resource) {
            $expected[(int)$resource->GetId()] = $position === 0 ? ResourceLevel::Primary : ResourceLevel::Additional;
        }
        $reader = ServiceLocator::GetDatabase()->Query(new LockReservationResourcesCommand((int)$series->SeriesId()));
        try {
            $locked = [];
            while ($row = $reader->GetRow()) {
                $locked[(int)$row[ColumnNames::RESOURCE_ID]] = (int)$row[ColumnNames::RESOURCE_LEVEL_ID];
            }
            if ($locked != $expected) {
                throw new RuntimeException('Reservation resources changed before the update could be saved.');
            }
        } finally {
            $reader->Free();
        }
    }

    /**
     * @param Reservation[] $instances
     * @return array{array<int, float>, Date} Refundable stored credits by instance ID and the time they were evaluated.
     */
    private function LockAffectedInstances(
        ExistingReservationSeries $series,
        array $instances,
        bool $wholeSeries = false,
        bool $checkStoredTimes = false
    ): array {
        $originalInstances = [];
        foreach ($instances as $instance) {
            if (!$instance->IsNew()) {
                $originalInstances[(int)$instance->ReservationId()] = $instance;
            }
        }

        $database = ServiceLocator::GetDatabase();
        $reader = $database->Query(new LockReservationInstancesCommand(
            reservationIds: array_keys($originalInstances),
            wholeSeriesId: $wholeSeries ? (int)$series->SeriesId() : null
        ));
        $refundableCredits = [];
        $now = Date::Now();
        try {
            if ($reader->NumRows() !== count($originalInstances)) {
                throw new RuntimeException('Reservation series changed before the update could be saved.');
            }
            while ($row = $reader->GetRow()) {
                $instanceId = (int)$row[ColumnNames::RESERVATION_INSTANCE_ID];
                $storedCredits = (float)$row[ColumnNames::CREDIT_COUNT];
                $original = $originalInstances[$instanceId] ?? null;
                if ((int)$row[ColumnNames::RESERVATION_SERIES_ID] !== (int)$series->SeriesId()
                    || (int)$row[ColumnNames::RESERVATION_OWNER] !== (int)$series->OriginalUserId()
                    || (int)$row[ColumnNames::RESERVATION_STATUS] === ReservationStatus::Deleted
                    || $original === null || $storedCredits !== (float)$original->GetStoredCreditsConsumed()) {
                    throw new RuntimeException('Reservation series changed before the update could be saved.');
                }
                // Repricing also writes the booking row, so compare the times loaded before editing.
                $originalTimes = $checkStoredTimes ? $original->StoredTimes() : null;
                if ($originalTimes !== null && $originalTimes !== [
                    $row[ColumnNames::RESERVATION_START],
                    $row[ColumnNames::RESERVATION_END],
                    $row[ColumnNames::CHECKIN_DATE],
                    $row[ColumnNames::CHECKOUT_DATE],
                    $row[ColumnNames::PREVIOUS_END_DATE],
                ]) {
                    throw new RuntimeException('Reservation series changed before the update could be saved.');
                }
                $savedEnd = Date::FromDatabase($row[ColumnNames::RESERVATION_END]);
                $refundableCredits[$instanceId] = $savedEnd->GreaterThan($now) ? $storedCredits : 0.0;
            }
        } finally {
            $reader->Free();
        }
        return [$refundableCredits, $now];
    }

    /** @param array{adjustment: float, refunds: array<int, float>, required: array<string, float>, branchInstances: Reservation[]}|null $creditUpdate */
    private function UpdateSeries(ExistingReservationSeries $reservationSeries, ?array $creditUpdate = null): void
    {
        $database = ServiceLocator::GetDatabase();

        if ($reservationSeries->RequiresNewSeries()) {
            $currentId = $reservationSeries->SeriesId();
            $newSeriesId = $this->InsertSeries(reservationSeries: $reservationSeries, lockedCreditAdjustment: $creditUpdate['adjustment'] ?? null);
            Log::Debug('Series branched from seriesId: %s to seriesId: %s', $currentId, $newSeriesId);

            $reservationSeries->SetSeriesId($newSeriesId);

            /** @var Reservation $instance */
            foreach ($creditUpdate['branchInstances'] ?? $reservationSeries->Instances() as $instance) {
                if ($creditUpdate !== null && $reservationSeries->IsMarkedForDelete($instance->ReservationId())) {
                    continue;
                }
                $updateReservationCommand = new UpdateReservationCommand(
                    referenceNumber: $instance->ReferenceNumber(),
                    seriesId: $newSeriesId,
                    startDate: $instance->StartDate(),
                    endDate: $instance->EndDate(),
                    checkinDate: $instance->CheckinDate(),
                    checkoutDate: $instance->CheckoutDate(),
                    previousEndDate: $instance->PreviousEndDate(),
                    credits: $creditUpdate['required'][$instance->ReferenceNumber()] ?? $instance->GetCreditsRequired()
                );

                $database->Execute($updateReservationCommand);
            }
        } else {
            Log::Debug('Updating existing series (seriesId: %s)', $reservationSeries->SeriesId());

            $updateSeries = new UpdateReservationSeriesCommand(
                $reservationSeries->SeriesId(),
                $reservationSeries->Title(),
                $reservationSeries->Description(),
                $reservationSeries->RepeatOptions()->RepeatType(),
                $reservationSeries->RepeatOptions()->ConfigurationString(),
                Date::Now(),
                $reservationSeries->StatusId(),
                $reservationSeries->UserId(),
                $reservationSeries->GetAllowParticipation(),
                $reservationSeries->BookedBy()->UserId
            );

            $database->Execute($updateSeries);

            $creditsToDeduct = $creditUpdate['adjustment']
                ?? ($reservationSeries->GetCreditsRequired() - $reservationSeries->GetOriginalCreditsConsumed());

            Log::Debug(
                'CREDITS - Reservation update adjusting credits for user %s by %s. Required %s, consumed %s',
                $reservationSeries->UserId(),
                $creditsToDeduct,
                $reservationSeries->GetCreditsRequired(),
                $reservationSeries->GetCreditsConsumed()
            );

            if ($creditsToDeduct != 0) {
                try {
                    $adjustCreditsCommand = new AdjustUserCreditsCommand($reservationSeries->UserId(), $creditsToDeduct, Resources::GetInstance()->GetString('ReservationUpdatedLog', $reservationSeries->CurrentInstance()->ReferenceNumber()));

                    $database->Execute($adjustCreditsCommand);
                } catch (Exception $ex) {
                    if ($creditUpdate !== null) {
                        throw $ex;
                    }
                }
            }
        }

        $this->ExecuteEvents(
            existingReservationSeries: $reservationSeries,
            lockedRefundableCredits: $creditUpdate['refunds'] ?? null,
            lockedRequiredCredits: $creditUpdate['required'] ?? [],
            deferAttachments: true
        );
    }

    /**
     * @param ReservationSeries $reservationSeries
     * @return int newly created series_id
     */
    private function InsertSeries(ReservationSeries $reservationSeries, ?float $lockedCreditAdjustment = null)
    {
        $database = ServiceLocator::GetDatabase();

        $insertReservationSeries = new AddReservationSeriesCommand(
            Date::Now(),
            $reservationSeries->Title(),
            $reservationSeries->Description(),
            $reservationSeries->RepeatOptions()->RepeatType(),
            $reservationSeries->RepeatOptions()->ConfigurationString(),
            ReservationTypes::Reservation,
            $reservationSeries->StatusId(),
            $reservationSeries->UserId(),
            $reservationSeries->GetAllowParticipation(),
            $reservationSeries->TermsAcceptanceDate(),
            $reservationSeries->BookedBy()->UserId
        );

        $reservationSeriesId = $database->ExecuteInsert($insertReservationSeries);

        $reservationSeries->WithSeriesId($reservationSeriesId);

        $insertReservationResource = new AddReservationResourceCommand($reservationSeriesId, $reservationSeries->ResourceId(), ResourceLevel::Primary);

        $database->Execute($insertReservationResource);

        foreach ($reservationSeries->AdditionalResources() as $resource) {
            $insertReservationResource = new AddReservationResourceCommand($reservationSeriesId, $resource->GetResourceId(), ResourceLevel::Additional);

            $database->Execute($insertReservationResource);
        }

        foreach ($reservationSeries->Accessories() as $accessory) {
            $insertAccessory = new AddReservationAccessoryCommand($accessory->AccessoryId, $accessory->QuantityReserved, $reservationSeriesId);
            $database->Execute($insertAccessory);
        }

        foreach ($reservationSeries->AttributeValues() as $attribute) {
            $insertAttributeValue = new AddAttributeValueCommand(
                $attribute->AttributeId,
                $attribute->Value,
                $reservationSeriesId,
                CustomAttributeCategory::RESERVATION
            );
            $database->Execute($insertAttributeValue);
        }

        if ($reservationSeries->GetStartReminder()->Enabled()) {
            $reminder = $reservationSeries->GetStartReminder();
            $insertAccessory = new AddReservationReminderCommand($reservationSeriesId, $reminder->MinutesPrior(), ReservationReminderType::Start);
            $database->Execute($insertAccessory);
        }

        if ($reservationSeries->GetEndReminder()->Enabled()) {
            $reminder = $reservationSeries->GetEndReminder();
            $insertAccessory = new AddReservationReminderCommand($reservationSeriesId, $reminder->MinutesPrior(), ReservationReminderType::End);
            $database->Execute($insertAccessory);
        }

        $creditsConsumed = $reservationSeries->GetCreditsConsumed();
        $creditsToDeduct = $lockedCreditAdjustment ?? ($reservationSeries->GetCreditsRequired() - $creditsConsumed);

        Log::Debug(
            'CREDITS - Reservation update adjusting credits for user %s by %s. Required %s, consumed %s',
            $reservationSeries->UserId(),
            $creditsToDeduct,
            $reservationSeries->GetCreditsRequired(),
            $creditsConsumed
        );

        if ($creditsToDeduct != 0) {
            try {
                $adjustCreditsCommand = new AdjustUserCreditsCommand($reservationSeries->UserId(), $creditsToDeduct, Resources::GetInstance()->GetString('ReservationCreatedLog', $reservationSeries->CurrentInstance()->ReferenceNumber()));
                $database->Execute($adjustCreditsCommand);
            } catch (Exception $ex) {
                if ($lockedCreditAdjustment !== null) {
                    throw $ex;
                }
            }
        }

        return $reservationSeriesId;
    }

    public function Delete(ExistingReservationSeries $existingReservationSeries)
    {
        $wholeSeries = false;
        $instances = [];
        foreach ($existingReservationSeries->GetEvents() as $event) {
            if ($event instanceof SeriesDeletedEvent) {
                $wholeSeries = true;
                $instances = $existingReservationSeries->_Instances();
                break;
            }
            if ($event instanceof InstanceRemovedEvent) {
                $instances[] = $event->Instance();
            }
        }

        $database = ServiceLocator::GetDatabase();
        $delete = function () use ($database, $existingReservationSeries, $instances, $wholeSeries): void {
            $this->LockCreditOwners([(int)$existingReservationSeries->UserId()]);
            $refundableCredits = [];
            if ($instances !== []) {
                [$refundableCredits] = $this->LockAffectedInstances(series: $existingReservationSeries, instances: $instances, wholeSeries: $wholeSeries);
            }
            $this->ExecuteEvents($existingReservationSeries);

            $creditAdjustment = -array_sum($refundableCredits);
            if ($creditAdjustment != 0) {
                Log::Debug('CREDITS - Reservation delete adjusting credits for user %s by %s', $existingReservationSeries->UserId(), $creditAdjustment);
                $database->Execute(new AdjustUserCreditsCommand(
                    userId: $existingReservationSeries->UserId(),
                    creditsToDeduct: $creditAdjustment,
                    note: Resources::GetInstance()->GetString(
                        key: 'ReservationDeletedLog',
                        args: $existingReservationSeries->CurrentInstance()->ReferenceNumber()
                    )
                ));
            }
        };
        if ($database->IsInTransaction()) {
            // A blackout edit can own the transaction for its conflicting reservations.
            $delete();
        } else {
            $database->Transaction($delete);
        }
    }

    /**
     * @param array<int, float>|null $lockedRefundableCredits
     * @param array<string, float> $lockedRequiredCredits
     */
    private function ExecuteEvents(
        ExistingReservationSeries $existingReservationSeries,
        ?array $lockedRefundableCredits = null,
        array $lockedRequiredCredits = [],
        bool $deferAttachments = false,
        bool $removalsOnly = false
    ) {
        $database = ServiceLocator::GetDatabase();
        $events = $existingReservationSeries->GetEvents();

        foreach ($events as $event) {
            if ($removalsOnly && !($event instanceof InstanceRemovedEvent)) {
                continue;
            }
            if ($deferAttachments && $event instanceof AttachmentRemovedEvent) {
                continue;
            }
            if ($lockedRefundableCredits !== null && $event instanceof InstanceRemovedEvent) {
                $instance = $event->Instance();
                if (!$instance->IsNew()) {
                    $deleted = $database->ExecuteAffectedRows(new RemoveReservationByIdCommand($instance->ReservationId()));
                    if ($deleted !== 1) {
                        throw new RuntimeException('Reservation series changed before the update could be saved.');
                    }
                    // All Instances already reconciles the whole series in UpdateSeries().
                    $creditsToRefund = $lockedRefundableCredits[(int)$instance->ReservationId()];
                    if (($removalsOnly || $existingReservationSeries->RequiresNewSeries()) && $creditsToRefund > 0) {
                        $database->Execute(new AdjustUserCreditsCommand(
                            userId: $existingReservationSeries->OriginalUserId(),
                            creditsToDeduct: -$creditsToRefund,
                            note: Resources::GetInstance()->GetString(key: 'ReservationUpdatedLog', args: $instance->ReferenceNumber())
                        ));
                    }
                }
                continue;
            }
            if ($lockedRefundableCredits !== null && $event instanceof InstanceUpdatedEvent
                && $existingReservationSeries->IsMarkedForDelete($event->Instance()->ReservationId())) {
                continue;
            }

            if ($event instanceof InstanceAddedEvent || $event instanceof InstanceUpdatedEvent) {
                $instance = $event->Instance();
                $credits = $lockedRequiredCredits[$instance->ReferenceNumber()] ?? null;
                $command = $event instanceof InstanceAddedEvent
                    ? new InstanceAddedEventCommand(instance: $instance, series: $existingReservationSeries, creditsRequired: $credits)
                    : new InstanceUpdatedEventCommand(instance: $instance, series: $existingReservationSeries, creditsRequired: $credits);
            } else {
                $command = $this->GetReservationCommand($event, $existingReservationSeries);
            }

            if ($command != null) {
                $command->Execute($database);
            }
        }
    }

    /**
     * @param SeriesEvent $event
     * @param ExistingReservationSeries $series
     */
    private function GetReservationCommand($event, $series): ?EventCommand
    {
        return ReservationEventMapper::Instance()->Map($event, $series);
    }

    /// LOAD BY ID HELPER FUNCTIONS

    /**
     * @param IReader $reader
     * @return ExistingReservationSeries
     */
    private function BuildSeries($reader)
    {
        $series = new ExistingReservationSeries();
        if ($row = $reader->GetRow()) {
            $seriesId = $row[ColumnNames::SERIES_ID];
            $repeatType = $row[ColumnNames::REPEAT_TYPE];
            $configurationString = $row[ColumnNames::REPEAT_OPTIONS];

            $repeatDates = [];
            if ($repeatType == RepeatType::Custom) {
                $getRepeatDates = new GetReservationRepeatDatesCommand($seriesId);
                $repeatReader = ServiceLocator::GetDatabase()->Query($getRepeatDates);
                while ($repeatRow = $repeatReader->GetRow()) {
                    $repeatDates[] = Date::FromDatabase($repeatRow[ColumnNames::RESERVATION_START]);
                }
                $repeatReader->Free();
            }
            $repeatOptions = $this->BuildRepeatOptions($repeatType, $configurationString, $repeatDates);
            $series->WithRepeatOptions($repeatOptions);

            $title = $row[ColumnNames::RESERVATION_TITLE];
            $description = $row[ColumnNames::RESERVATION_DESCRIPTION];

            $series->WithId($seriesId);
            $series->WithTitle($title);
            $series->WithDescription($description);
            $series->WithOwner($row[ColumnNames::RESERVATION_OWNER]);
            $series->WithStatus($row[ColumnNames::RESERVATION_STATUS]);
            $series->AllowParticipation($row[ColumnNames::RESERVATION_ALLOW_PARTICIPATION]);

            $startDate = Date::FromDatabase($row[ColumnNames::RESERVATION_START]);
            $endDate = Date::FromDatabase($row[ColumnNames::RESERVATION_END]);
            $duration = new DateRange($startDate, $endDate);

            $instance = new Reservation($series, $duration, $row[ColumnNames::RESERVATION_INSTANCE_ID], $row[ColumnNames::REFERENCE_NUMBER]);
            $instance->WithCheckin(Date::FromDatabase($row[ColumnNames::CHECKIN_DATE]), Date::FromDatabase($row[ColumnNames::CHECKOUT_DATE]));
            $instance->WithPreviousEndDate(Date::FromDatabase($row[ColumnNames::PREVIOUS_END_DATE] ?? null));
            $instance->CaptureStoredTimes();
            $instance->WithCreditsConsumed($row[ColumnNames::CREDIT_COUNT]);
            $instance->SetCreditsRequired($row[ColumnNames::CREDIT_COUNT]);

            $series->WithCurrentInstance($instance);
        }
        $reader->Free();

        return $series;
    }

    private function PopulateInstances(ExistingReservationSeries $series)
    {
        // get all series instances
        $getInstancesCommand = new GetReservationSeriesInstances($series->SeriesId());
        $reader = ServiceLocator::GetDatabase()->Query($getInstancesCommand);
        while ($row = $reader->GetRow()) {
            $start = Date::FromDatabase($row[ColumnNames::RESERVATION_START]);
            $end = Date::FromDatabase($row[ColumnNames::RESERVATION_END]);

            $reservation = new Reservation(
                $series,
                new DateRange($start, $end),
                $row[ColumnNames::RESERVATION_INSTANCE_ID],
                $row[ColumnNames::REFERENCE_NUMBER]
            );
            $reservation->WithCheckin(Date::FromDatabase($row[ColumnNames::CHECKIN_DATE]), Date::FromDatabase($row[ColumnNames::CHECKOUT_DATE]));
            $reservation->WithPreviousEndDate(Date::FromDatabase($row[ColumnNames::PREVIOUS_END_DATE] ?? null));
            $reservation->CaptureStoredTimes();
            $reservation->WithCreditsConsumed($row[ColumnNames::CREDIT_COUNT]);
            $reservation->SetCreditsRequired($row[ColumnNames::CREDIT_COUNT]);

            $series->WithInstance($reservation);
        }
        $reader->Free();
    }

    private function PopulateResources(ExistingReservationSeries $series)
    {
        // get all reservation resources
        $getResourcesCommand = new GetReservationResourcesCommand($series->SeriesId());
        $reader = ServiceLocator::GetDatabase()->Query($getResourcesCommand);

        while ($row = $reader->GetRow()) {
            $resource = BookableResource::Create($row);
            if ($row[ColumnNames::RESOURCE_LEVEL_ID] == ResourceLevel::Primary) {
                $series->WithPrimaryResource($resource);
            } else {
                $series->WithResource($resource);
            }
            $attributeCommand = new GetAttributeValuesCommand(
                $resource->GetId(),
                CustomAttributeCategory::RESOURCE
            );
            $attributeReader = ServiceLocator::GetDatabase()->Query($attributeCommand);
            while ($attributeRow = $attributeReader->GetRow()) {
                $resource->WithAttribute(new AttributeValue(
                    $attributeRow[ColumnNames::ATTRIBUTE_ID],
                    $attributeRow[ColumnNames::ATTRIBUTE_VALUE]
                ));
            }
            $attributeReader->Free();
        }
        $reader->Free();
    }

    private function PopulateParticipants(ExistingReservationSeries $series)
    {
        $getSeriesParticipants = new GetReservationSeriesParticipantsCommand($series->SeriesId());

        $reader = ServiceLocator::GetDatabase()->Query($getSeriesParticipants);
        while ($row = $reader->GetRow()) {
            if ($row[ColumnNames::RESERVATION_USER_LEVEL] == ReservationUserLevel::PARTICIPANT) {
                $series->GetInstance($row[ColumnNames::REFERENCE_NUMBER])->WithParticipant($row[ColumnNames::USER_ID]);
            }
            if ($row[ColumnNames::RESERVATION_USER_LEVEL] == ReservationUserLevel::INVITEE) {
                $series->GetInstance($row[ColumnNames::REFERENCE_NUMBER])->WithInvitee($row[ColumnNames::USER_ID]);
            }
        }
        $reader->Free();
    }

    private function PopulateGuests(ExistingReservationSeries $series)
    {
        $getSeriesGuests = new GetReservationSeriesGuestsCommand($series->SeriesId());

        $reader = ServiceLocator::GetDatabase()->Query($getSeriesGuests);
        while ($row = $reader->GetRow()) {
            if ($row[ColumnNames::RESERVATION_USER_LEVEL] == ReservationUserLevel::PARTICIPANT) {
                $series->GetInstance($row[ColumnNames::REFERENCE_NUMBER])->WithParticipatingGuest($row[ColumnNames::EMAIL]);
            }
            if ($row[ColumnNames::RESERVATION_USER_LEVEL] == ReservationUserLevel::INVITEE) {
                $series->GetInstance($row[ColumnNames::REFERENCE_NUMBER])->WithInvitedGuest($row[ColumnNames::EMAIL]);
            }
        }
        $reader->Free();
    }

    private function PopulateAccessories(ExistingReservationSeries $series)
    {
        $getResourcesCommand = new GetReservationAccessoriesCommand($series->SeriesId());
        $reader = ServiceLocator::GetDatabase()->Query($getResourcesCommand);
        while ($row = $reader->GetRow()) {
            $series->WithAccessory(new ReservationAccessory($row[ColumnNames::ACCESSORY_ID], $row[ColumnNames::QUANTITY]));
        }
        $reader->Free();
    }

    private function PopulateAttributeValues(ExistingReservationSeries $series)
    {
        $getAttributes = new GetAttributeValuesCommand($series->SeriesId(), CustomAttributeCategory::RESERVATION);
        $reader = ServiceLocator::GetDatabase()->Query($getAttributes);
        while ($row = $reader->GetRow()) {
            $series->WithAttribute(new AttributeValue($row[ColumnNames::ATTRIBUTE_ID], $row[ColumnNames::ATTRIBUTE_VALUE]));
        }
        $reader->Free();
    }

    private function PopulateAttachmentIds(ExistingReservationSeries $series)
    {
        $getAttachments = new GetReservationAttachmentsCommand($series->SeriesId());
        $reader = ServiceLocator::GetDatabase()->Query($getAttachments);
        while ($row = $reader->GetRow()) {
            $series->WithAttachment($row[ColumnNames::FILE_ID], $row[ColumnNames::FILE_EXTENSION]);
        }
        $reader->Free();
    }

    private function PopulateReminders(ExistingReservationSeries $series)
    {
        $getReminders = new GetReservationReminders($series->SeriesId());
        $reader = ServiceLocator::GetDatabase()->Query($getReminders);
        while ($row = $reader->GetRow()) {
            $reminder = ReservationReminder::FromMinutes($row[ColumnNames::REMINDER_MINUTES_PRIOR]);
            if ($row[ColumnNames::REMINDER_TYPE] == ReservationReminderType::Start) {
                $series->WithStartReminder($reminder);
            } else {
                $series->WithEndReminder($reminder);
            }
        }
        $reader->Free();
    }

    private function BuildRepeatOptions($repeatType, $configurationString, $repeatDates)
    {
        $configuration = RepeatConfiguration::Create($repeatType, $configurationString);
        $factory = new RepeatOptionsFactory();
        return $factory->Create(
            $repeatType,
            $configuration->Interval,
            $configuration->TerminationDate,
            $configuration->Weekdays,
            $configuration->MonthlyType,
            $repeatDates
        );
    }

    // LOAD BY ID HELPER FUNCTIONS END

    /**
     * @param $attachmentFileId int
     */
    public function LoadReservationAttachment($attachmentFileId): ?ReservationAttachment
    {
        $command = new GetReservationAttachmentCommand($attachmentFileId);
        $reader = ServiceLocator::GetDatabase()->Query($command);

        if ($row = $reader->GetRow()) {
            $fileId = $row[ColumnNames::FILE_ID];
            $extension = $row[ColumnNames::FILE_EXTENSION];
            $fileSystem = ServiceLocator::GetFileSystem();
            $contents = $fileSystem->GetFileContents($fileSystem->GetReservationAttachmentsPath() . "$fileId.$extension");
            $attachment = ReservationAttachment::Create(
                $row[ColumnNames::FILE_NAME],
                $row[ColumnNames::FILE_TYPE],
                $row[ColumnNames::FILE_SIZE],
                $contents,
                $row[ColumnNames::FILE_EXTENSION],
                $row[ColumnNames::SERIES_ID]
            );
            $attachment->WithFileId($fileId);

            return $attachment;
        }

        return null;
    }

    /**
     * @param $attachmentFile ReservationAttachment
     * @return int
     */
    public function AddReservationAttachment(ReservationAttachment $attachmentFile)
    {
        $command = new AddReservationAttachmentCommand(
            $attachmentFile->FileName(),
            $attachmentFile->FileType(),
            $attachmentFile->FileSize(),
            $attachmentFile->FileExtension(),
            $attachmentFile->SeriesId()
        );
        $database = ServiceLocator::GetDatabase();
        $fileSystem = ServiceLocator::GetFileSystem();
        $extension = $attachmentFile->FileExtension();
        $path = $fileSystem->GetReservationAttachmentsPath();
        $id = 0;
        try {
            $database->Transaction(function () use ($attachmentFile, $command, $database, $extension, $fileSystem, $path, &$id): void {
                $id = $database->ExecuteInsert($command);
                if (!$fileSystem->Save(path: $path, fileName: "$id.$extension", fileContents: $attachmentFile->FileContents())) {
                    throw new RuntimeException('Could not write the reservation attachment.');
                }
            });
        } catch (Throwable $exception) {
            if ($id !== 0) {
                try {
                    $file = $path . "$id.$extension";
                    // A connection error while committing can leave the metadata committed.
                    if ($fileSystem->Exists($file)) {
                        $reader = $database->Query(new GetReservationAttachmentCommand($id));
                        $registered = $reader->NumRows() > 0;
                        $reader->Free();
                        if (!$registered) {
                            $fileSystem->RemoveFile($file);
                        }
                    }
                } catch (Throwable $cleanupError) {
                    Log::Error('Could not check or clean up attachment %s: %s', $id, $cleanupError);
                }
            }
            throw $exception;
        }
        $attachmentFile->WithFileId($id);

        return $id;
    }

    /**
     * @return ReservationColorRule[]
     */
    public function GetReservationColorRules()
    {
        $command = new GetReservationColorRulesCommand();
        $reader = ServiceLocator::GetDatabase()->Query($command);

        $rules = [];
        while ($row = $reader->GetRow()) {
            $rules[] = ReservationColorRule::FromRow($row);
        }

        return $rules;
    }

    public function GetReservationColorRule($ruleId)
    {
        $command = new GetReservationColorRuleCommand($ruleId);
        $reader = ServiceLocator::GetDatabase()->Query($command);

        $rule = null;
        if ($row = $reader->GetRow()) {
            $rule = ReservationColorRule::FromRow($row);
        }

        return $rule;
    }

    public function AddReservationColorRule(ReservationColorRule $rule)
    {
        $command = new AddReservationColorRuleCommand($rule->AttributeType, $rule->Color, $rule->ComparisonType, $rule->RequiredValue, $rule->AttributeId);
        $id = ServiceLocator::GetDatabase()->ExecuteInsert($command);
        $rule->Id = $id;

        return $id;
    }

    public function DeleteReservationColorRule(ReservationColorRule $rule)
    {
        $command = new DeleteReservationColorRuleCommand($rule->Id);
        ServiceLocator::GetDatabase()->Execute($command);
    }
}

class ReservationEventMapper
{
    private $buildMethods = [];
    private static $instance;

    private function __construct()
    {
        $this->buildMethods['SeriesDeletedEvent'] = 'BuildDeleteSeriesCommand';
        $this->buildMethods['OwnerChangedEvent'] = 'OwnerChangedCommand';

        $this->buildMethods['InstanceAddedEvent'] = 'BuildAddReservationCommand';
        $this->buildMethods['InstanceRemovedEvent'] = 'BuildRemoveReservationCommand';
        $this->buildMethods['InstanceUpdatedEvent'] = 'BuildUpdateReservationCommand';

        $this->buildMethods['ResourceRemovedEvent'] = 'BuildRemoveResourceCommand';
        $this->buildMethods['ResourceAddedEvent'] = 'BuildAddResourceCommand';

        $this->buildMethods['AccessoryAddedEvent'] = 'BuildAddAccessoryCommand';
        $this->buildMethods['AccessoryRemovedEvent'] = 'BuildRemoveAccessoryCommand';

        $this->buildMethods['AttributeAddedEvent'] = 'BuildAddAttributeCommand';
        $this->buildMethods['AttributeRemovedEvent'] = 'BuildRemoveAttributeCommand';

        $this->buildMethods['AttachmentRemovedEvent'] = 'BuildAttachmentRemovedEvent';

        $this->buildMethods['ReminderAddedEvent'] = 'BuildReminderAddedEvent';
        $this->buildMethods['ReminderRemovedEvent'] = 'BuildReminderRemovedEvent';
    }

    /**
     * @static
     * @return ReservationEventMapper
     */
    public static function Instance()
    {
        if (!isset(self::$instance)) {
            self::$instance = new ReservationEventMapper();
        }

        return self::$instance;
    }

    /**
     * @param $event mixed
     * @param $series ExistingReservationSeries
     */
    public function Map($event, ExistingReservationSeries $series): ?EventCommand
    {
        $eventType = get_class($event);
        if (!isset($this->buildMethods[$eventType])) {
            Log::Debug('No command event mapper found for event %s', $eventType);
            return null;
        }

        $method = $this->buildMethods[$eventType];
        return $this->$method($event, $series);
    }

    private function BuildDeleteSeriesCommand(SeriesDeletedEvent $event)
    {
        return new DeleteSeriesEventCommand($event->Series());
    }

    private function BuildAddReservationCommand(InstanceAddedEvent $event, ExistingReservationSeries $series)
    {
        return new InstanceAddedEventCommand($event->Instance(), $series);
    }

    private function BuildRemoveReservationCommand(InstanceRemovedEvent $event, ExistingReservationSeries $series)
    {
        return new InstanceRemovedEventCommand($event->Instance(), $series);
    }

    private function BuildUpdateReservationCommand(InstanceUpdatedEvent $event, ExistingReservationSeries $series)
    {
        return new InstanceUpdatedEventCommand($event->Instance(), $series);
    }

    private function BuildRemoveResourceCommand(ResourceRemovedEvent $event, ExistingReservationSeries $series)
    {
        return new EventCommand(new RemoveReservationResourceCommand($series->SeriesId(), $event->ResourceId()), $series);
    }

    private function BuildAddResourceCommand(ResourceAddedEvent $event, ExistingReservationSeries $series)
    {
        return new EventCommand(new AddReservationResourceCommand($series->SeriesId(), $event->ResourceId(), $event->ResourceLevel()), $series);
    }

    private function BuildAddAccessoryCommand(AccessoryAddedEvent $event, ExistingReservationSeries $series)
    {
        return new EventCommand(new AddReservationAccessoryCommand($event->AccessoryId(), $event->Quantity(), $series->SeriesId()), $series);
    }

    private function BuildRemoveAccessoryCommand(AccessoryRemovedEvent $event, ExistingReservationSeries $series)
    {
        return new EventCommand(new RemoveReservationAccessoryCommand($series->SeriesId(), $event->AccessoryId()), $series);
    }

    private function BuildAddAttributeCommand(AttributeAddedEvent $event, ExistingReservationSeries $series)
    {
        return new EventCommand(
            new AddAttributeValueCommand($event->AttributeId(), $event->Value(), $series->SeriesId(), CustomAttributeCategory::RESERVATION),
            $series
        );
    }

    private function BuildRemoveAttributeCommand(AttributeRemovedEvent $event, ExistingReservationSeries $series)
    {
        return new EventCommand(new RemoveAttributeValueCommand($event->AttributeId(), $series->SeriesId()), $series);
    }

    private function OwnerChangedCommand(OwnerChangedEvent $event, ExistingReservationSeries $series)
    {
        return new OwnerChangedEventCommand($event);
    }

    private function BuildAttachmentRemovedEvent(AttachmentRemovedEvent $event, ExistingReservationSeries $series)
    {
        return new AttachmentRemovedCommand($event);
    }

    private function BuildReminderAddedEvent(ReminderAddedEvent $event, ExistingReservationSeries $series)
    {
        return new ReminderAddedCommand($event);
    }

    private function BuildReminderRemovedEvent(ReminderRemovedEvent $event, ExistingReservationSeries $series)
    {
        return new EventCommand(new RemoveReservationReminderCommand($series->SeriesId(), $event->ReminderType()), $series);
    }
}

class EventCommand
{
    /**
     * @var ISqlCommand
     */
    private $command;

    protected ReservationSeries $series;

    public function __construct(ISqlCommand $command, ExistingReservationSeries $series)
    {
        $this->command = $command;
        $this->series = $series;
    }

    public function Execute(Database $database)
    {
        // The base constructor requires an ExistingReservationSeries; subclasses
        // that store a plain ReservationSeries override Execute().
        if ($this->series instanceof ExistingReservationSeries && $this->series->RequiresNewSeries()) {
            return;
        }

        $database->Execute($this->command);
    }
}

class DeleteSeriesEventCommand extends EventCommand
{
    public function __construct(ExistingReservationSeries $series)
    {
        $this->series = $series;
    }

    public function Execute(Database $database)
    {
        $deletedBy = $this->series->BookedBy();
        $database->Execute(new DeleteSeriesCommand($this->series->SeriesId(), Date::Now(), !empty($deletedBy) ? $deletedBy->UserId : null));
    }
}

class InstanceRemovedEventCommand extends EventCommand
{
    /**
     * @var Reservation
     */
    private $instance;

    public function __construct(Reservation $instance, ReservationSeries $series)
    {
        $this->instance = $instance;
        $this->series = $series;
    }

    public function Execute(Database $database)
    {
        $database->Execute(new RemoveReservationCommand($this->instance->ReferenceNumber()));
    }
}

class InstanceAddedEventCommand extends EventCommand
{
    /**
     * @var Reservation
     */
    private $instance;

    public function __construct(Reservation $instance, ReservationSeries $series, private readonly ?float $creditsRequired = null)
    {
        $this->instance = $instance;
        $this->series = $series;
    }

    public function Execute(Database $database)
    {
        $insertReservation = new AddReservationCommand(
            startDate: $this->instance->StartDate(),
            endDateUtc: $this->instance->EndDate(),
            referenceNumber: $this->instance->ReferenceNumber(),
            seriesId: $this->series->SeriesId(),
            credits: $this->creditsRequired ?? $this->instance->GetCreditsRequired()
        );

        $reservationId = $database->ExecuteInsert($insertReservation);
        //
        //        if ($reservationId <= 0)
        //        {
        //            $database->Execute(new DeleteSeriesPermanantCommand($this->series->SeriesId()));
        //            Log::Error("Could not insert reservation because there were conflicts. Command: %s", $insertReservation);
        //            throw new Exception("Could not insert reservation - conflicting times");
        //        }
        $insertReservationUser = new AddReservationUserCommand($reservationId, $this->series->UserId(), ReservationUserLevel::OWNER);

        $database->Execute($insertReservationUser);

        foreach ($this->instance->AddedParticipants() as $participantId) {
            $insertReservationUser = new AddReservationUserCommand($reservationId, $participantId, ReservationUserLevel::PARTICIPANT);

            $database->Execute($insertReservationUser);
        }

        foreach ($this->instance->AddedInvitees() as $inviteeId) {
            $insertReservationUser = new AddReservationUserCommand($reservationId, $inviteeId, ReservationUserLevel::INVITEE);

            $database->Execute($insertReservationUser);
        }


        foreach ($this->instance->AddedInvitedGuests() as $guest) {
            $insertReservationGuest = new AddReservationGuestCommand($reservationId, $guest, ReservationUserLevel::INVITEE);

            $database->Execute($insertReservationGuest);
        }

        foreach ($this->instance->AddedParticipatingGuests() as $guest) {
            $insertReservationGuest = new AddReservationGuestCommand($reservationId, $guest, ReservationUserLevel::PARTICIPANT);

            $database->Execute($insertReservationGuest);
        }
    }
}

class InstanceUpdatedEventCommand extends EventCommand
{
    /**
     * @var Reservation
     */
    private $instance;

    public function __construct(Reservation $instance, ExistingReservationSeries $series, private readonly ?float $creditsRequired = null)
    {
        $this->instance = $instance;
        $this->series = $series;
    }

    public function Execute(Database $database)
    {
        $instanceId = $this->instance->ReservationId();
        $updateReservationCommand = new UpdateReservationCommand(
            referenceNumber: $this->instance->ReferenceNumber(),
            seriesId: $this->series->SeriesId(),
            startDate: $this->instance->StartDate(),
            endDate: $this->instance->EndDate(),
            checkinDate: $this->instance->CheckinDate(),
            checkoutDate: $this->instance->CheckoutDate(),
            previousEndDate: $this->instance->PreviousEndDate(),
            credits: $this->creditsRequired ?? $this->instance->GetCreditsRequired()
        );

        $database->Execute($updateReservationCommand);

        foreach ($this->instance->RemovedParticipants() as $participantId) {
            $removeReservationUser = new RemoveReservationUserCommand($instanceId, $participantId);

            $database->Execute($removeReservationUser);
        }

        foreach ($this->instance->RemovedInvitees() as $inviteeId) {
            $insertReservationUser = new RemoveReservationUserCommand($instanceId, $inviteeId);

            $database->Execute($insertReservationUser);
        }

        foreach ($this->instance->RemovedInvitedGuests() as $guest) {
            $removeReservationGuest = new RemoveReservationGuestCommand($instanceId, $guest);

            $database->Execute($removeReservationGuest);
        }

        foreach ($this->instance->RemovedParticipatingGuests() as $guest) {
            $removeReservationGuest = new RemoveReservationGuestCommand($instanceId, $guest);

            $database->Execute($removeReservationGuest);
        }

        foreach ($this->instance->AddedParticipants() as $participantId) {
            $insertReservationUser = new AddReservationUserCommand($instanceId, $participantId, ReservationUserLevel::PARTICIPANT);

            $database->Execute($insertReservationUser);
        }

        foreach ($this->instance->AddedInvitees() as $inviteeId) {
            $insertReservationUser = new AddReservationUserCommand($instanceId, $inviteeId, ReservationUserLevel::INVITEE);

            $database->Execute($insertReservationUser);
        }

        foreach ($this->instance->AddedInvitedGuests() as $guest) {
            $insertReservationGuest = new AddReservationGuestCommand($instanceId, $guest, ReservationUserLevel::INVITEE);

            $database->Execute($insertReservationGuest);
        }

        foreach ($this->instance->AddedParticipatingGuests() as $guest) {
            $insertReservationGuest = new AddReservationGuestCommand($instanceId, $guest, ReservationUserLevel::PARTICIPANT);

            $database->Execute($insertReservationGuest);
        }
    }
}

class OwnerChangedEventCommand extends EventCommand
{
    /**
     * @var OwnerChangedEvent
     */
    private $event;

    public function __construct(OwnerChangedEvent $event)
    {
        $this->event = $event;
    }

    public function Execute(Database $database)
    {
        $newOwnerId = $this->event->NewOwnerId();

        $series = $this->event->Series();
        $instances = $series->RequiresNewSeries() ? $series->Instances() : $series->_Instances();

        /** @var Reservation $instance */
        foreach ($instances as $instance) {
            if (!$instance->IsNew() && !$series->IsMarkedForDelete($instance->ReservationId())) {
                $id = $instance->ReservationId();
                $database->Execute(new RemoveReservationUsersCommand(instanceId: $id, levelId: ReservationUserLevel::OWNER));
                $database->Execute(new AddReservationUserCommand(instanceId: $id, userId: $newOwnerId, levelId: ReservationUserLevel::OWNER));
            }
        }
    }
}

class AttachmentRemovedCommand extends EventCommand
{
    /**
     * @var AttachmentRemovedEvent
     */
    private $event;

    public function __construct(AttachmentRemovedEvent $event)
    {
        $this->event = $event;
    }

    public function Execute(Database $database): bool
    {
        $database->Execute(new RemoveReservationAttachmentCommand($this->event->FileId()));
        return $this->RemoveFile();
    }

    public function RemoveFile(): bool
    {
        $fileSystem = ServiceLocator::GetFileSystem();
        return $fileSystem->RemoveFile($fileSystem->GetReservationAttachmentsPath() . $this->event->FileName());
    }
}

class ReminderAddedCommand extends EventCommand
{
    /**
     * @var ReminderAddedEvent
     */
    private $event;

    public function __construct(ReminderAddedEvent $event)
    {
        $this->event = $event;
    }

    public function Execute(Database $database)
    {
        $database->Execute(new RemoveReservationReminderCommand($this->event->SeriesId(), $this->event->ReminderType()));
        $database->Execute(new AddReservationReminderCommand($this->event->SeriesId(), $this->event->MinutesPrior(), $this->event->ReminderType()));
    }
}

interface IReservationRepository
{
    /**
     * Insert a new reservation
     *
     * @param ReservationSeries $reservationSeries
     * @return void
     */
    public function Add(ReservationSeries $reservationSeries);

    /**
     * Return an existing reservation series
     *
     * @param int $reservationId
     * @return ExistingReservationSeries or null if no reservation found
     */
    public function LoadById($reservationId);

    /**
     * Return an existing reservation series
     *
     * @param string $referenceNumber
     * @return ExistingReservationSeries or null if no reservation found
     */
    public function LoadByReferenceNumber($referenceNumber);

    /**
     * Update an existing reservation
     *
     * @param ExistingReservationSeries $reservationSeries
     * @return list<ExistingReservationSeries>|null Cancellation notices for skipped bookings.
     */
    public function Update(ExistingReservationSeries $reservationSeries);

    /**
     * Delete all or part of an existing reservation
     *
     * @param ExistingReservationSeries $existingReservationSeries
     * @return void
     */
    public function Delete(ExistingReservationSeries $existingReservationSeries);

    /**
     * @abstract
     * @param $attachmentFileId int
     */
    public function LoadReservationAttachment($attachmentFileId): ?ReservationAttachment;

    /**
     * @param $attachmentFile ReservationAttachment
     * @return int
     */
    public function AddReservationAttachment(ReservationAttachment $attachmentFile);

    /**
     * @return ReservationColorRule[]
     */
    public function GetReservationColorRules();

    /**
     * @param int $ruleId
     * @return ReservationColorRule
     */
    public function GetReservationColorRule($ruleId);

    /**
     * @param ReservationColorRule $rule
     * @return int
     */
    public function AddReservationColorRule(ReservationColorRule $rule);

    /**
     * @param ReservationColorRule $rule
     */
    public function DeleteReservationColorRule(ReservationColorRule $rule);
}
