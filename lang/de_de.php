<?php

require_once('Language.php');
require_once('en_gb.php');

class de_de extends en_gb
{
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * @return array
     */
    protected function _LoadDates()
    {
        $dates = parent::_LoadDates();

        // change defaults here
        $dates['general_date'] = 'd.m.Y';
        $dates['general_datetime'] = 'd.m.Y H:i:s';
        $dates['short_datetime'] = 'd.m.y H:i';
        $dates['schedule_daily'] = 'l, d.m.Y';
        $dates['reservation_email'] = 'd.m.Y @ H:i (e)';
        $dates['res_popup'] = 'd.m.Y H:i';
        $dates['res_popup_time'] = 'H:i';
        $dates['short_reservation_date'] = 'd.m.y H:i';
        $dates['dashboard'] = 'l, d.m.Y H:i';
        $dates['period_time'] = 'H:i';
        $dates['calendar_time'] = 'HH:mm';
        $dates['calendar_dates'] = 'd M';
        $dates['embedded_time'] = 'H:i';
        $dates['embedded_datetime'] = 'd.m. H:i';
        $dates['report_date'] = '%d.%m.';

        $this->Dates = $dates;
        return $this->Dates;
    }

    /**
     * @return array
     */
    protected function _LoadStrings()
    {
        $strings = parent::_LoadStrings();

        $strings['FirstName'] = 'Vorname';
        $strings['LastName'] = 'Nachname';
        $strings['Timezone'] = 'Zeitzone';
        $strings['Edit'] = 'Bearbeiten';
        $strings['Change'] = 'Ändern';
        $strings['Rename'] = 'Umbenennen';
        $strings['Remove'] = 'Entfernen';
        $strings['Delete'] = 'Löschen';
        $strings['Update'] = 'Update';
        $strings['Cancel'] = 'Abbrechen';
        $strings['Add'] = 'Hinzufügen';
        $strings['Name'] = 'Name';
        $strings['Yes'] = 'Ja';
        $strings['No'] = 'Nein';
        $strings['FirstNameRequired'] = 'Vorname wird benötigt.';
        $strings['LastNameRequired'] = 'Nachname wird benötigt.';
        $strings['PwMustMatch'] = 'Kennwörter müssen übereinstimmen.';
        $strings['ValidEmailRequired'] = 'E-Mail-Adresse wird benötigt.';
        $strings['UniqueEmailRequired'] = 'Diese E-Mail-Adresse wird bereits verwendet.';
        $strings['UniqueUsernameRequired'] = 'Dieser Benutzername wird bereits verwendet.';
        $strings['UserNameRequired'] = 'Benutzername wird benötigt.';
        $strings['CaptchaMustMatch'] = 'Bitte die Sicherheitsabfrage korrekt beantworten.';
        $strings['Today'] = 'Heute';
        $strings['Week'] = 'Woche';
        $strings['Month'] = 'Monat';
        $strings['BackToCalendar'] = 'Zurück zum Kalender';
        $strings['BeginDate'] = 'Beginn';
        $strings['EndDate'] = 'Ende';
        $strings['Username'] = 'Benutzername';
        $strings['Password'] = 'Passwort';
        $strings['PasswordConfirmation'] = 'Passwort wiederholen';
        $strings['DefaultPage'] = 'Standard Startseite';
        $strings['MyCalendar'] = 'Mein Kalender';
        $strings['ScheduleCalendar'] = 'Terminplan Kalender';
        $strings['Registration'] = 'Registrierung';
        $strings['NoAnnouncements'] = 'Keine Ankündigungen';
        $strings['Announcements'] = 'Ankündigungen';
        $strings['NoUpcomingReservations'] = 'Sie haben keine kommenden Reservierungen.';
        $strings['UpcomingReservations'] = 'Kommende Reservierungen';
        $strings['AllNoUpcomingReservations'] = 'Es gibt keine kommenden Reservierungen in den nächsten %s Tagen';
        $strings['AllUpcomingReservations'] = 'Alle kommenden Reservierungen';
        $strings['ShowHide'] = 'Einblenden/Ausblenden';
        $strings['Error'] = 'Fehler';
        $strings['ReturnToPreviousPage'] = 'Zurück zur vorigen Seite';
        $strings['UnknownError'] = 'Unbekannter Fehler';
        $strings['DatabaseConnectionError'] = 'Verbindung zum Datenbankserver konnte nicht hergestellt werden.<br/>Bitten Sie den Website-Administrator, Host, Benutzername und Passwort der Datenbank in <code>config/config.php</code> zu prüfen.';
        $strings['DatabaseNotFoundError'] = 'Die konfigurierte Datenbank konnte nicht ausgewählt werden.<br/>Bitten Sie den Website-Administrator, den Datenbanknamen in <code>config/config.php</code> zu prüfen und zu bestätigen, dass die Datenbank erstellt/initialisiert wurde.';
        $strings['InsufficientPermissionsError'] = 'Sie haben keinen Zugriff auf diese Ressource.';
        $strings['MissingReservationResourceError'] = 'Keine Ressource ausgewählt';
        $strings['MissingReservationScheduleError'] = 'Kein Terminplan ausgewählt';
        $strings['DoesNotRepeat'] = 'Nicht wiederholend';
        $strings['Daily'] = 'Täglich';
        $strings['Weekly'] = 'Wöchentlich';
        $strings['Monthly'] = 'Monatlich';
        $strings['Yearly'] = 'Jährlich';
        $strings['RepeatPrompt'] = 'Wiederholen';
        $strings['weeks'] = 'Wochen';
        $strings['months'] = 'Monate';
        $strings['years'] = 'Jahre';
        $strings['day'] = 'Tag';
        $strings['week'] = 'Woche';
        $strings['month'] = 'Monat';
        $strings['year'] = 'Jahr';
        $strings['repeatDayOfMonth'] = 'Tag im Monat';
        $strings['repeatDayOfWeek'] = 'Tag in der Woche';
        $strings['RepeatUntilPrompt'] = 'bis zum';
        $strings['RepeatEveryPrompt'] = 'Alle';
        $strings['RepeatDaysPrompt'] = 'Am';
        $strings['CreateReservationHeading'] = 'Neue Reservierung';
        $strings['EditReservationHeading'] = 'Reservierung %s bearbeiten';
        $strings['ViewReservationHeading'] = 'Reservierung %s anzeigen';
        $strings['ReservationErrors'] = 'Reservierung ändern';
        $strings['Create'] = 'Anlegen';
        $strings['ThisInstance'] = 'In dieser Instanz';
        $strings['AllInstances'] = 'Alle Instanzen';
        $strings['FutureInstances'] = 'Zukünftige Instanzen';
        $strings['Print'] = 'Drucken';
        $strings['ShowHideNavigation'] = 'Navigation Einblenden/Ausblenden';
        $strings['ReferenceNumber'] = 'Referenznummer';
        $strings['Tomorrow'] = 'Morgen';
        $strings['LaterThisWeek'] = 'Später diese Woche';
        $strings['NextWeek'] = 'Nächste Woche';
        $strings['SignOut'] = 'Abmelden';
        $strings['JavascriptRequired'] = 'Diese Anwendung benötigt JavaScript, um ordnungsgemäß zu funktionieren. Bitte aktivieren Sie JavaScript in Ihren Browsereinstellungen.';
        $strings['LayoutDescription'] = 'Beginnend %s, zeige %s Tage';
        $strings['AllResources'] = 'Alle Ressourcen';
        $strings['TakeOffline'] = 'Offline gehen';
        $strings['BringOnline'] = 'Online gehen';
        $strings['AddImage'] = 'Bild hinzufügen';
        $strings['NoImage'] = 'Kein Bild zugewiesen';
        $strings['Move'] = 'Verschieben';
        $strings['AppearsOn'] = 'Erscheint im %s';
        $strings['Location'] = 'Position';
        $strings['NoLocationLabel'] = '(keine Position festgelegt)';
        $strings['Contact'] = 'Kontakt';
        $strings['NoContactLabel'] = '(keine Kontaktinformationen)';
        $strings['Description'] = 'Beschreibung';
        $strings['NoDescriptionLabel'] = '(keine Beschreibung)';
        $strings['Notes'] = 'Notizen';
        $strings['NoNotesLabel'] = '(keine Notizen)';
        $strings['NoTitleLabel'] = '(kein Titel)';
        $strings['UsageConfiguration'] = 'Reservierungskonfiguration';
        $strings['ChangeConfiguration'] = 'Konfiguration ändern';
        $strings['ResourceMinLength'] = 'Reservierung muss mindestens %s dauern';
        $strings['ResourceMinLengthNone'] = 'Es gibt keine minimale Reservierungsdauer';
        $strings['ResourceMaxLength'] = 'Reservierungen dürfen nicht länger als %s dauern';
        $strings['ResourceMaxLengthNone'] = 'Es gibt keine maximale Reservierungsdauer';
        $strings['ResourceRequiresApproval'] = 'Reservierungen müssen bestätigt werden';
        $strings['ResourceRequiresApprovalNone'] = 'Reservierungen müssen nicht bestätigt werden';
        $strings['ResourcePermissionAutoGranted'] = 'Berechtigung wird automatisch gewährt';
        $strings['ResourcePermissionNotAutoGranted'] = 'Berechtigung wird nicht automatisch gewährt';
        $strings['ResourceMinNotice'] = 'Reservierungen müssen mindestens %s vor der Startzeit getätigt werden';
        $strings['ResourceMinNoticeNone'] = 'Reservierungen können ohne Vorlaufzeit getätigt werden';
        $strings['ResourceMinNoticeUpdate'] = 'Änderungen von Reservierungen müssen mindestens %s vor der Startzeit getätigt werden';
        $strings['ResourceMinNoticeNoneUpdate'] = 'Änderungen von Reservierungen können ohne Vorlaufzeit getätigt werden';
        $strings['ResourceMinNoticeDelete'] = 'Löschungen von Reservierungen müssen mindestens %s vor der Startzeit getätigt werden';
        $strings['ResourceMinNoticeNoneDelete'] = 'Löschungen von Reservierungen können ohne Vorlaufzeit getätigt werden';
        $strings['ResourceMaxNotice'] = 'Reservierungen dürfen nicht mehr als %s nach der aktuellen Zeit enden';
        $strings['ResourceMaxNoticeNone'] = 'Reservierungen können zu jeder Zeit enden';
        $strings['ResourceBufferTime'] = 'Zwischen Reservierungen muss ein Puffer von %s liegen';
        $strings['ResourceBufferTimeNone'] = 'Es gibt keinen Puffer zwischen den Reservierungen';
        $strings['ResourceAllowMultiDay'] = 'Reservierungen können sich über mehrere Tage erstrecken';
        $strings['ResourceNotAllowMultiDay'] = 'Reservierungen dürfen sich nicht über mehrere Tage erstrecken';
        $strings['ResourceCapacity'] = 'Diese Ressource hat eine Kapazität von %s Personen';
        $strings['ResourceCapacityNone'] = 'Diese Ressource hat unlimitierte Kapazität';
        $strings['AddNewResource'] = 'Neue Ressource hinzufügen';
        $strings['AddNewUser'] = 'Neuen Benutzer hinzufügen';
        $strings['AddResource'] = 'Ressource hinzufügen';
        $strings['Capacity'] = 'Kapazität';
        $strings['Access'] = 'Zugriff';
        $strings['Duration'] = 'Dauer';
        $strings['Active'] = 'Aktiv';
        $strings['Inactive'] = 'Inaktiv';
        $strings['ResetPassword'] = 'Passwort zurücksetzen';
        $strings['LastLogin'] = 'Letzter Login';
        $strings['Search'] = 'Suchen';
        $strings['ResourcePermissions'] = 'Ressourcenberechtigungen';
        $strings['Reservations'] = 'Reservierungen';
        $strings['Groups'] = 'Gruppen';
        $strings['AllUsers'] = 'Alle Benutzer';
        $strings['AllGroups'] = 'Alle Gruppen';
        $strings['AllSchedules'] = 'Alle Terminpläne';
        $strings['UsernameOrEmail'] = 'Benutzername oder E-Mail';
        $strings['Members'] = 'Mitglieder';
        $strings['QuickSlotCreation'] = 'Erzeuge Zeitfenster alle %s Minuten zwischen %s und %s';
        $strings['ApplyUpdatesTo'] = 'Updates anwenden';
        $strings['CancelParticipation'] = 'Teilnahme beenden';
        $strings['Attending'] = 'Teilnahme';
        $strings['QuotaConfiguration'] = 'Zeitkontingente im Terminplan %s für Ressource %s und Benutzer in %s sind limitiert auf %s %s pro %s';
        $strings['QuotaEnforcement'] = '%s %s erzwungen';
        $strings['reservations'] = 'Reservierungen';
        $strings['reservation'] = 'Reservierung';
        $strings['ChangeCalendar'] = 'Kalender ändern';
        $strings['AddQuota'] = 'Zeitkontingent hinzufügen';
        $strings['FindUser'] = 'Benutzer finden';
        $strings['Created'] = 'Erzeugt';
        $strings['LastModified'] = 'Zuletzt geändert';
        $strings['GroupName'] = 'Gruppen-Name';
        $strings['GroupMembers'] = 'Gruppen-Mitglieder';
        $strings['GroupRoles'] = 'Gruppen-Rollen';
        $strings['GroupAdmin'] = 'Gruppen-Administrator';
        $strings['Actions'] = 'Aktionen';
        $strings['CurrentPassword'] = 'Aktuelles Passwort';
        $strings['NewPassword'] = 'Neues Passwort';
        $strings['InvalidPassword'] = 'Das Passwort ist falsch';
        $strings['PasswordChangedSuccessfully'] = 'Das Passwort wurde geändert';
        $strings['SignedInAs'] = 'Angemeldet als';
        $strings['NotSignedIn'] = 'Sie sind nicht angemeldet';
        $strings['ReservationTitle'] = 'Titel der Reservierung';
        $strings['ReservationDescription'] = 'Beschreibung der Reservierung';
        $strings['ResourceList'] = 'Zu reservierende Ressourcen';
        $strings['Accessories'] = 'Zubehör';
        $strings['InvitationList'] = 'Eingeladene';
        $strings['AccessoryName'] = 'Zubehör Name';
        $strings['QuantityAvailable'] = 'Verfügbare Menge';
        $strings['Resources'] = 'Ressourcen';
        $strings['Participants'] = 'Teilnehmer';
        $strings['User'] = 'Benutzer';
        $strings['Resource'] = 'Ressource';
        $strings['Status'] = 'Status';
        $strings['Approve'] = 'Freigeben';
        $strings['Page'] = 'Seite';
        $strings['Rows'] = 'Zeilen';
        $strings['Unlimited'] = 'Unlimitiert';
        $strings['Email'] = 'E-Mail';
        $strings['EmailAddress'] = 'E-Mail-Adresse';
        $strings['Phone'] = 'Telefon';
        $strings['Organization'] = 'Organisation';
        $strings['Position'] = 'Position';
        $strings['Language'] = 'Sprache';
        $strings['Permissions'] = 'Berechtigungen';
        $strings['Reset'] = 'Zurücksetzen';
        $strings['FindGroup'] = 'Gruppe finden';
        $strings['Manage'] = 'Verwalten';
        $strings['None'] = 'Nichts';
        $strings['AddToOutlook'] = 'Zum Kalender hinzufügen';
        $strings['Done'] = 'Fertig';
        $strings['RememberMe'] = 'Angemeldet bleiben';
        $strings['FirstTimeUser?'] = 'Neuer Benutzer?';
        $strings['CreateAnAccount'] = 'Benutzerkonto hinzufügen';
        $strings['ViewSchedule'] = 'Terminplan ansehen';
        $strings['ForgotMyPassword'] = 'Passwort vergessen';
        $strings['YouWillBeEmailedANewPassword'] = 'Sie bekommen ein neues, zufälliges Passwort zugeschickt';
        $strings['Close'] = 'Schließen';
        $strings['ExportToCSV'] = 'Export als CSV';
        $strings['OK'] = 'OK';
        $strings['Working'] = 'Arbeite...';
        $strings['Login'] = 'Benutzerkonto';
        $strings['AdditionalInformation'] = 'Zusätzliche Informationen';
        $strings['AllFieldsAreRequired'] = 'Alle Felder werden benötigt';
        $strings['Optional'] = 'optional';
        $strings['YourProfileWasUpdated'] = 'Ihre persönlichen Daten wurden aktualisiert';
        $strings['YourSettingsWereUpdated'] = 'Ihre Einstellungen wurden aktualisiert';
        $strings['Register'] = 'Registrieren';
        $strings['SecurityCode'] = 'Sicherheitscode';
        $strings['ReservationCreatedPreference'] = 'Wenn ich eine Reservierung tätige oder eine Reservierung in meinem Auftrag getätigt wird';
        $strings['ReservationUpdatedPreference'] = 'Wenn ich eine Reservierung aktualisiere oder eine Reservierung in meinem Auftrag aktualisiert wird';
        $strings['ReservationDeletedPreference'] = 'Wenn ich eine Reservierung lösche oder eine Reservierung in meinem Auftrag gelöscht wird';
        $strings['ReservationApprovalPreference'] = 'Wenn meine bevorstehende Reservierung freigegeben wird';
        $strings['PreferenceSendEmail'] = 'E-Mail senden';
        $strings['PreferenceNoEmail'] = 'Mich nicht informieren';
        $strings['ReservationCreated'] = 'Ihre Reservierung wurde erfolgreich angelegt!';
        $strings['ReservationUpdated'] = 'Ihre Reservierung wurde erfolgreich aktualisiert!';
        $strings['ReservationRemoved'] = 'Ihre Reservierung wurde erfolgreich gelöscht';
        $strings['ReservationRequiresApproval'] = 'Eine oder mehrere der reservierten Ressourcen erfordern eine Zustimmung vor der Verwendung. Diese Reservierung wird zurückbehalten, bis sie zugelassen ist.';
        $strings['YourReferenceNumber'] = 'Ihre Referenznummer ist %s';
        $strings['ChangeUser'] = 'Benutzer ändern';
        $strings['MoreResources'] = 'Weitere Ressourcen';
        $strings['ReservationLength'] = 'Reservierungslänge';
        $strings['ParticipantList'] = 'Teilnehmerliste';
        $strings['AddParticipants'] = 'Teilnehmer hinzufügen';
        $strings['InviteOthers'] = 'Weitere einladen';
        $strings['AddResources'] = 'Ressourcen hinzufügen';
        $strings['AddAccessories'] = 'Zubehör hinzufügen';
        $strings['Accessory'] = 'Zubehör';
        $strings['QuantityRequested'] = 'Menge angefordert';
        $strings['CreatingReservation'] = 'Lege Reservierung an';
        $strings['UpdatingReservation'] = 'Aktualisiere Reservierung';
        $strings['DeleteWarning'] = 'Diese Aktion kann nicht rückgängig gemacht werden!';
        $strings['DeleteAccessoryWarning'] = 'Beim Löschen wird dieses Zubehör auch aus sämtlichen Reservierungen gelöscht.';
        $strings['AddAccessory'] = 'Zubehör hinzufügen';
        $strings['AddBlackout'] = 'Sperrzeit hinzufügen';
        $strings['AllResourcesOn'] = 'Alle Ressourcen in';
        $strings['Reason'] = 'Grund';
        $strings['BlackoutShowMe'] = 'Zeige in Konflikt stehende Reservierungen';
        $strings['BlackoutDeleteConflicts'] = 'Lösche in Konflikt stehende Reservierungen';
        $strings['Filter'] = 'Filter';
        $strings['Between'] = 'Zwischen';
        $strings['CreatedBy'] = 'Erzeugt von';
        $strings['BlackoutCreated'] = 'Sperrzeit angelegt!';
        $strings['BlackoutNotCreated'] = 'Sperrzeit konnte nicht angelegt werden!';
        $strings['BlackoutUpdated'] = 'Sperrzeit aktualisiert';
        $strings['BlackoutNotUpdated'] = 'Sperrzeit konnte nicht aktualisiert werden';
        $strings['BlackoutConflicts'] = 'Sperrzeiten stehen im Konflikt zueinander';
        $strings['ReservationConflicts'] = 'Reservierungszeiten stehen im Konflikt zueinander';
        $strings['UsersInGroup'] = 'Benutzer in dieser Gruppe';
        $strings['Browse'] = 'Durchsuchen';
        $strings['DeleteGroupWarning'] = 'Beim Löschen dieser Gruppe werden alle verknüpften Berechtigungen gelöscht.  Benutzer in dieser Gruppe werden die Berechtigungen zu den Ressourcen verlieren.';
        $strings['WhatRolesApplyToThisGroup'] = 'Welche Rollen sollen der Gruppe zugewiesen werden?';
        $strings['WhoCanManageThisGroup'] = 'Wer darf diese Gruppe verwalten?';
        $strings['WhoCanManageThisSchedule'] = 'Wer darf diesen Termin verwalten?';
        $strings['AllQuotas'] = 'Alle Zeitkontingente';
        $strings['QuotaReminder'] = 'Beachte: Zeitkontingente werden basierend auf der Zeitzone des Terminplans erzwungen';
        $strings['AllReservations'] = 'Alle Reservierungen';
        $strings['PendingReservations'] = 'Anstehende Reservierungen';
        $strings['Approving'] = 'Bestätigen';
        $strings['MoveToSchedule'] = 'Zum Terminplan verschieben';
        $strings['DeleteResourceWarning'] = 'Beim Löschen dieser Ressource werden alle verknüpften Daten gelöscht, inklusive';
        $strings['DeleteResourceWarningReservations'] = 'alle in Verbindung stehenden Reservierungen';
        $strings['DeleteResourceWarningPermissions'] = 'alle zugewiesenen Berechtigungen';
        $strings['DeleteResourceWarningReassign'] = 'Bitte alles erneut hinzufügen, was nicht gelöscht werden soll';
        $strings['ScheduleLayout'] = 'Layout (Alle Zeiten %s)';
        $strings['ReservableTimeSlots'] = 'Buchbare Zeitfenster';
        $strings['BlockedTimeSlots'] = 'Geblockte Zeitfenster';
        $strings['ThisIsTheDefaultSchedule'] = 'Dies ist der Standard-Terminplan';
        $strings['DefaultScheduleCannotBeDeleted'] = 'Der Standard-Terminplan kann nicht gelöscht werden';
        $strings['MakeDefault'] = 'Als Standard';
        $strings['BringDown'] = 'Nach Unten';
        $strings['ChangeLayout'] = 'Layout ändern';
        $strings['AddSchedule'] = 'Terminplan hinzufügen';
        $strings['StartsOn'] = 'Beginnt um';
        $strings['NumberOfDaysVisible'] = 'Anzahl der sichtbaren Tage';
        $strings['UseSameLayoutAs'] = 'Gleiches Layout verwenden wie';
        $strings['Format'] = 'Format';
        $strings['OptionalLabel'] = 'Optionales Etikett';
        $strings['LayoutInstructions'] = 'Gebe ein Zeitfenster pro Zeile ein. Zeitfenster müssen für alle 24 Stunden eines Tages vorgegeben werden, von und bis 0 Uhr.';
        $strings['AddUser'] = 'Benutzer hinzufügen';
        $strings['UserPermissionInfo'] = 'Aktueller Zugriff zur Ressource unterscheidet sich in Abhängigkeit der Benutzerrolle, der Gruppenberechtigungen oder externer Zugriffseinstellungen';
        $strings['DeleteUserWarning'] = 'Das Löschen des Benutzers führt auch zum Entfernen seiner momentanen, zukünftigen und vergangenen Reservierungen.';
        $strings['Impersonate'] = 'Ansehen als';
        $strings['ImpersonationBannerText'] = 'Sie sehen die Anwendung als %s.';
        $strings['SwitchBackToMyAccount'] = 'Zurück zu meinem Konto wechseln';
        $strings['AddAnnouncement'] = 'Ankündigung hinzufügen';
        $strings['Announcement'] = 'Ankündigung';
        $strings['Priority'] = 'Priorität';
        $strings['Reservable'] = 'reservierbar';
        $strings['Unreservable'] = 'nicht reservierbar';
        $strings['Reserved'] = 'reserviert';
        $strings['MyReservation'] = 'Meine Reservierung';
        $strings['Pending'] = 'Unbestätigt';
        $strings['Past'] = 'Vergangen';
        $strings['Restricted'] = 'Beschränkt';
        $strings['ViewAll'] = 'Alle anzeigen';
        $strings['MoveResourcesAndReservations'] = 'Ressourcen und Reservierungen verschieben nach';
        $strings['TurnOffSubscription'] = 'Kalender-Abonnement abschalten';
        $strings['TurnOnSubscription'] = 'Kalender-Abonnement erlauben';
        $strings['SubscribeToCalendar'] = 'Kalender abonnieren';
        $strings['UrlCopiedToClipboard'] = 'URL in die Zwischenablage kopiert';
        $strings['CopyUrlToClipboard'] = 'URL in die Zwischenablage kopieren';
        $strings['SubscriptionsAreDisabled'] = 'Das Abonnieren des Kalenders wurde vom Administrator deaktiviert';
        $strings['NoResourceAdministratorLabel'] = '(Kein Ressourcen-Administrator)';
        $strings['WhoCanManageThisResource'] = 'Wer darf diese Ressource verwalten?';
        $strings['ResourceAdministrator'] = 'Ressourcen-Administrator';
        $strings['Private'] = 'Privat';
        $strings['Accept'] = 'Akzeptieren';
        $strings['Decline'] = 'Ablehnen';
        $strings['ShowFullWeek'] = 'Ganze Woche anzeigen';
        $strings['CustomAttributes'] = 'Benutzerdefinierte Attribute';
        $strings['AddAttribute'] = 'Attribut hinzufügen';
        $strings['EditAttribute'] = 'Attribut ändern';
        $strings['DisplayLabel'] = 'Angezeigter Feldname';
        $strings['Type'] = 'Typ';
        $strings['Required'] = 'Erforderlich';
        $strings['ValidationExpression'] = 'Validierungsausdruck';
        $strings['PossibleValues'] = 'Mögliche Werte';
        $strings['SingleLineTextbox'] = 'Einzeilige Textbox';
        $strings['MultiLineTextbox'] = 'Mehrzeilige Textbox';
        $strings['Checkbox'] = 'Checkbox';
        $strings['SelectList'] = 'Auswahlliste';
        $strings['CommaSeparated'] = 'Komma separiert';
        $strings['Category'] = 'Kategorie';
        $strings['CategoryReservation'] = 'Reservierung';
        $strings['CategoryGroup'] = 'Gruppe';
        $strings['SortOrder'] = 'Sortierung';
        $strings['Title'] = 'Titel';
        $strings['AdditionalAttributes'] = 'Zusätzliche Attribute';
        $strings['True'] = 'Wahr';
        $strings['False'] = 'Falsch';
        $strings['ForgotPasswordEmailSent'] = 'Eine E-Mail zum Zurücksetzen Ihres Passworts ist an Ihre Adresse gesendet worden';
        $strings['ActivationEmailSent'] = 'Sie werden in Kürze eine Aktivierungs-E-Mail erhalten.';
        $strings['AccountActivationError'] = 'Sorry, wir können Ihr Benutzerkonto nicht aktivieren.';
        $strings['Attachments'] = 'Anhänge';
        $strings['AttachFile'] = 'Datei hinzufügen';
        $strings['Maximum'] = 'max';
        $strings['NoScheduleAdministratorLabel'] = 'Kein Termin-Administrator';
        $strings['ScheduleAdministrator'] = 'Termin-Administrator';
        $strings['Total'] = 'Total';
        $strings['QuantityReserved'] = 'Reservierte Menge';
        $strings['AllAccessories'] = 'Alle Zubehörteile';
        $strings['GetReport'] = 'Bericht anfordern';
        $strings['NoResultsFound'] = 'Keine passenden Ergebnisse gefunden';
        $strings['SaveThisReport'] = 'Diesen Bericht speichern';
        $strings['ReportSaved'] = 'Bericht gespeichert!';
        $strings['EmailReport'] = 'Bericht per E-Mail';
        $strings['ReportSent'] = 'Bericht gesendet!';
        $strings['RunReport'] = 'Bericht ausführen';
        $strings['NoSavedReports'] = 'Sie haben keine Berichte gespeichert.';
        $strings['CurrentWeek'] = 'Diese Woche';
        $strings['CurrentMonth'] = 'Dieser Monat';
        $strings['AllTime'] = 'Alle Zeiträume';
        $strings['FilterBy'] = 'Filtern von';
        $strings['Select'] = 'Auswahl';
        $strings['TotalTime'] = 'Gesamtzeit';
        $strings['Count'] = 'Anzahl';
        $strings['Usage'] = 'Benutzung';
        $strings['AggregateBy'] = 'Summieren von';
        $strings['Range'] = 'Bereich';
        $strings['Choose'] = 'Auswahl';
        $strings['All'] = 'Alle';
        $strings['ViewAsChart'] = 'Darstellung als Diagramm';
        $strings['ReservedResources'] = 'Reservierte Ressourcen';
        $strings['ReservedAccessories'] = 'Reserviertes Zubehör';
        $strings['ResourceUsageTimeBooked'] = 'Ressourcen Verwendung - Gebuchte Zeit';
        $strings['ResourceUsageReservationCount'] = 'Ressourcen Verwendung - Reservierungszähler';
        $strings['Top20UsersTimeBooked'] = 'Top 20 Benutzer - Gebuchte Zeit';
        $strings['Top20UsersReservationCount'] = 'Top 20 Benutzer - Reservierungszähler';
        $strings['ConfigurationUpdated'] = 'Konfigurationsdatei wurde upgedated';
        $strings['ConfigSettingRequires'] = 'Nur wirksam, wenn';
        $strings['ConfigurationUiNotEnabled'] = 'Auf diese Seite kann nicht zugegriffen werden, da $conf[\'settings\'][\'pages\'][\'enable.configuration\'] auf false gesetzt wurde oder fehlt.';
        $strings['ConfigurationFileNotWritable'] = 'Die Konfigurationsdatei ist nicht beschreibbar. Bitte überprüfen Sie die Berechtigungen dieser Datei und versuchen Sie es erneut.';
        $strings['ConfigurationEnvWarning'] = 'Einige Konfigurationswerte werden durch Ihre Umgebungsvariablen oder die <code>.env</code>-Datei überschrieben. Änderungen an dieser Stelle werden erst möglich, wenn Sie die entsprechenden Umgebungsvariablen entfernt haben.';
        $strings['ConfigUnsavedChangesSwitchFile'] = 'Sie haben nicht gespeicherte Änderungen. Zu einer anderen Datei wechseln und die Änderungen verwerfen?';
        $strings['ConfigRevert'] = 'Zurücksetzen';
        $strings['ConfigurationUpdateHelp'] = 'Siehe den Abschnitt Konfiguration der <a target=_blank href=%s>Hilfe-Datei</a> für die Dokumentation zu diesen Einstellungen.';
        $strings['GeneralConfigSettings'] = 'Einstellungen';
        $strings['UseSameLayoutForAllDays'] = 'Verwende gleiches Layout für alle Tage';
        $strings['LayoutVariesByDay'] = 'Layout variiert jeden Tag';
        $strings['ManageReminders'] = 'Erinnerungen';
        $strings['ReminderUser'] = 'Benutzer ID';
        $strings['ReminderMessage'] = 'Nachricht';
        $strings['ReminderAddress'] = 'E-Mail-Adressen';
        $strings['ReminderSendtime'] = 'Absendezeit';
        $strings['ReminderRefNumber'] = 'Reservierungs-Referenz Nummer';
        $strings['ReminderSendtimeDate'] = 'Tag der Erinnerung';
        $strings['ReminderSendtimeTime'] = 'Zeit der Erinnerung (HH:MM)';
        $strings['ReminderSendtimeAMPM'] = 'AM / PM';
        $strings['AddReminder'] = 'Erinnerung hinzufügen';
        $strings['DeleteReminderWarning'] = 'Sind Sie sicher?';
        $strings['NoReminders'] = 'Sie haben keine kommenden Erinnerungen.';
        $strings['Reminders'] = 'Erinnerungen';
        $strings['SendReminder'] = 'Sende Erinnerung';
        $strings['minutes'] = 'Minuten';
        $strings['hours'] = 'Stunden';
        $strings['days'] = 'Tage';
        $strings['ReminderBeforeStart'] = 'vor dem Beginn';
        $strings['ReminderBeforeEnd'] = 'vor dem Ende';
        $strings['Logo'] = 'Logo';
        $strings['CssFile'] = 'CSS-Datei';
        $strings['ThemeUploadSuccess'] = 'Ihre Änderungen wurden gespeichert. Aktualisieren Sie die Seite, damit die Änderungen wirksam werden.';
        $strings['MakeDefaultSchedule'] = 'Mache dies zu meinem Standard-Terminplan';
        $strings['DefaultScheduleSet'] = 'Dies ist nun Ihr Standard-Terminplan';
        $strings['FlipSchedule'] = 'Terminplan-Layout umstellen';
        $strings['Next'] = 'Nächste';
        $strings['Success'] = 'Erfolgreich';
        $strings['PopoverRequiredError'] = 'Dieses Feld ist erforderlich';
        $strings['PopoverInvalidIntegerError'] = 'Geben Sie eine gültige ganze Zahl ein';
        $strings['PopoverInvalidNumberError'] = 'Geben Sie eine gültige Zahl ein';
        $strings['PopoverSaved'] = 'Änderung gespeichert';
        $strings['PopoverSaveError'] = 'Fehler beim Speichern';
        $strings['PopoverConnectionError'] = 'Verbindungsfehler';
        $strings['PopoverClear'] = 'Leeren';
        $strings['PopoverRichTextUnavailable'] = 'Der Texteditor konnte nicht geladen werden. Laden Sie die Seite neu und versuchen Sie es erneut.';
        $strings['PopoverSuggestionRequired'] = 'Wählen Sie einen Benutzer aus der Liste';
        $strings['PopoverSuggestionsHint'] = 'Suchen oder ↓ für alle Benutzer';
        $strings['Participant'] = 'Teilnehmer';
        $strings['ResourceFilter'] = 'Ressourcen Filter';
        $strings['ResourceGroups'] = 'Ressource Gruppe';
        $strings['AddNewGroup'] = 'Neue Gruppe hinzufügen';
        $strings['Quit'] = 'Beenden';
        $strings['AddGroup'] = 'Gruppe hinzufügen';
        $strings['StandardScheduleDisplay'] = 'Verwenden der Standardanzeige für den Terminplan';
        $strings['TallScheduleDisplay'] = 'Terminplan im Hochformat';
        $strings['WideScheduleDisplay'] = 'Terminplan im Querformat';
        $strings['CondensedWeekScheduleDisplay'] = 'Verkürzte Wochenplan-Anzeige';
        $strings['ResourceGroupPurpose'] = 'Ressourcengruppen ordnen die Ressourcen in einem Baum, damit sie leichter zu finden sind: Benutzer können den Belegungsplan und den Kalender nach Gruppe filtern und einer Reservierung eine ganze Gruppe auf einmal hinzufügen. Gruppen ändern nicht, wer eine Ressource sehen oder reservieren kann, und Ressourcen, die in keiner Gruppe sind, können weiterhin reserviert werden: Die Ressourcenliste kennzeichnet sie mit „%s“.';
        $strings['ResourceGroupHelp1'] = 'Für weitere Aktionen die Bearbeiten-Schaltfläche neben einem Ressourcengruppennamen verwenden.';
        $strings['ResourceGroupHelp2'] = 'Um Ressourcen zu einer Gruppe hinzuzufügen oder daraus zu entfernen, die Option zum Hinzufügen von Ressourcen im Bearbeiten-Menü der Gruppe verwenden.';
        $strings['ResourceGroupHelp3'] = 'Um eine Gruppe in eine andere Gruppe zu verschieben, die Option zum Verschieben im Bearbeiten-Menü der Gruppe verwenden.';
        $strings['SearchResources'] = 'Ressourcen suchen';
        $strings['NotInAnyGroup'] = 'In keiner Gruppe';
        $strings['Selected'] = 'Ausgewählt';
        $strings['NotSelected'] = 'Nicht ausgewählt';
        $strings['TopLevelGroup'] = 'Oberste Ebene';
        $strings['ResourceGroupSaveError'] = 'Die Änderung konnte nicht gespeichert werden. Laden Sie die Seite neu, um die Ressourcengruppen so zu sehen, wie sie gespeichert sind.';
        $strings['ResourceType'] = 'Ressourcentyp';
        $strings['AppliesTo'] = 'Betrifft';
        $strings['UniquePerInstance'] = 'Einzigartig pro Instanz';
        $strings['AddResourceType'] = 'Ressourcentyp hinzufügen';
        $strings['NoResourceTypeLabel'] = '(kein Ressourcentyp gesetzt)';
        $strings['ClearFilter'] = 'Filter löschen';
        $strings['MinimumCapacity'] = 'Minimale Kapazität';
        $strings['Color'] = 'Farbe';
        $strings['Available'] = 'Verfügbar';
        $strings['Unavailable'] = 'Nicht verfügbar';
        $strings['Hidden'] = 'Versteckt';
        $strings['ResourceStatus'] = 'Ressourcen-Status';
        $strings['CurrentStatus'] = 'Aktueller Status';
        $strings['AllReservationResources'] = 'Alle Reservierungs-Ressourcen';
        $strings['File'] = 'Datei';
        $strings['BulkResourceUpdate'] = 'Massenaktualisierung der Ressourcen';
        $strings['Unchanged'] = 'Unverändert';
        $strings['Common'] = 'Allgemein/gemeinsam';
        $strings['AdminOnly'] = 'Nur für Administratoren';
        $strings['AdvancedFilter'] = 'Erweiterter Filter';
        $strings['MinimumQuantity'] = 'Mindestmenge';
        $strings['MaximumQuantity'] = 'Maximalmenge';
        $strings['ChangeLanguage'] = 'Sprache ändern';
        $strings['AddRule'] = 'Regel hinzufügen';
        $strings['Attribute'] = 'Attribut';
        $strings['RequiredValue'] = 'Erforderlicher Wert';
        $strings['ReservationCustomRuleAdd'] = 'Bei %s wird die Reservierungsfarbe';
        $strings['AddReservationColorRule'] = 'Regel für Reservierungsfarbe hinzufügen';
        $strings['LimitAttributeScope'] = 'In speziellen Fällen sammeln';
        $strings['CollectFor'] = 'Sammeln für';
        $strings['AdminOnlyHelp'] = 'Nur Administratoren können diesen Attributwert einsehen und bearbeiten';
        $strings['PrivateHelp'] = 'Dieser Attributwert ist nur für den Besitzer der Reservierung und Administratoren sichtbar';
        $strings['LimitAttributeScopeHelp'] = 'Dieses Attribut nur für die ausgewählten Benutzer, Ressourcen oder Ressourcentypen erfassen';
        $strings['SignIn'] = 'Anmelden';
        $strings['AllParticipants'] = 'Alle Teilnehmer';
        $strings['RegisterANewAccount'] = 'Ein neues Benutzerkonto registrieren';
        $strings['Dates'] = 'Daten';
        $strings['More'] = 'Mehr';
        $strings['ResourceAvailability'] = 'Ressourcen Verfügbarkeit';
        $strings['UnavailableAllDay'] = 'Ganzer Tag nicht verfügbar';
        $strings['AvailableUntil'] = 'Verfügbar bis';
        $strings['AvailableBeginningAt'] = 'Verfügbar ab';
        $strings['AvailableAt'] = 'Verfügbar um';
        $strings['AllResourceTypes'] = 'Alle Ressourcentypen';
        $strings['AllResourceStatuses'] = 'Alle Ressourcen-Statusangaben';
        $strings['AllowParticipantsToJoin'] = 'Erlaube Teilnehmern, beizutreten';
        $strings['Join'] = 'Beitreten';
        $strings['YouAreAParticipant'] = 'Sie sind Teilnehmer dieser Reservierung';
        $strings['YouAreInvited'] = 'Sie sind zu dieser Reservierung eingeladen';
        $strings['YouCanJoinThisReservation'] = 'Sie können dieser Reservierung beitreten';
        $strings['Import'] = 'Importieren';
        $strings['GetTemplate'] = 'Vorlage herunterladen';
        $strings['UserImportInstructions'] = 'Eine CSV-Datei ist erforderlich. Die Felder für Benutzername und E-Mail-Adresse müssen ausgefüllt sein. Wenn die anderen Felder frei sind, werden die Standardwerte gesetzt und das Passwort \'password\' vergeben. Die Vorlage dient als Beispiel.';
        $strings['RowsImported'] = 'Zeilen importiert';
        $strings['RowsSkipped'] = 'Zeilen übersprungen';
        $strings['Columns'] = 'Zeilen';
        $strings['Reserve'] = 'Reservieren';
        $strings['AllDay'] = 'Ganzer Tag';
        $strings['Everyday'] = 'Jeden Tag';
        $strings['IncludingCompletedReservations'] = 'Inklusive Abgeschlossene Reservierungen';
        $strings['NotCountingCompletedReservations'] = 'Abgeschlossene Reservierungen werden nicht mitgezählt';
        $strings['RetrySkipConflicts'] = 'In Konflikt stehende Reservierungen werden übersprungen';
        $strings['Retry'] = 'Wiederholen';
        $strings['RemoveExistingPermissions'] = 'Bestehende Berechtigungen löschen?';
        $strings['Continue'] = 'Weiter';
        $strings['WeNeedYourEmailAddress'] = 'Sie müssen Ihre E-Mail-Adresse angeben, um die Reservierung anzulegen';
        $strings['ResourceColor'] = 'Ressourcen-Farbe';
        $strings['DateTime'] = 'Datum Zeit';
        $strings['AutoReleaseNotification'] = 'Wird automatisch freigegeben, wenn Sie sich nicht innerhalb von %s Minuten einchecken';
        $strings['RequiresCheckInNotification'] = 'Erfordert Ein- und Auschecken';
        $strings['NoCheckInRequiredNotification'] = 'Erfordert kein Ein- und Auschecken';
        $strings['RequiresApproval'] = 'Bestätigung erforderlich';
        $strings['CheckingIn'] = 'Checke ein';
        $strings['CheckingOut'] = 'Checke aus';
        $strings['CheckIn'] = 'Einchecken';
        $strings['CheckOut'] = 'Auschecken';
        $strings['ReleasedIn'] = 'Freigabe in';
        $strings['CheckedInSuccess'] = 'Sie sind eingecheckt';
        $strings['CheckedOutSuccess'] = 'Sie sind ausgecheckt';
        $strings['CheckInFailed'] = 'Einchecken war nicht möglich';
        $strings['CheckOutFailed'] = 'Auschecken war nicht möglich';
        $strings['CheckInTime'] = 'Zeit des Eincheckens';
        $strings['CheckOutTime'] = 'Zeit des Auscheckens';
        $strings['OriginalEndDate'] = 'Ursprüngliches Ende';
        $strings['SpecificDates'] = 'Zeige spezielle Daten';
        $strings['Users'] = 'Benutzer';
        $strings['Guest'] = 'Gast';
        $strings['ResourceDisplayPrompt'] = 'Anzuzeigende Ressource';
        $strings['Credits'] = 'Punkte';
        $strings['AvailableCredits'] = 'Verfügbare Punkte';
        $strings['CreditUsagePerSlot'] = 'Erfordert %s Punkte pro Zeitfenster (vergünstigter Tarif)';
        $strings['PeakCreditUsagePerSlot'] = 'Erfordert %s Punkte pro Zeitfenster (Standard-Tarif)';
        $strings['CreditsRule'] = 'Hierfür sind %s Punkte notwendig, Sie haben aber nur %s Punkte';
        $strings['PeakTimes'] = 'Zeiten für den Standard-Tarif';
        $strings['AllYear'] = 'ganzjährig';
        $strings['MoreOptions'] = 'Mehr Optionen';
        $strings['SendAsEmail'] = 'Als E-Mail senden';
        $strings['UsersInGroups'] = 'Benutzer in Gruppen';
        $strings['UsersWithAccessToResources'] = 'Benutzer mit Zugriff auf Ressourcen';
        $strings['AnnouncementSubject'] = '%s hat eine Ankündigung veröffentlicht';
        $strings['AnnouncementEmailNotice'] = 'Diese Ankündigung wird den Benutzern als E-Mail zugestellt';
        $strings['Day'] = 'Tag';
        $strings['NotifyWhenAvailable'] = 'Benachrichtige mich, wenn verfügbar';
        $strings['AddingToWaitlist'] = 'Füge Sie zur Warteliste hinzu';
        $strings['WaitlistRequestAdded'] = 'Sie werden benachrichtigt, wenn diese Zeit frei wird';
        $strings['PrintQRCode'] = 'QR-Code drucken';
        $strings['FindATime'] = 'Termin finden';
        $strings['AnyResource'] = 'Irgendeine Ressource';
        $strings['ThisWeek'] = 'Diese Woche';
        $strings['Hours'] = 'Stunden';
        $strings['Minutes'] = 'Minuten';
        $strings['ImportICS'] = 'Aus ICS-Datei importieren';
        $strings['ImportQuartzy'] = 'Von Quartzy importieren';
        $strings['OnlyIcs'] = 'Nur ICS-Dateien können hochgeladen werden.';
        $strings['IcsLocationsAsResources'] = 'Positionen werden als Ressourcen importiert.';
        $strings['IcsMissingOrganizer'] = 'Für eine Buchung ohne Organisator wird der aktuelle Benutzer eingetragen.';
        $strings['IcsWarning'] = 'Reservationen werden nicht forciert, da Konflikte, Duplikate etc. möglich sind.';
        $strings['BlackoutAroundConflicts'] = 'In Konflikt stehende Reservierungen werden von Sperrzeiten umgeben';
        $strings['DuplicateReservation'] = 'Reservierung kopieren';
        $strings['UnavailableNow'] = 'Jetzt nicht verfügbar';
        $strings['ReserveLater'] = 'Später reservieren';
        $strings['CollectedFor'] = 'Gesammelt für';
        $strings['IncludeDeleted'] = 'Inklusive gelöschte Reservierungen';
        $strings['Deleted'] = 'Gelöscht';
        $strings['Back'] = 'Zurück';
        $strings['Forward'] = 'Vor';
        $strings['DateRange'] = 'Zeitspanne';
        $strings['Copy'] = 'Kopieren';
        $strings['Detect'] = 'Erkennen';
        $strings['Autofill'] = 'Automatisches Ausfüllen';
        $strings['NameOrEmail'] = 'Name oder E-Mail-Adresse';
        $strings['ImportResources'] = 'Ressourcen importieren';
        $strings['ExportResources'] = 'Ressourcen exportieren';
        $strings['ResourceImportInstructions'] = '<ul><li>Die Datei muss im CSV-Format mit UTF-8 Kodierung vorliegen.</li><li>Name ist ein Pflichtfeld. Sollten andere Felder leer bleiben, werden Standardwerte gesetzt.</li><li>Statusoptionen sind \'Verfügbar\', \'Nicht Verfügbar\' und \'Versteckt\'.</li><li>Farben sollten als Hex-Werte angegeben werden, z.B. #ffffff.</li><li>Die Spalten zur automatischen Zuweisung und Bestätigung können wahr oder falsch sein.</li><li>Die Attribute werden nicht auf Gültigkeit überprüft.</li><li>Trenne mehrere Ressourcengruppen durch Kommata.</li><li>Benutze die beiliegende Vorlage als Beispiel.</li></ul>';
        $strings['ReservationImportInstructions'] = '<ul><li>Die Datei muss im CSV-Format mit UTF-8 Kodierung vorliegen.</li><li>E-Mail, Ressourcennamen, Beginn und Ende sind Pflichtfelder.</li><li>Beginn und Ende müssen vollständig mit Datum und Zeit angegeben werden. Das empfohlene Format ist YYYY-mm-dd HH:mm (2017-12-31 20:30).</li><li>Regeln, Konflikte und zulässige Zeitslots werden nicht überprüft.</li><li>Benachrichtigungen werden nicht verschickt.</li><li>Die Attribute werden nicht auf Gültigkeit überprüft.</li><li>Trenne mehrere Ressourcengruppen durch Kommata.</li><li>Benutze die beiliegende Vorlage als Beispiel.</li></ul>';
        $strings['AutoReleaseMinutes'] = 'Automatische Freigabe Minuten';
        $strings['CreditsPeak'] = 'Punkte (Hauptzeit)';
        $strings['CreditsOffPeak'] = 'Punkte (Nebenzeit)';
        $strings['ResourceMinLengthCsv'] = 'Minimale Dauer der Reservierung';
        $strings['ResourceMaxLengthCsv'] = 'Maximale Dauer der Reservierung';
        $strings['ResourceBufferTimeCsv'] = 'Pufferzeit';
        $strings['ResourceMinNoticeAddCsv'] = 'Vorankündigung zum Hinzufügen von Reservierungen';
        $strings['ResourceMinNoticeUpdateCsv'] = 'Vorankündigung zum Ändern von Reservierungen';
        $strings['ResourceMinNoticeDeleteCsv'] = 'Vorankündigung zum Löschen von Reservierungen';
        $strings['ResourceMaxNoticeCsv'] = 'Maximales Ende der Reservierung';
        $strings['Export'] = 'Export';
        $strings['DeleteMultipleUserWarning'] = 'Das Löschen dieser Nutzer wird alle ihre aktuellen, zukünftigen und vergangenen Reservierungen löschen. Es werden keine E-Mails versendet.';
        $strings['DeleteMultipleReservationsWarning'] = 'Es werden alle Reservierungen gelöscht. Es werden keine E-Mails versendet.';
        $strings['ErrorMovingReservation'] = 'Fehler beim Verschieben der Reservierung';
        $strings['SelectUser'] = 'Benutzer auswählen';
        $strings['InviteUsers'] = 'Benutzer einladen';
        $strings['InviteUsersLabel'] = 'Geben Sie die E-Mail-Adressen der Personen ein, die eingeladen werden sollen';
        $strings['ApplyToCurrentUsers'] = 'Auf aktuelle Benutzer anwenden';
        $strings['ReasonText'] = 'Begründung Text';
        $strings['NoAvailableMatchingTimes'] = 'Es sind keine Zeiträume verfügbar, die zu Ihrer Suche passen';
        $strings['AvailableTimesFound'] = 'Verfügbare Zeiträume gefunden: %s';
        $strings['Schedules'] = 'Terminpläne';
        $strings['NotifyUser'] = 'Benutzer benachrichtigen';
        $strings['UpdateUsersOnImport'] = 'Aktualisiere vorhandene Benutzer, falls die E-Mail bereits existiert';
        $strings['UpdateResourcesOnImport'] = 'Aktualisiere vorhandene Ressourcen, falls der Name bereits existiert';
        $strings['Reject'] = 'Ablehnen';
        $strings['CheckingAvailability'] = 'Überprüfe Verfügbarkeit';
        $strings['CreditPurchaseNotEnabled'] = 'Die Möglichkeit Punkte zu kaufen ist nicht aktiviert';
        $strings['CreditsCost'] = 'Jeder Punkt kostet';
        $strings['Currency'] = 'Währung';
        $strings['PayPalClientId'] = 'PayPal Client ID';
        $strings['PayPalSecret'] = 'PayPal Secret';
        $strings['PayPalEnvironment'] = 'PayPal Environment';
        $strings['Sandbox'] = 'Sandbox';
        $strings['Live'] = 'Live';
        $strings['StripePublishableKey'] = 'Öffentlicher Schlüssel';
        $strings['StripeSecretKey'] = 'Geheimer Schlüssel';
        $strings['CreditsUpdated'] = 'Punktekosten wurden aktualisiert';
        $strings['GatewaysUpdated'] = 'Gateways für Bezahlung wurden aktualisiert';
        $strings['PurchaseSummary'] = 'Zusammenfassung des Einkaufs';
        $strings['EachCreditCosts'] = 'Jeder Punkt kostet';
        $strings['Checkout'] = 'Bezahlen';
        $strings['Quantity'] = 'Anzahl';
        $strings['CreditPurchase'] = 'Punktekauf';
        $strings['EmptyCart'] = 'Der Warenkorb ist leer.';
        $strings['BuyCredits'] = 'Punkte kaufen';
        $strings['CreditsPurchased'] = 'Punkte gekauft.';
        $strings['ViewYourCredits'] = 'Deine Punkte ansehen';
        $strings['TryAgain'] = 'Noch einmal versuchen';
        $strings['PurchaseFailed'] = 'Wir konnten ihre Bezahlung nicht vollständig abwickeln.';
        $strings['NoteCreditsPurchased'] = 'Punkte gekauft';
        $strings['CreditsUpdatedLog'] = 'Punkte aktualisiert durch %s';
        $strings['ReservationCreatedLog'] = 'Reservierung angelegt. Referenznummer %s';
        $strings['ReservationUpdatedLog'] = 'Reservierung aktualisiert. Referenznummer %s';
        $strings['ReservationDeletedLog'] = 'Reservierung gelöscht. Referenznummer %s';
        $strings['BuyMoreCredits'] = 'Mehr Punkte kaufen';
        $strings['Transactions'] = 'Transaktionen';
        $strings['Cost'] = 'Kosten';
        $strings['PaymentGateways'] = 'Gateways für Bezahlung';
        $strings['CreditHistory'] = 'Punkteübersicht';
        $strings['TransactionHistory'] = 'Transaktionsübersicht';
        $strings['Date'] = 'Datum';
        $strings['Note'] = 'Hinweis';
        $strings['CreditsBefore'] = 'Punkte zuvor';
        $strings['CreditsAfter'] = 'Punkte danach';
        $strings['TransactionFee'] = 'Transaktionsgebühr';
        $strings['InvoiceNumber'] = 'Rechnungsnummer';
        $strings['TransactionId'] = 'Transaktions ID';
        $strings['Gateway'] = 'Gateway';
        $strings['GatewayTransactionDate'] = 'Gateway Transaktion Datum';
        $strings['Refund'] = 'Erstattung';
        $strings['IssueRefund'] = 'Erstattung erteilen';
        $strings['RefundIssued'] = 'Erstattung erfolgreich erteilt';
        $strings['RefundAmount'] = 'Betrag der Erstattung';
        $strings['AmountRefunded'] = 'Erstatteter Betrag';
        $strings['FullyRefunded'] = 'Vollständig erstattet';
        $strings['YourCredits'] = 'Deine Punkte';
        $strings['PayWithCard'] = 'Mit Karte bezahlen';
        $strings['or'] = 'oder';
        $strings['CreditsRequired'] = 'Punkte benötigt';
        $strings['AddToGoogleCalendar'] = 'Zu Google Kalender hinzufügen';
        $strings['Image'] = 'Bild';
        $strings['ChooseOrDropFile'] = 'Datei auswählen oder hier per Drag-and-Drop ablegen';
        $strings['SlackBookResource'] = 'Jetzt %s buchen';
        $strings['SlackBookNow'] = 'Jetzt buchen';
        $strings['SlackNotFound'] = 'Wir konnten keine Ressource mit diesem Namen finden. Drücke Jetzt buchen, um eine Reservierung anzulegen.';
        $strings['AutomaticallyAddToGroup'] = 'Füge neue Benutzer automatisch zu dieser Gruppe hinzu';
        $strings['GroupAutomaticallyAdd'] = 'Auto hinzufügen';
        $strings['TermsOfService'] = 'Nutzungsbedingungen';
        $strings['EnterTermsManually'] = 'Bedingungen manuell eingeben';
        $strings['LinkToTerms'] = 'Link zu den Bedingungen';
        $strings['UploadTerms'] = 'Bedingungen hochladen';
        $strings['RequireTermsOfServiceAcknowledgement'] = 'Nutzungsbedingungen müssen akzeptiert werden';
        $strings['UponReservation'] = 'Bei Reservierung';
        $strings['UponRegistration'] = 'Bei Registrierung';
        $strings['ViewTerms'] = 'Nutzungsbedingungen ansehen';
        $strings['IAccept'] = 'Ich akzeptiere';
        $strings['TheTermsOfService'] = 'die Nutzungsbedingungen';
        $strings['DisplayPage'] = 'Seite anzeigen';
        $strings['AvailableAllYear'] = 'Ganzjährig verfügbar';
        $strings['Availability'] = 'Verfügbarkeit';
        $strings['AvailableBetween'] = 'Verfügbar zwischen';
        $strings['ConcurrentYes'] = 'Ressourcen können gleichzeitig von mehr als einer Person gebucht werden';
        $strings['ConcurrentNo'] = 'Ressourcen können nicht gleichzeitig von mehr als einer Person gebucht werden';
        $strings['ScheduleAvailabilityEarly'] = 'Dieser Terminplan ist noch nicht verfügbar. Er wird verfügbar sein';
        $strings['ScheduleAvailabilityLate'] = 'Dieser Terminplan ist nicht mehr verfügbar. Er war verfügbar';
        $strings['ResourceImages'] = 'Ressourcenbilder';
        $strings['FullAccess'] = 'Vollzugriff';
        $strings['ViewOnly'] = 'Nur Ansicht';
        $strings['Purge'] = 'Aus dem System entfernen';
        $strings['UsersWillBeDeleted'] = 'Benutzer werden gelöscht';
        $strings['BlackoutsWillBeDeleted'] = 'Sperrzeiten werden gelöscht';
        $strings['ReservationsWillBePurged'] = 'Reservierungen werden gelöscht und aus dem System entfernt';
        $strings['ReservationsWillBeDeleted'] = 'Reservierungen werden gelöscht';
        $strings['PermanentlyDeleteUsers'] = 'Lösche Benutzer, die nicht angemeldet waren seit';
        $strings['DeleteBlackoutsBefore'] = 'Lösche Sperrzeiten älter als';
        $strings['DeletedReservations'] = 'Gelöschte Reservierungen';
        $strings['DeleteReservationsBefore'] = 'Lösche Reservierungen älter als';
        $strings['PermanentlyPurgeAllDeletedReservations'] = 'Alle gelöschten Reservierungen endgültig löschen';
        $strings['SwitchToACustomLayout'] = 'Layout zu einem angepassten Layout ändern';
        $strings['SwitchToAStandardLayout'] = 'Layout zu einem Standardlayout ändern';
        $strings['ThisScheduleUsesACustomLayout'] = 'Dieser Terminplan nutzt ein angepasstes Layout';
        $strings['ThisScheduleUsesAStandardLayout'] = 'Dieser Terminplan nutzt ein Standardlayout';
        $strings['SwitchLayoutWarning'] = 'Sicher, dass das Layout geändert werden soll? Dadurch werden alle existierenden Zeitfenster gelöscht.';
        $strings['DeleteThisTimeSlot'] = 'Dieses Zeitfenster löschen?';
        $strings['Refresh'] = 'Aktualisieren';
        $strings['ViewReservation'] = 'Reservierung anschauen';
        $strings['PublicId'] = 'Öffentliche Id';
        $strings['Public'] = 'Öffentlich';
        $strings['AtomFeedTitle'] = '%s Reservierungen';
        $strings['DefaultStyle'] = 'Standardstil';
        $strings['Standard'] = 'Standard';
        $strings['Wide'] = 'Breit';
        $strings['Tall'] = 'Schmal';
        $strings['EmailTemplate'] = 'E-Mail-Vorlage';
        $strings['SelectEmailTemplate'] = 'E-Mail-Vorlage auswählen';
        $strings['ReloadOriginalContents'] = 'Ursprüngliche Inhalte wiederherstellen';
        $strings['UpdateEmailTemplateSuccess'] = 'E-Mail-Vorlage aktualisiert';
        $strings['UpdateEmailTemplateFailure'] = 'E-Mail-Vorlage konnte nicht aktualisiert werden. Überprüfen Sie, ob das Verzeichnis schreibbar ist.';
        $strings['BulkResourceDelete'] = 'Löschen mehrerer Ressourcen';
        $strings['NewVersion'] = 'Neue Version!';
        $strings['WhatsNew'] = 'Was ist neu?';
        $strings['OnlyViewedCalendar'] = 'Dieser Terminplan kann nur aus der Kalenderansicht betrachtet werden';
        $strings['Grid'] = 'Raster';
        $strings['List'] = 'Liste';
        $strings['NoReservationsFound'] = 'Keine Reservierung gefunden';
        $strings['EmailReservation'] = 'E-Mail-Reservierung';
        $strings['AdHocMeeting'] = 'Ad hoc-Meeting';
        $strings['NextReservation'] = 'Nächste Reservierung';
        $strings['ReservationParticipationActivityPreference'] = 'Wenn jemand meiner Reservierung beitritt oder sie verlässt';
        $strings['Utilization'] = 'Auslastung';
        $strings['SpecificTime'] = 'Spezifische Zeit';
        $strings['ReservationSeriesEndingPreference'] = 'Wenn die Serie meiner wiederkehrenden Reservierungen endet';
        $strings['NotAttending'] = 'Nicht teilnehmen';
        $strings['ViewAvailability'] = 'View Availability';
        $strings['ReservationDetails'] = 'Reservierungsdetails';
        $strings['StartTime'] = 'Startzeit';
        $strings['EndTime'] = 'Endzeit';
        $strings['New'] = 'Neu';
        $strings['Updated'] = 'Aktualisiert';
        $strings['Custom'] = 'Benutzerdefiniert';
        $strings['AddDate'] = 'Datum hinzufügen';
        $strings['RepeatOn'] = 'Wiederholen am';
        $strings['ScheduleConcurrentMaximum'] = 'Maximal <b>%s</b> Ressourcen können gleichzeitig reserviert werden';
        $strings['ScheduleResourcesPerReservationMaximum'] = 'Jede Reservierung ist auf maximal <b>%s</b> Ressourcen beschränkt';
        $strings['ResourceConcurrentReservations'] = 'Lasse %s gleichzeitige Reservierungen zu';
        $strings['ResourceDisplayInstructions'] = 'Keine Ressource ausgewählt. Die URL zum Anzeigen einer Ressource finden Sie unter Anwendungsverwaltung, Ressourcen. Die Ressource muss öffentlich einsehbar sein.';
        $strings['Owner'] = 'Besitzer';
        $strings['MaximumConcurrentReservations'] = 'Maximale gleichzeitige Reservierungen';
        $strings['NotifyUsers'] = 'Benutzer benachrichtigen';
        $strings['Message'] = 'Nachricht';
        $strings['AllUsersWhoHaveAReservationInTheNext'] = 'Jemand mit einer Reservierung in den nächsten';
        $strings['ChangeResourceStatus'] = 'Ressourcenstatus ändern';
        $strings['UpdateGroupsOnImport'] = 'Bestehende Gruppe ändern, wenn sie gefunden wird';
        $strings['GroupsImportInstructions'] = '<ul><li>Datei muss im CSV-Format sein.</li><li>Name ist obligatorisch.</li><li>Teilnehmerlisten sind kommagetrennte Listen von E-Mails.</li><li>Eine leere Teilnehmerliste lässt diese unverändert, wenn Gruppen aktualisiert werden.</li><li>Berechtigungslisten sind eine kommagetrennte Liste von Ressourcennamen.</li><li>Leere Berechtigungen lassen die bestehenden unverändert beim Aktualisieren von Gruppen.</li><li>Verwenden Sie die Vorlage als Beispiel.</li></ul>';
        $strings['PhoneRequired'] = 'Telefonnummer wird benötigt.';
        $strings['OrganizationRequired'] = 'Organisation wird benötigt';
        $strings['PositionRequired'] = 'Position wird benötigt';
        $strings['GroupMembership'] = 'Gruppen-Mitgliedschaft';
        $strings['AvailableGroups'] = 'Verfügbare Gruppen';
        $strings['CheckingAvailabilityError'] = 'Ressourcenverfügbarkeit kann nicht abgefragt werden - zu viele Ressourcen';

        // End Strings

        // Install
        $strings['InstallApplication'] = 'Installiere LibreBooking (Nur mit MySQL)';
        $strings['IncorrectInstallPassword'] = 'Sorry, das Installationspasswort war falsch.';
        $strings['SetInstallPassword'] = 'Sie müssen ein Installationspasswort setzen, bevor die Installation ausgeführt werden kann.';
        $strings['InstallPasswordInstructions'] = 'In %s bitte ein %s Passwort setzen, das zufällig und schwer zu erraten ist, dann auf diese Seite zurück. <br/> Sie können %s verwenden.';
        $strings['NoUpgradeNeeded'] = 'LibreBooking ist auf dem neuesten Stand. Es ist kein Upgrade erforderlich.';
        $strings['ProvideInstallPassword'] = 'Bitte geben Sie Ihr Installationspasswort ein.';
        $strings['InstallPasswordLocation'] = 'Dies finden Sie in %s in %s.';
        $strings['VerifyInstallSettings'] = 'Überprüfen Sie die folgenden Standardeinstellungen, bevor Sie fortfahren. Sie können die Einstellungen in %s ändern.';
        $strings['DatabaseName'] = 'Datenbank Name';
        $strings['DatabaseUser'] = 'Datenbank Benutzer';
        $strings['DatabaseHost'] = 'Datenbank Host';
        $strings['DatabaseCredentials'] = 'Sie müssen Anmeldeinformationen eines MySQL-Benutzers angeben, der Rechte zur Erstellung von Datenbanken hat. Wenn Sie keinen haben, wenden Sie sich an Ihren Datenbank-Administrator. In vielen Fällen wird root funktionieren.';
        $strings['MySQLUser'] = 'MySQL-Benutzer';
        $strings['InstallDatabaseUserRequired'] = 'Geben Sie den MySQL-Benutzer ein. Es wurde nichts geändert.';
        $strings['InstallOptionsWarning'] = 'Die folgenden Optionen werden wahrscheinlich nicht in einer gehosteten Umgebung funktionieren. Wenn Sie in einer gehosteten Umgebung installieren, verwenden Sie MySQL-Assistenz Werkzeuge, um diese Schritte abzuschließen.';
        $strings['CreateDatabase'] = 'Erstelle eine Datenbank';
        $strings['CreateDatabaseUser'] = 'Erstelle einen Datenbank Benutzer';
        $strings['PopulateExampleData'] = 'Importieren Sie Beispiel-Daten. Es wird ein Admin-Benutzerkonto: <code>admin</code>/<code>password</code> und ein normales Benutzerkonto: <code>user</code>/<code>password</code> erstellt.';
        $strings['DataWipeWarning'] = 'Achtung: Es werden alle existierenden Daten gelöscht.';
        $strings['RunInstallation'] = 'Installation starten';
        $strings['SchemaVersions'] = 'LibreBooking %s benötigt die Datenbankschema-Version <b>%s</b>. Diese Datenbank hat die Schemaversion <b>%s</b>.';
        $strings['RunUpgrade'] = 'Upgrade starten';
        $strings['SchemaTooOldToUpgrade'] = 'Diese Datenbank ist zu alt für ein Upgrade mit dieser Version, die ein Upgrade erst ab der Datenbankschema-Version %s unterstützt. Führen Sie zuerst das Upgrade der Datenbank mit LibreBooking 8.0 durch und kehren Sie dann zu dieser Seite zurück.';
        $strings['SchemaVersionUnknown'] = 'Die Datenbank enthält Tabellen, aber ihre Schemaversion kann nicht ermittelt werden. Daher wird kein Upgrade angeboten. Das Installationsprogramm kann nicht erkennen, welcher von zwei Fällen vorliegt. Wenn die Tabellen von einer neuen Installation stammen, die fehlgeschlagen ist, entfernen Sie sie und kehren Sie zu dieser Seite zurück, um erneut zu installieren. Wenn es sich um eine bestehende Installation handelt, behalten Sie die Datenbank und führen Sie kein Upgrade mit einer älteren Version durch. Prüfen Sie zuerst die Tabellen, stellen Sie dann die Tabelle dbversion aus einer Sicherung wieder her oder tragen Sie ihre Zeilen erneut ein, und kehren Sie zu dieser Seite zurück. Die Installationsanleitung beschreibt beide Fälle.';
        $strings['Executing'] = 'Ausführung';
        $strings['StatementFailed'] = 'Fehler. Details:';
        $strings['SQLStatement'] = 'SQL Statement:';
        $strings['ErrorCode'] = 'Fehler-Code:';
        $strings['ErrorText'] = 'Fehler:';
        $strings['InstallationSuccess'] = 'Installation erfolgreich abgeschlossen!';
        $strings['SampleDataIncomplete'] = 'LibreBooking ist installiert, aber die Beispiel-Daten wurden nicht vollständig geladen. Einige Beispiel-Datensätze, darunter die Beispiel-Benutzerkonten, sind möglicherweise vorhanden. Sie können die Installation so verwenden oder die Datenbank löschen und erneut installieren, um alle Beispiel-Daten zu erhalten.';
        $strings['RegisterAdminUser'] = 'Registrieren Sie Ihren Admin-Benutzer. Dies ist erforderlich, wenn Sie die Beispiel-Daten nicht importiert haben. Stellen Sie sicher, dass $conf[\'settings\'][\'allow.self.registration\'] = \'true\' in Ihrer %s-Datei ist.';
        $strings['LoginWithSampleAccounts'] = 'Wenn Sie die Beispiel-Daten importiert haben, können Sie sich mit <code>admin</code>/<code>password</code> als Admin Benutzer oder mit <code>user</code>/<code>password</code> als Benutzer anmelden.';
        $strings['DatabaseUpgraded'] = 'Die Datenbank hat jetzt die Schemaversion %s.';
        $strings['InstallUpgradeConfig'] = 'Es wird empfohlen, dass Sie Ihre Konfigurationsdatei aktualisieren.';
        $strings['InstallationFailure'] = 'Es gab Probleme mit der Installation. Bitte korrigieren Sie sie und wiederholen Sie die Installation.';
        $strings['ConfigureApplication'] = 'LibreBooking konfigurieren';
        $strings['ConfigUpdateSuccess'] = 'Ihre Konfigurationsdatei ist nun auf dem neuesten Stand!';
        $strings['ConfigUpdateFailure'] = 'Wir konnten die Konfigurationsdatei nicht automatisch aktualisieren. Bitte überschreiben Sie den Inhalt der config.php mit den folgenden Werten:';
        $strings['ScriptUrlWarning'] = 'Die <em>script.url</em> is möglicherweise falsch. Die aktuelle Einstellung ist <strong>%s</strong>, während wir glauben, dass es <strong>%s</strong> sein sollte';
        // End Install

        // Errors
        $strings['LoginError'] = 'Benutzername oder Passwort falsch';
        $strings['LdapConnectionErrorMessage'] = 'Es konnte keine Verbindung zum LDAP-Server hergestellt werden. Bitte kontaktieren Sie Ihren Administrator.';
        $strings['LdapDependencyMissingMessage'] = 'Die LDAP-Authentifizierung ist nicht verfügbar, da pear/net_ldap2 fehlt. Installieren Sie es mit: composer require pear/net_ldap2';
        $strings['ReservationFailed'] = 'Ihre Reservierung konnte nicht angelegt werden';
        $strings['MinNoticeError'] = 'Diese Reservierung benötigt eine Vorankündigung. Der früheste zu reservierende Zeitpunkt ist %s.';
        $strings['MinNoticeErrorUpdate'] = 'Ändern dieser Reservierung benötigt eine Vorankündigung. Reservierungen vor %s dürfen nicht verändert werden.';
        $strings['MinNoticeErrorDelete'] = 'Das Löschen dieser Reservierung benötigt eine Vorankündigung. Reservierungen vor %s dürfen nicht gelöscht werden.';
        $strings['MaxNoticeError'] = 'Die Reservierung liegt zu weit in der Zukunft. Der späteste Zeitpunkt ist %s.';
        $strings['MinDurationError'] = 'Diese Reservierung muss mindestens %s dauern.';
        $strings['MaxDurationError'] = 'Diese Reservierung kann nicht länger als %s dauern.';
        $strings['ConflictingAccessoryDates'] = 'Es gibt nicht genug der folgenden Zubehörteile:';
        $strings['NoResourcePermission'] = 'Sie haben keine Berechtigung für eine oder mehrere der angefragten Ressourcen';
        $strings['ConflictingReservationDates'] = 'Es gibt in Konflikt stehende Reservierungen an folgenden Tagen:';
        $strings['StartDateBeforeEndDateRule'] = 'Der Startzeitpunkt muss vor dem Endzeitpunkt liegen';
        $strings['RecurringWithoutTerminationRule'] = 'Ein Enddatum ist für wiederkehrende Blockierungen erforderlich.';
        $strings['StartIsInPast'] = 'Der Startzeitpunkt darf nicht in der Vergangenheit liegen';
        $strings['EmailDisabled'] = 'E-Mail-Benachrichtigungen wurden vom Administrator deaktiviert';
        $strings['EmailNotConfiguredWarning'] = 'E-Mail ist eingeschaltet, aber es ist kein Mailserver konfiguriert, daher können keine E-Mails gesendet werden. Konfigurieren Sie SMTP oder schalten Sie E-Mail aus.';
        $strings['EmailActivationWithoutEmailWarning'] = 'E-Mail ist ausgeschaltet, aber neue Konten müssen per E-Mail aktiviert werden. Neue Benutzer bleiben ausstehend, bis ein Administrator sie aktiviert. Schalten Sie E-Mail ein oder verlangen Sie keine Aktivierung per E-Mail mehr.';
        $strings['PasswordResetWithoutEmailWarning'] = 'E-Mail ist ausgeschaltet, aber das Zurücksetzen des Passworts ist erlaubt, daher wird die E-Mail zum Zurücksetzen nie gesendet. Schalten Sie E-Mail ein.';
        $strings['EmailSettingsLink'] = 'E-Mail-Einstellungen';
        $strings['DatabaseUpgradePendingWarning'] = 'Die Datenbank wurde noch nicht auf diese Version aktualisiert, daher können einige Seiten fehlschlagen. Führen Sie das Datenbank-Upgrade aus.';
        $strings['DatabaseUpgradeLink'] = 'Datenbank-Upgrade';
        $strings['ValidLayoutRequired'] = 'Zeitfenster müssen für alle 24 Stunden eines Tages vorgegeben werden, von und bis 0 Uhr.';
        $strings['CustomAttributeErrors'] = 'Es gibt Probleme mit den von Ihnen hinzugefügten Attributen:';
        $strings['CustomAttributeRequired'] = '%s ist ein Pflichtfeld';
        $strings['CustomAttributeInvalid'] = 'Der Wert für %s ist ungültig';
        $strings['AttachmentLoadingError'] = 'Sorry, es gab ein Problem beim Laden der angeforderten Datei.';
        $strings['InvalidAttachmentExtension'] = 'Sie können nur Dateien dieses Typs hochladen: %s';
        $strings['AttachmentUploadFailed'] = 'Die Datei %s konnte nicht hochgeladen werden. Die maximale Upload-Größe beträgt %s MB.';
        $strings['InvalidStartSlot'] = 'Die angeforderte Startzeit ist nicht gültig.';
        $strings['InvalidEndSlot'] = 'Die angeforderte Endzeit ist nicht gültig.';
        $strings['MaxParticipantsError'] = '%s ist für maximal %s Teilnehmer.';
        $strings['ReservationCriticalError'] = 'Es kam zu einem kritischen Fehler beim Speichern Ihrer Reservierung. Wenn das Problem weiterhin besteht, wenden Sie sich an Ihren Systemadministrator.';
        $strings['InvalidStartReminderTime'] = 'Ungültige Start-Erinnerungszeit.';
        $strings['InvalidEndReminderTime'] = 'Ungültige End-Erinnerungszeit.';
        $strings['QuotaExceeded'] = 'Kontingentgrenze überschritten.';
        $strings['MultiDayRule'] = '%s erlaubt keine Reservierung über Tagesgrenzen.';
        $strings['InvalidReservationData'] = 'Es gab Probleme mit Ihrer Reservierungsanfrage.';
        $strings['PasswordError'] = 'Das Passwort muss mindestens %s Buchstaben, mindestens %s Ziffern und mindestens %s Sonderzeichen enthalten.';
        $strings['PasswordErrorRequirements'] = 'Das Passwort muss eine Kombination von mindestens %s Groß- und Kleinbuchstaben, %s Ziffern und %s Sonderzeichen enthalten.';
        $strings['NoReservationAccess'] = 'Sie dürfen diese Reservierung nicht verändern.';
        $strings['PasswordControlledExternallyError'] = 'Ihr Passwort wird von einem externen System verwaltet und kann deshalb hier nicht aktualisiert werden.';
        $strings['AccessoryResourceRequiredErrorMessage'] = 'Zubehör %s kann nur in Zusammenhang mit Ressource %s gebucht werden';
        $strings['AccessoryMinQuantityErrorMessage'] = 'Sie müssen mindestens %s des Zubehörs %s buchen';
        $strings['AccessoryMaxQuantityErrorMessage'] = 'Sie können nicht mehr als %s des Zubehörs %s buchen';
        $strings['AccessoryResourceAssociationErrorMessage'] = 'Zubehör \'%s\' kann nicht in Zusammenhang mit den angeforderten Ressourcen gebucht werden';
        $strings['NoResources'] = 'Sie haben keine Ressourcen angegeben.';
        $strings['ParticipationNotAllowed'] = 'Sie haben keine Berechtigung, dieser Reservierung beizutreten.';
        $strings['ReservationCannotBeCheckedInTo'] = 'Das Einchecken für diese Reservierung ist nicht möglich vor:';
        $strings['ReservationCannotBeCheckedOutFrom'] = 'Das Auschecken für diese Reservierung ist nicht möglich nach:';
        $strings['InvalidEmailDomain'] = 'Die Domain dieser E-Mail-Adresse ist nicht erlaubt';
        $strings['TermsOfServiceError'] = 'Sie müssen die Nutzungsbedingungen akzeptieren';
        $strings['UserNotFound'] = 'Benutzer nicht gefunden';
        $strings['ScheduleAvailabilityError'] = 'Dieser Terminplan ist nur zwischen %s und %s verfügbar';
        $strings['ReservationNotFoundError'] = 'Reservierung nicht gefunden';
        $strings['ReservationNotAvailable'] = 'Reservierung nicht verfügbar';
        $strings['TitleRequiredRule'] = 'Titel der Reservierung muss eingetragen werden';
        $strings['DescriptionRequiredRule'] = 'Beschreibung der Reservierung muss eingetragen werden';
        $strings['ScheduleResourcesPerReservation'] = 'Maximale Anzahl von Ressourcen pro Reservierung';
        $strings['ScheduleMaximumConcurrent'] = 'Maximale Anzahl von gleichzeitig reservierten Ressourcen';
        $strings['ScheduleMaximumConcurrentNote'] = 'Wenn diese Option gesetzt ist, ist die Gesamtzahl der Ressourcen, die gleichzeitig für diesen Zeitplan reserviert werden können, begrenzt.';
        $strings['ScheduleConcurrentMaximumNone'] = 'Es gibt keine Begrenzung für die Anzahl der gleichzeitig reservierten Ressourcen';
        $strings['ScheduleResourcesPerReservationNone'] = 'Es gibt keine Begrenzung für die Anzahl der Ressourcen pro Reservierung';
        $strings['AllowConcurrentReservations'] = 'Gleichzeitige Reservierungen zulassen';
        $strings['ResourceConcurrentReservationsNone'] = 'Keine gleichzeitigen Reservierungen zulassen';
        // End Errors

        // Page Titles
        $strings['CreateReservation'] = 'Reservierung anlegen';
        $strings['EditReservation'] = 'Reservierung bearbeiten';
        $strings['LogIn'] = 'Anmelden';
        $strings['ManageReservations'] = 'Reservierungen';
        $strings['AwaitingActivation'] = 'Erwarte Aktivierung';
        $strings['PendingApproval'] = 'Bestätigung steht aus';
        $strings['ManageSchedules'] = 'Terminpläne';
        $strings['ManageResources'] = 'Ressourcen';
        $strings['ManageAccessories'] = 'Zubehör';
        $strings['ManageUsers'] = 'Benutzer';
        $strings['ManageGroups'] = 'Gruppen';
        $strings['ManageQuotas'] = 'Zeitkontingente';
        $strings['ManageBlackouts'] = 'Sperrzeiten verwalten';
        $strings['MyDashboard'] = 'Meine Übersicht';
        $strings['ServerSettings'] = 'Server Einstellungen';
        $strings['Dashboard'] = 'Übersicht';
        $strings['Help'] = 'Hilfe';
        $strings['Administration'] = 'Administration';
        $strings['About'] = 'Über';
        $strings['Bookings'] = 'Buchungen';
        $strings['Schedule'] = 'Terminplan';
        $strings['Account'] = 'Benutzerkonto';
        $strings['EditProfile'] = 'Meine persönlichen Daten bearbeiten';
        $strings['FindAnOpening'] = 'Einen Anfang finden';
        $strings['OpenInvitations'] = 'Offene Einladungen';
        $strings['ResourceCalendar'] = 'Ressourcen Kalender';
        $strings['Reservation'] = 'Neue Reservierung';
        $strings['Install'] = 'Installation';
        $strings['ChangePassword'] = 'Passwort ändern';
        $strings['MyAccount'] = 'Mein Benutzerkonto';
        $strings['Profile'] = 'Persönliche Daten';
        $strings['ApplicationManagement'] = 'Anwendungsverwaltung';
        $strings['ForgotPassword'] = 'Passwort vergessen';
        $strings['NotificationPreferences'] = 'Benachrichtigungseinstellungen';
        $strings['ManageAnnouncements'] = 'Ankündigungen';
        $strings['Responsibilities'] = 'Zuständigkeiten';
        $strings['GroupReservations'] = 'Gruppenreservierungen';
        $strings['ResourceReservations'] = 'Ressourcen-Reservierungen';
        $strings['Customization'] = 'Anpassungen';
        $strings['Attributes'] = 'Attribute';
        $strings['AccountActivation'] = 'Benutzerkonto aktivieren';
        $strings['ScheduleReservations'] = 'Reservierungsplanung';
        $strings['Reports'] = 'Berichte';
        $strings['GenerateReport'] = 'Neuen Bericht erstellen';
        $strings['MySavedReports'] = 'Meine gespeicherten Berichte';
        $strings['CommonReports'] = 'Standard-Berichte';
        $strings['ViewDay'] = 'Zeige Tag';
        $strings['Group'] = 'Gruppe';
        $strings['ManageConfiguration'] = 'Programm-Konfiguration';
        $strings['LookAndFeel'] = 'Logo und CSS-Änderung';
        $strings['ManageResourceGroups'] = 'Ressourcen-Gruppen';
        $strings['ManageResourceTypes'] = 'Ressourcen-Typen';
        $strings['ManageResourceStatus'] = 'Ressourcen-Statusangaben';
        $strings['ReservationColors'] = 'Reservierungsfarben';
        $strings['SearchReservations'] = 'Reservierungen finden';
        $strings['ManagePayments'] = 'Zahlungen';
        $strings['ViewCalendar'] = 'Kalender anschauen';
        $strings['DataCleanup'] = 'Daten aufräumen';
        $strings['ManageEmailTemplates'] = 'E-Mail-Vorlagen bearbeiten';
        // End Page Titles

        // Day representations
        $strings['DaySundaySingle'] = 'S';
        $strings['DayMondaySingle'] = 'M';
        $strings['DayTuesdaySingle'] = 'D';
        $strings['DayWednesdaySingle'] = 'M';
        $strings['DayThursdaySingle'] = 'D';
        $strings['DayFridaySingle'] = 'F';
        $strings['DaySaturdaySingle'] = 'S';

        $strings['DaySundayAbbr'] = 'So';
        $strings['DayMondayAbbr'] = 'Mo';
        $strings['DayTuesdayAbbr'] = 'Di';
        $strings['DayWednesdayAbbr'] = 'Mi';
        $strings['DayThursdayAbbr'] = 'Do';
        $strings['DayFridayAbbr'] = 'Fr';
        $strings['DaySaturdayAbbr'] = 'Sa';
        // End Day representations

        // Email Subjects
        $strings['ReservationApprovedSubject'] = 'Ihre Reservierung wurde genehmigt';
        $strings['ReservationCreatedSubject'] = 'Ihre Reservierung wurde angelegt';
        $strings['ReservationUpdatedSubject'] = 'Ihre Reservierung wurde aktualisiert';
        $strings['ReservationDeletedSubject'] = 'Ihre Reservierung wurde gelöscht';
        $strings['ReservationCreatedAdminSubject'] = 'Benachrichtigung: Eine Reservierung wurde angelegt';
        $strings['ReservationUpdatedAdminSubject'] = 'Benachrichtigung: Eine Reservierung wurde aktualisiert';
        $strings['ReservationDeleteAdminSubject'] = 'Benachrichtigung: Eine Reservierung wurde gelöscht';
        $strings['ReservationApprovalAdminSubject'] = 'Benachrichtigung: Eine Reservierung erfordert Ihre Bestätigung';
        $strings['ParticipantAddedSubject'] = 'Reservierungsteilnahme';
        $strings['ParticipantDeletedSubject'] = 'Reservierung gelöscht';
        $strings['InviteeAddedSubject'] = 'Reservierungseinladung';
        $strings['ResetPasswordRequest'] = 'Anfrage zum Zurücksetzen des Passworts';
        $strings['ActivateYourAccount'] = 'Bitte aktivieren Sie Ihr Benutzerkonto';
        $strings['ReportSubject'] = 'Ihr angeforderter Bericht (%s)';
        $strings['ReservationStartingSoonSubject'] = 'Ihre Reservierung für %s beginnt bald';
        $strings['ReservationEndingSoonSubject'] = 'Ihre Reservierung für %s endet bald';
        $strings['UserAdded'] = 'Ein neuer Benutzer wurde hinzugefügt';
        $strings['UserDeleted'] = 'Das Benutzerkonto %s wurde von %s gelöscht';
        $strings['GuestAccountCreatedSubject'] = 'Ihre Benutzer-Details';
        $strings['AccountCreatedSubject'] = 'Ihre Benutzer-Details';
        $strings['InviteUserSubject'] = '%s hat Sie zu %s eingeladen';

        $strings['ReservationApprovedSubjectWithResource'] = 'Reservierung für %s wurde bestätigt';
        $strings['ReservationCreatedSubjectWithResource'] = 'Reservierung angelegt für %s';
        $strings['ReservationUpdatedSubjectWithResource'] = 'Reservierung aktualisiert für %s';
        $strings['ReservationDeletedSubjectWithResource'] = 'Reservierung gelöscht für %s';
        $strings['ReservationCreatedAdminSubjectWithResource'] = 'Benachrichtigung: Reservierung für %s angelegt';
        $strings['ReservationUpdatedAdminSubjectWithResource'] = 'Benachrichtigung: Reservierung für %s aktualisiert';
        $strings['ReservationDeleteAdminSubjectWithResource'] = 'Benachrichtigung: Reservierung für %s gelöscht';
        $strings['ReservationApprovalAdminSubjectWithResource'] = 'Benachrichtigung: Reservierung für %s erfordert Ihre Bestätigung';
        $strings['ParticipantAddedSubjectWithResource'] = '%s hat Sie zu einer Reservierung für %s hinzugefügt';
        $strings['ParticipantDeletedSubjectWithResource'] = '%s hat eine Reservierung für %s gelöscht';
        $strings['InviteeAddedSubjectWithResource'] = '%s hat Sie zu einer Reservierung für %s eingeladen';
        $strings['MissedCheckinEmailSubject'] = 'Einchecken verpasst für %s';
        // End Email Subjects

        //NEEDS CHECKING
        //Past Reservations
        $strings['NoPastReservations'] = 'Sie haben keine vergangenen Reservierungen';
        $strings['PastReservations'] = 'Vergangene Reservierungen';
        $strings['AllNoPastReservations'] = 'Es gibt keine vergangenen Reservierungen in den letzten %s Tagen';
        $strings['AllPastReservations'] = 'Alle vergangenen Reservierungen';
        $strings['Yesterday'] = 'Gestern';
        $strings['EarlierThisWeek'] = 'Früher in dieser Woche';
        $strings['PreviousWeek'] = 'Vorherige Woche';
        //End Past Reservations

        //Group Upcoming Reservations
        $strings['NoGroupUpcomingReservations'] = 'Ihre Gruppe hat keine kommenden Reservierungen';
        $strings['GroupUpcomingReservations'] = 'Kommende Reservierungen meiner Gruppe(n)';
        //End Group Upcoming Reservations

        //Facebook Login SDK Error
        $strings['FacebookLoginErrorMessage'] = 'Bei der Anmeldung mit Facebook ist ein Fehler aufgetreten. Bitte versuchen Sie es erneut.';
        //End Facebook Login SDK Error

        //Pending Approval Reservations in Dashboard
        $strings['NoPendingApprovalReservations'] = 'Sie haben keine Reservierungen, die auf Genehmigung warten';
        $strings['PendingApprovalReservations'] = 'Reservierungen zur Genehmigung ausstehend';
        $strings['LaterThisMonth'] = 'Später in diesem Monat';
        $strings['LaterThisYear'] = 'Später in diesem Jahr';
        //End Pending Approval Reservations in Dashboard

        //Missing Check In/Out Reservations in Dashboard
        $strings['NoMissingCheckOutReservations'] = 'Es gibt keine fehlenden Auscheck-Reservierungen';
        $strings['MissingCheckOutReservations'] = 'Fehlende Auscheck-Reservierungen';
        //End Missing Check In/Out Reservations in Dashboard

        //Schedule Resource Permissions
        $strings['NoResourcePermissions'] = 'Detailansicht gesperrt: Berechtigung für eine der verbundenen Ressourcen erforderlich';
        //End Schedule Resource Permissions
        //END NEEDS CHECKING

        $this->Strings = $strings;

        return $this->Strings;
    }

