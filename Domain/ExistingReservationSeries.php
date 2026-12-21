<?php

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'Domain/Events/ReservationEvents.php');

class ExistingReservationSeries extends ReservationSeries
{
    /**
     * @var ISeriesUpdateScope
     */
    protected $seriesUpdateStrategy;

    /**
     * @var array|SeriesEvent[]
     */
    protected $events = [];

    /**
     * @var array|int[]
     */
    private $_deleteRequestIds = [];

    /**
     * @var bool
     */
    private $_seriesBeingDeleted = false;

    /**
     * @var array|int[]
     */
    private $_updateRequestIds = [];

    /**
     * @var array|int[]
     */
    private $_removedAttachmentIds = [];

    /**
     * @var array<int, string> file id => file extension
     */
    protected $attachmentIds = [];

    /**
     * @var string
     */
    private $_deleteReason;

    /**
     * @var int|string|null
     */
    private $_originalUserId = null;

    /**
     * @var BookableResource|null
     */
    private $_originalPrimaryResource = null;

    /**
     * @var BookableResource[]
     */
    private $_originalAdditionalResources = [];

    public function __construct()
    {
        parent::__construct();
        $this->ApplyChangesTo(SeriesUpdateScope::FullSeries);
    }

    public function SeriesUpdateScope()
    {
        return $this->seriesUpdateStrategy->GetScope();
    }

    /**
     * @internal
     */
    public function WithId($seriesId)
    {
        $this->SetSeriesId($seriesId);
    }

    /**
     * @internal
     */
    public function WithOwner($userId)
    {
        $this->_userId = $userId;
        $this->_originalUserId = $userId;
    }

    /**
     * @internal
     */
    public function WithPrimaryResource(BookableResource $resource)
    {
        $this->_resource = $resource;
        $this->_originalPrimaryResource = $resource;
    }

    /**
     * @internal
     */
    public function WithTitle($title)
    {
        $this->_title = $title;
    }

    /**
     * @internal
     */
    public function WithDescription($description)
    {
        $this->_description = $description;
    }

    /**
     * @internal
     */
    public function WithResource(BookableResource $resource)
    {
        $this->AddResource($resource);
        $this->_originalAdditionalResources[$resource->GetId()] = $resource;
    }

    /**
     * Owner as loaded from the database, unaffected by Update()
     * @return int|string|null
     */
    public function OriginalUserId()
    {
        return $this->_originalUserId;
    }

    /**
     * Primary and additional resources as loaded from the database, unaffected by Update() and ChangeResources()
     * @return BookableResource[]
     */
    public function OriginalResources(): array
    {
        $resources = array_values($this->_originalAdditionalResources);
        if ($this->_originalPrimaryResource != null) {
            array_unshift($resources, $this->_originalPrimaryResource);
        }

        return $resources;
    }

    /**
     * @internal
     */
    public function WithRepeatOptions(IRepeatOptions $repeatOptions)
    {
        $this->repeatOptions = $repeatOptions;
    }

    /**
     * @internal
     */
    public function WithCurrentInstance(Reservation $reservation)
    {
        if (!array_key_exists($this->GetNewKey($reservation), $this->instances)) {
            $this->originalCreditsConsumed += $reservation->GetCreditsConsumed();
        }

        $this->AddInstance($reservation);
        $this->SetCurrentInstance($reservation);
    }

    /**
     * @internal
     */
    public function WithInstance(Reservation $reservation)
    {
        if (!array_key_exists($this->GetNewKey($reservation), $this->instances)) {
            $this->originalCreditsConsumed += $reservation->GetCreditsConsumed();
        }
        $this->AddInstance($reservation);
    }

    /**
     * @param $statusId int|ReservationStatus
     * @return void
     */
    public function WithStatus($statusId)
    {
        $this->statusId = $statusId;
    }

    /**
     * @param ReservationAccessory $accessory
     * @return void
     */
    public function WithAccessory(ReservationAccessory $accessory)
    {
        $this->_accessories[] = $accessory;
    }

    /**
     * @param AttributeValue $attributeValue
     */
    public function WithAttribute(AttributeValue $attributeValue)
    {
        $this->AddAttributeValue($attributeValue);
    }

    /**
     * @param $fileId int
     * @param $extension string
     */
    public function WithAttachment($fileId, $extension)
    {
        $this->attachmentIds[$fileId] = $extension;
    }

    public function RemoveInstance(Reservation $reservation, bool $skippedConflict = false)
    {
        // todo: should this check to see if the instance is already marked for removal?
        // A moved occurrence can now occupy the same slot as an earlier sibling.
        $toRemove = $this->instances[$reservation->ReferenceNumber()] ?? null;
        if ($toRemove === null) {
            foreach ($this->_Instances() as $instance) {
                // A recurrence change can replace this reference with an unsaved occurrence.
                if ($instance->IsNew() && $instance->StartDate()->Equals($reservation->StartDate()) && $instance->EndDate()->Equals($reservation->EndDate())) {
                    $toRemove = $instance;
                    break;
                }
            }
        }
        $toRemove ??= $reservation;
        parent::RemoveInstance($toRemove);

        $this->AddEvent(new InstanceRemovedEvent(reservationInstance: $toRemove, series: $this, skippedConflict: $skippedConflict));
        if (!$toRemove->IsNew()) {
            $this->_deleteRequestIds[] = $toRemove->ReservationId();
        }
        $this->RemoveEvent(new InstanceAddedEvent($toRemove, $this));
        return true;
    }

    public function RequiresNewSeries()
    {
        return $this->seriesUpdateStrategy->RequiresNewSeries();
    }

    public function SelectSavedOccurrence(): bool
    {
        $selected = $this->CurrentInstance();
        if (!$this->IsMarkedForDelete($selected->ReservationId())) {
            return true;
        }
        foreach ($this->SortedInstances() as $instance) {
            if (!$this->IsMarkedForDelete($instance->ReservationId())) {
                unset($this->instances[$selected->ReferenceNumber()]);
                $this->SetCurrentInstance($instance);
                return true;
            }
        }
        return false;
    }

    public function CancellationNotice(Reservation $instance, ?UserSession $cancelledBy): self
    {
        $notice = clone $this;
        $notice->instances = [$instance->ReferenceNumber() => $instance];
        $notice->SetCurrentInstance($instance);
        $notice->ApplyChangesTo(SeriesUpdateScope::ThisInstance);
        $notice->WithRepeatOptions(new RepeatNone());
        $notice->_bookedBy = $cancelledBy;
        $notice->RemoveInstance($instance);
        return $notice;
    }

    /**
     * @return int|ReservationStatus
     */
    public function StatusId()
    {
        return $this->statusId;
    }

    /**
     * @param int $userId
     * @param BookableResource $resource
     * @param string $title
     * @param string $description
     * @param UserSession $updatedBy
     */
    public function Update($userId, BookableResource $resource, $title, $description, UserSession $updatedBy)
    {
        $this->_bookedBy = $updatedBy;

        if ($this->seriesUpdateStrategy->RequiresNewSeries()) {
            $this->AddEvent(new SeriesBranchedEvent($this));
            $this->Repeats($this->seriesUpdateStrategy->GetRepeatOptions($this));
        }

        if ($this->_resource->GetId() != $resource->GetId()) {
            $this->AddEvent(new ResourceRemovedEvent($this->_resource, $this));
            $this->AddEvent(new ResourceAddedEvent($resource, ResourceLevel::Primary, $this));
        }

        if ($this->UserId() != $userId) {
            $this->AddEvent(new OwnerChangedEvent($this, $this->UserId(), $userId));
        }

        $this->_userId = $userId;
        $this->_resource = $resource;
        $this->_title = $title;
        $this->_description = $description;
    }

    /**
     * @param DateRange $reservationDate
     */
    public function UpdateDuration(DateRange $reservationDate)
    {
        $currentDuration = $this->CurrentInstance()->Duration();

        if ($currentDuration->Equals($reservationDate)) {
            return;
        }

        $currentBegin = $currentDuration->GetBegin();
        $currentEnd = $currentDuration->GetEnd();

        $startTimeAdjustment = $currentBegin->GetDifference($reservationDate->GetBegin());
        $endTimeAdjustment = $currentEnd->GetDifference($reservationDate->GetEnd());

        Log::Debug('Updating duration for series %s', $this->SeriesId());

        foreach ($this->Instances() as $instance) {
            $newStart = $instance->StartDate()->ApplyDifference($startTimeAdjustment);
            $newEnd = $instance->EndDate()->ApplyDifference($endTimeAdjustment);

            $this->UpdateInstance($instance, new DateRange($newStart, $newEnd));
        }
    }