    /**
     * @return array
     */
    protected function _LoadDays()
    {
        $days = parent::_LoadDays();

        /***
         * DAY NAMES
         * All of these arrays MUST start with Sunday as the first element
         * and go through the seven day week, ending on Saturday
         ***/
        // The full day name
        $days['full'] = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
        // The three letter abbreviation
        $days['abbr'] = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
        // The two letter abbreviation
        $days['two'] = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
        // The one letter abbreviation
        $days['letter'] = ['S', 'M', 'D', 'M', 'D', 'F', 'S'];

        $this->Days = $days;

        return $this->Days;
    }

    /**
     * @return array
     */
    protected function _LoadMonths()
    {
        $months = parent::_LoadMonths();

        /***
         * MONTH NAMES
         * All of these arrays MUST start with January as the first element
         * and go through the twelve months of the year, ending on December
         ***/
        // The full month name
        $months['full'] = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
        // The three letter month name
        $months['abbr'] = ['Jan', 'Feb', 'Mrz', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'];

        $this->Months = $months;

        return $this->Months;
    }

    /**
     * @return array
     */
    protected function _LoadLetters()
    {
        $this->Letters = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'T', 'U', 'V', 'W', 'X', 'Y', 'Z'];

        return $this->Letters;
    }

    protected function _GetHtmlLangCode()
    {
        return 'de';
    }
}