    /**
     * @param SeriesUpdateScope|string $seriesUpdateScope
     */
    public function ApplyChangesTo($seriesUpdateScope)
    {
        $this->seriesUpdateStrategy = SeriesUpdateScope::CreateStrategy(seriesUpdateScope: $seriesUpdateScope, series: $this);
    }

    /**
     * @param IRepeatOptions $repeatOptions
     */
    public function Repeats(IRepeatOptions $repeatOptions)
    {
        if ($this->seriesUpdateStrategy->CanChangeRepeatTo($this, $repeatOptions)) {
            Log::Debug('Updating recurrence for series %s', $this->SeriesId());

            $this->repeatOptions = $repeatOptions;

            foreach ($this->instances as $instance) {
                // delete all reservation instances which will be replaced
                if ($this->seriesUpdateStrategy->ShouldInstanceBeRemoved($this, $instance)) {
                    $this->RemoveInstance($instance);
                }
            }

            // create all future instances
            parent::Repeats($repeatOptions);
        }
    }

    /**
     * @param $resources array|BookableResource([]
     * @return void
     */
    public function ChangeResources($resources)
    {
        $diff = new ArrayDiff($this->_additionalResources, $resources);

        $added = $diff->GetAddedToArray1();
        $removed = $diff->GetRemovedFromArray1();

        /** @var BookableResource $resource */
        foreach ($added as $resource) {
            $this->AddEvent(new ResourceAddedEvent($resource, ResourceLevel::Additional, $this));
        }

        /** @var BookableResource $resource */
        foreach ($removed as $resource) {
            $this->AddEvent(new ResourceRemovedEvent($resource, $this));
        }

        $this->_additionalResources = $resources;
    }

    /**
     * @param UserSession $deletedBy
     * @param string $reason
     * @return void
     */
    public function Delete(UserSession $deletedBy, $reason = null)
    {
        $this->_bookedBy = $deletedBy;
        $this->_deleteReason = $reason;

        if (!$this->AppliesToAllInstances()) {
            $instances = $this->Instances();
            Log::Debug('Removing %s instances of series %s', count($instances), $this->SeriesId());

            foreach ($instances as $instance) {
                $this->RemoveInstance($instance);
                $this->unusedCreditBalance += $instance->GetCreditsConsumed();
            }
        } else {
            Log::Debug('Removing series %s', $this->SeriesId());

            $this->_seriesBeingDeleted = true;
            $this->AddEvent(new SeriesDeletedEvent($this));
            foreach ($this->instances as $instance) {
                $this->unusedCreditBalance += $instance->GetCreditsConsumed();
            }
        }
    }

    /**
     * @param UserSession $approvedBy
     * @return void
     */
    public function Approve(UserSession $approvedBy)
    {
        $this->_bookedBy = $approvedBy;

        $this->statusId = ReservationStatus::Created;

        Log::Debug('Approving series %s', $this->SeriesId());

        $this->AddEvent(new SeriesApprovedEvent($this));
    }

    /**
     * @return bool
     */
    private function AppliesToAllInstances()
    {
        return count($this->instances) == count($this->Instances());
    }

    public function UpdateBookedBy(UserSession $bookedBy)
    {
        $this->_bookedBy = $bookedBy;
    }

    public function Checkin(UserSession $checkedInBy)
    {
        $this->_bookedBy = $checkedInBy;
        $this->CurrentInstance()->Checkin();
        $this->AddEvent(new InstanceUpdatedEvent($this->CurrentInstance(), $this));
    }

    public function Checkout(UserSession $checkedInBy)
    {
        $this->_bookedBy = $checkedInBy;
        $this->CurrentInstance()->Checkout();
        $this->AddEvent(new InstanceUpdatedEvent($this->CurrentInstance(), $this));
    }

    protected function AddNewInstance(DateRange $reservationDate): Reservation|null
    {
        if ($this->SeriesUpdateScope() === SeriesUpdateScope::FutureInstances
            && $reservationDate->GetBegin()->LessThan($this->CurrentInstance()->StartDate())) {
            return null;
        }
        if (!$this->InstanceStartsOnDate($reservationDate)) {
            Log::Debug('Adding instance for series %s on %s', $this->SeriesId(), $reservationDate);

            $newInstance = parent::AddNewInstance($reservationDate);
            $this->AddEvent(new InstanceAddedEvent($newInstance, $this));
            return $newInstance;
        }
        return null;
    }

    /**
     * @internal
     */
    public function UpdateInstance(Reservation $instance, DateRange $newDate)
    {
        unset($this->instances[$this->CreateInstanceKey($instance)]);

        $instance->SetReservationDate($newDate);
        $this->AddInstance($instance);

        $this->RaiseInstanceUpdatedEvent($instance);
    }

    private function RaiseInstanceUpdatedEvent(Reservation $instance)
    {
        if (!$instance->IsNew()) {
            $this->AddEvent(new InstanceUpdatedEvent($instance, $this));
            $this->_updateRequestIds[] = $instance->ReservationId();
        }
    }

    /**
     * @return array|SeriesEvent[]
     */
    public function GetEvents()
    {
        $uniqueEvents = array_unique($this->events);
        usort($uniqueEvents, ['SeriesEvent', 'Compare']);

        return $uniqueEvents;
    }

    public function Instances()
    {
        return $this->seriesUpdateStrategy->Instances($this);
    }

    public function SortedInstances()
    {
        $instances = $this->Instances();
        uasort($instances, [$this, 'SortReservations']);

        return $instances;
    }

    /**
     * @internal
     */
    public function _Instances()
    {
        return $this->instances;
    }

    public function AddEvent(SeriesEvent $event)
    {
        $this->events[] = $event;
    }

    public function RemoveEvent(SeriesEvent $event)
    {
        foreach ($this->events as $i => $e) {
            if ($event == $e) {
                unset($this->events[$i]);
            }
        }
    }

    public function IsMarkedForDelete($reservationId)
    {
        return $this->_seriesBeingDeleted || in_array($reservationId, $this->_deleteRequestIds);
    }

    public function IsMarkedForUpdate($reservationId)
    {
        return in_array($reservationId, $this->_updateRequestIds);
    }

    /**
     * @param int[] $participantIds
     * @return void
     */
    public function ChangeParticipants($participantIds)
    {
        /** @var Reservation $instance */
        foreach ($this->Instances() as $instance) {
            $numberChanged = $instance->ChangeParticipants($participantIds);
            if ($numberChanged != 0) {
                $this->RaiseInstanceUpdatedEvent($instance);
            }
        }
    }

    /**
     * @param int[] $inviteeIds
     * @return void
     */
    public function ChangeInvitees($inviteeIds)
    {
        /** @var Reservation $instance */
        foreach ($this->Instances() as $instance) {
            $numberChanged = $instance->ChangeInvitees($inviteeIds);
            if ($numberChanged != 0) {
                $this->RaiseInstanceUpdatedEvent($instance);
            }
        }
    }

    /**
     * @param string[] $invitedGuests
     * @param string[] $participatingGuests
     * @return void
     */
    public function ChangeGuests($invitedGuests, $participatingGuests)
    {
        /** @var Reservation $instance */
        foreach ($this->Instances() as $instance) {
            $invitedChanged = $instance->ChangeInvitedGuests($invitedGuests);
            $participatingChanged = $instance->ChangeParticipatingGuests($participatingGuests);

            if ($invitedChanged + $participatingChanged != 0) {
                $this->RaiseInstanceUpdatedEvent($instance);
            }
        }
    }

    /**
     * @param int $inviteeId
     * @return void
     */
    public function AcceptInvitation($inviteeId)
    {
        /** @var Reservation $instance */
        foreach ($this->Instances() as $instance) {
            $wasAccepted = $instance->AcceptInvitation($inviteeId);
            if ($wasAccepted) {
                $this->RaiseInstanceUpdatedEvent($instance);
            }
        }
    }

    /**
     * @param int $inviteeId
     * @return void
     */
    public function DeclineInvitation($inviteeId)
    {
        /** @var Reservation $instance */
        foreach ($this->Instances() as $instance) {
            $wasAccepted = $instance->DeclineInvitation($inviteeId);
            if ($wasAccepted) {
                $this->RaiseInstanceUpdatedEvent($instance);
            }
        }
    }

    /**
     * @param string $email
     * @return bool whether the guest was invited to any instance
     */
    public function AcceptGuestInvitation(string $email): bool
    {
        $acceptedAny = false;

        /** @var Reservation $instance */
        foreach ($this->Instances() as $instance) {
            $wasAccepted = $instance->AcceptGuestInvitation($email);
            if ($wasAccepted) {
                $acceptedAny = true;
                $this->RaiseInstanceUpdatedEvent($instance);
            }
        }

        return $acceptedAny;
    }

    /**
     * Accepts a guest invitation for a guest who has a user account. The
     * user only becomes a participant of the instances the guest address was
     * invited to. The reservation owner keeps the owner role: only the guest
     * entry is removed.
     *
     * @param string $email
     * @param User $user
     * @return bool whether the guest was invited to any instance
     */
    public function AcceptGuestAsUserInvitation(string $email, User $user): bool
    {
        $acceptedAny = false;
        // Accepting as a participant replaces the user's row for the instance,
        // which would overwrite the owner's.
        $isOwner = $user->Id() == $this->UserId();

        /** @var Reservation $instance */
        foreach ($this->Instances() as $instance) {
            if (!in_array(needle: $email, haystack: $instance->InvitedGuests(), strict: true)) {
                continue;
            }

            $instance->RemoveInvitedGuest(email: $email);

            if (!$isOwner && !in_array(needle: $user->Id(), haystack: $instance->Participants())) {
                if (!in_array(needle: $user->Id(), haystack: $instance->Invitees())) {
                    $instance->WithInvitee(inviteeId: $user->Id());
                }
                $instance->AcceptInvitation(inviteeId: $user->Id());
            }

            $acceptedAny = true;
            $this->RaiseInstanceUpdatedEvent($instance);
        }

        return $acceptedAny;
    }

    /**
     * @param string $email
     * @return bool whether the guest was invited to any instance
     */
    public function DeclineGuestInvitation(string $email): bool
    {
        $declinedAny = false;

        /** @var Reservation $instance */
        foreach ($this->Instances() as $instance) {
            $wasDeclined = $instance->DeclineGuestInvitation($email);
            if ($wasDeclined) {
                $declinedAny = true;
                $this->RaiseInstanceUpdatedEvent($instance);
            }
        }

        return $declinedAny;
    }

    /**
     * @param int $participantId
     * @return void
     */
    public function CancelAllParticipation($participantId)
    {
        /** @var Reservation $instance */
        foreach ($this->Instances() as $instance) {
            $wasCancelled = $instance->CancelParticipation($participantId);
            if ($wasCancelled) {
                $this->RaiseInstanceUpdatedEvent($instance);
            }
        }
    }

    /**
     * @param int $participantId
     * @return void
     */
    public function CancelInstanceParticipation($participantId)
    {
        if ($this->CurrentInstance()->CancelParticipation($participantId)) {
            $this->RaiseInstanceUpdatedEvent($this->CurrentInstance());
        }
    }

    /**
     * @param int $participantId
     */
    public function JoinReservationSeries($participantId)
    {
        if (!$this->GetAllowParticipation()) {
            return;
        }

        /** @var Reservation $instance */
        foreach ($this->Instances() as $instance) {
            $joined = $instance->JoinReservation($participantId);
            if ($joined) {
                $this->RaiseInstanceUpdatedEvent($instance);
            }
        }
    }

    /**
     * @param int $participantId
     */
    public function JoinReservation($participantId)
    {
        if (!$this->GetAllowParticipation()) {
            return;
        }

        $joined = $this->CurrentInstance()->JoinReservation($participantId);
        if ($joined) {
            $this->RaiseInstanceUpdatedEvent($this->CurrentInstance());
        }
    }

    /**
     * @param array|ReservationAccessory[] $accessories
     * @return void
     */
    public function ChangeAccessories($accessories)
    {
        $diff = new ArrayDiff($this->_accessories, $accessories);

        $added = $diff->GetAddedToArray1();
        $removed = $diff->GetRemovedFromArray1();

        /** @var ReservationAccessory $accessory */
        foreach ($added as $accessory) {
            $this->AddEvent(new AccessoryAddedEvent($accessory, $this));
        }

        /** @var ReservationAccessory $accessory */
        foreach ($removed as $accessory) {
            $this->AddEvent(new AccessoryRemovedEvent($accessory, $this));
        }

        $this->_accessories = $accessories;
    }

    /**
     * @param $attribute AttributeValue
     */
    public function ChangeAttribute($attribute)
    {
        $this->AddEvent(new AttributeAddedEvent($attribute, $this));
        $this->AddEvent(new AttributeRemovedEvent($attribute, $this));
        $this->AddAttributeValue($attribute);
    }

    /**
     * @param $attributes AttributeValue[]|array
     */
    public function ChangeAttributes($attributes)
    {
        $diff = new ArrayDiff($this->_attributeValues, $attributes);

        $added = $diff->GetAddedToArray1();
        $removed = $diff->GetRemovedFromArray1();

        /** @var AttributeValue $attribute */
        foreach ($added as $attribute) {
            $this->AddEvent(new AttributeAddedEvent($attribute, $this));
        }

        /** @var AttributeValue $attribute */
        foreach ($removed as $attribute) {
            $this->AddEvent(new AttributeRemovedEvent($attribute, $this));
        }

        $this->_attributeValues = [];
        foreach ($attributes as $attribute) {
            $this->AddAttributeValue($attribute);
        }
    }

    /**
     * @param $fileId int
     */
    public function RemoveAttachment($fileId)
    {
        if (array_key_exists($fileId, $this->attachmentIds)) {
            $this->AddEvent(new AttachmentRemovedEvent($this, $fileId, $this->attachmentIds[$fileId]));
            $this->_removedAttachmentIds[] = $fileId;
        }
    }

    /**
     * @return array|int[]
     */
    public function RemovedAttachmentIds()
    {
        return $this->_removedAttachmentIds;
    }

    public function AddStartReminder(ReservationReminder $reminder)
    {
        if ($reminder->MinutesPrior() != $this->startReminder->MinutesPrior()) {
            $this->AddEvent(new ReminderAddedEvent($this, $reminder->MinutesPrior(), ReservationReminderType::Start));
            parent::AddStartReminder($reminder);
        }
    }

    public function AddEndReminder(ReservationReminder $reminder)
    {
        if ($reminder->MinutesPrior() != $this->endReminder->MinutesPrior()) {
            $this->AddEvent(new ReminderAddedEvent($this, $reminder->MinutesPrior(), ReservationReminderType::End));
            parent::AddEndReminder($reminder);
        }
    }

    public function RemoveStartReminder()
    {
        if ($this->startReminder->Enabled()) {
            $this->startReminder = ReservationReminder::None();
            $this->AddEvent(new ReminderRemovedEvent($this, ReservationReminderType::Start));
        }
    }

    public function RemoveEndReminder()
    {
        if ($this->endReminder->Enabled()) {
            $this->endReminder = ReservationReminder::None();
            $this->AddEvent(new ReminderRemovedEvent($this, ReservationReminderType::End));
        }
    }

    public function WithStartReminder(ReservationReminder $reminder)
    {
        $this->startReminder = $reminder;
    }

    public function WithEndReminder(ReservationReminder $reminder)
    {
        $this->endReminder = $reminder;
    }

    public function CalculateCredits(IScheduleLayout $layout)
    {
        parent::CalculateCredits($layout);
        // A price change alone needs to persist the new credit amount even when dates are unchanged.
        if (!$this->RequiresNewSeries()) {
            foreach ($this->Instances() as $instance) {
                if (!$instance->IsNew() && !$this->IsMarkedForDelete($instance->ReservationId())
                    && $instance->GetCreditsRequired() != $instance->GetCreditsConsumed()) {
                    $this->AddEvent(new InstanceUpdatedEvent(reservationInstance: $instance, series: $this));
                }
            }
        }
    }

    public function GetCreditsConsumed()
    {
        $consumed = [];
        foreach ($this->Instances() as $instance) {
            $consumed[$instance->ReferenceNumber()] = $instance->GetCreditsConsumed();
        }
        if ((int)$this->OriginalUserId() === (int)$this->UserId()) {
            foreach ($this->GetEvents() as $event) {
                if ($event instanceof InstanceRemovedEvent) {
                    $instance = $event->Instance();
                    $consumed[$instance->ReferenceNumber()] = $instance->GetCreditsConsumed();
                }
            }
        }
        return array_sum($consumed);
    }

    private bool $checkLockedCreditBalance = false;

    public function RequireSufficientCredits(): void
    {
        $this->checkLockedCreditBalance = true;
    }

    public function RequiresSufficientCredits(): bool
    {
        return $this->checkLockedCreditBalance;
    }

    /**
     * @var float
     */
    protected $unusedCreditBalance = 0;

    public function GetUnusedCreditBalance()
    {
        return $this->unusedCreditBalance;
    }

    public function GetDeleteReason()
    {
        return $this->_deleteReason;
    }

    /**
     * @var int
     */
    protected $originalCreditsConsumed = 0;

    public function GetOriginalCreditsConsumed()
    {
        return $this->originalCreditsConsumed;
    }
}
