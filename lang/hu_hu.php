<?php

require_once('en_us.php');

class hu_hu extends en_us
{
    /**
     * @return array
     */
    protected function _LoadDates()
    {
        $dates = parent::_LoadDates();

        $dates['general_date'] = 'Y. m. d.';
        $dates['general_datetime'] = 'Y. m. d. H:i:s';
        $dates['short_datetime'] = 'Y. m. d. H:i';
        $dates['schedule_daily'] = 'Y. m. d. (l)';
        $dates['reservation_email'] = 'Y. m. d. H:i (e)';
        $dates['res_popup'] = 'Y. m. d. H:i';
        $dates['res_popup_time'] = 'H:i';
        $dates['short_reservation_date'] = 'Y. m. d. H:i';
        $dates['dashboard'] = 'Y. m. d. H:i';
        $dates['period_time'] = 'H:i';
        $dates['calendar_time'] = 'H:mm';
        $dates['calendar_dates'] = 'm. d.';
        $dates['embedded_time'] = 'H:i';
        $dates['embedded_datetime'] = 'm. d. H:i';
        $dates['report_date'] = '%m.%d.';

        $this->Dates = $dates;

        return $this->Dates;
    }

    /**
     * @return array
     */
    protected function _LoadStrings()
    {
        $strings = parent::_LoadStrings();

        $strings['FirstName'] = 'Keresztnév';
        $strings['LastName'] = 'Vezetéknév';
        $strings['ScriptUrlNotConfigured'] = 'A LibreBooking beállításai hiányosak. A <code>script.url</code> értéke üres, ezért egyes funkciók nem működnek. Keresd a rendszergazdát.';
        $strings['ScriptUrlMissingWebSuffix'] = 'A LibreBooking beállításai hibásak. A <code>script.url</code> értékének <code>/Web</code> végződésűnek kell lennie, különben a navigáció és a belépési átirányítások nem működnek megfelelően. Keresd a rendszergazdát.';
        $strings['Timezone'] = 'Időzóna';
        $strings['Edit'] = 'Szerkesztés';
        $strings['Change'] = 'Módosítás';
        $strings['Rename'] = 'Átnevezés';
        $strings['Remove'] = 'Eltávolítás';
        $strings['Delete'] = 'Törlés';
        $strings['Update'] = 'Frissítés';
        $strings['Cancel'] = 'Mégse';
        $strings['Add'] = 'Hozzáadás';
        $strings['Name'] = 'Név';
        $strings['Yes'] = 'Igen';
        $strings['No'] = 'Nem';
        $strings['FirstNameRequired'] = 'Add meg a keresztnevedet.';
        $strings['LastNameRequired'] = 'Add meg a vezetéknevedet.';
        $strings['PwMustMatch'] = 'A jelszónak és a megerősítésének egyeznie kell.';
        $strings['ValidEmailRequired'] = 'Adj meg egy érvényes e-mail-címet.';
        $strings['UniqueEmailRequired'] = 'Ez az e-mail-cím már regisztrálva van.';
        $strings['UniqueUsernameRequired'] = 'Ez a felhasználónév már regisztrálva van.';
        $strings['UserNameRequired'] = 'Add meg a felhasználónevedet.';
        $strings['CaptchaMustMatch'] = 'Captcha szükséges.';
        $strings['Today'] = 'Ma';
        $strings['Week'] = 'Hét';
        $strings['Month'] = 'Hónap';
        $strings['BackToCalendar'] = 'Vissza a naptárhoz';
        $strings['BeginDate'] = 'Kezdés';
        $strings['EndDate'] = 'Befejezés';
        $strings['Username'] = 'Felhasználónév';
        $strings['Password'] = 'Jelszó';
        $strings['PasswordConfirmation'] = 'Jelszó megerősítése';
        $strings['DefaultPage'] = 'Kezdőoldal';
        $strings['MyCalendar'] = 'Saját naptár';
        $strings['ScheduleCalendar'] = 'Foglalási naptár';
        $strings['Registration'] = 'Regisztráció';
        $strings['NoAnnouncements'] = 'Jelenleg nincs közlemény.';
        $strings['Announcements'] = 'Közlemények';
        $strings['NoUpcomingReservations'] = 'Nincs közelgő foglalásod.';
        $strings['UpcomingReservations'] = 'Közelgő foglalások';
        $strings['AllNoUpcomingReservations'] = 'Nincs foglalás a következő %s napban';
        $strings['AllUpcomingReservations'] = 'Összes közelgő foglalás';
        $strings['ShowHide'] = 'Megjelenítés/elrejtés';
        $strings['Error'] = 'Hiba';
        $strings['ReturnToPreviousPage'] = 'Visszatérés az előző oldalra';
        $strings['UnknownError'] = 'Ismeretlen hiba';
        $strings['InsufficientPermissionsError'] = 'Nincs megfelelő jogosultsága az eszköz eléréséhez';
        $strings['MissingReservationResourceError'] = 'Válassz erőforrást a foglaláshoz.';
        $strings['MissingReservationScheduleError'] = 'Válassz naptárt a foglaláshoz.';
        $strings['DoesNotRepeat'] = 'Nem ismétlődik';
        $strings['Daily'] = 'Naponta';
        $strings['Weekly'] = 'Hetente';
        $strings['Monthly'] = 'Havonta';
        $strings['Yearly'] = 'Évente';
        $strings['RepeatPrompt'] = 'Ismétlés';
        $strings['weeks'] = 'hét';
        $strings['months'] = 'hónap';
        $strings['years'] = 'év';
        $strings['day'] = 'nap';
        $strings['week'] = 'hét';
        $strings['month'] = 'hónap';
        $strings['year'] = 'év';
        $strings['repeatDayOfMonth'] = 'a hó napja';
        $strings['repeatDayOfWeek'] = 'a hét napja';
        $strings['RepeatUntilPrompt'] = 'eddig';
        $strings['RepeatEveryPrompt'] = 'Minden';
        $strings['RepeatDaysPrompt'] = 'Napokon';
        $strings['CreateReservationHeading'] = 'Új foglalás';
        $strings['EditReservationHeading'] = 'Foglalás szerkesztése %s';
        $strings['ViewReservationHeading'] = 'Foglalás megtekintése %s';
        $strings['ReservationErrors'] = 'Vissza a foglaláshoz';
        $strings['Create'] = 'Létrehozás';
        $strings['ThisInstance'] = 'Csak ezt az alkalmat';
        $strings['AllInstances'] = 'Minden alkalmat';
        $strings['FutureInstances'] = 'Ezt és a későbbi alkalmakat';
        $strings['Print'] = 'Nyomtatás';
        $strings['ShowHideNavigation'] = 'Menü megjelenítése/elrejtése';
        $strings['ReferenceNumber'] = 'Referenciaszám';
        $strings['Tomorrow'] = 'Holnap';
        $strings['LaterThisWeek'] = 'Később ezen a héten';
        $strings['NextWeek'] = 'Következő hét';
        $strings['SignOut'] = 'Kijelentkezés';
        $strings['LayoutDescription'] = 'Kezdőnap: %s; egyszerre %s nap látható';
        $strings['AllResources'] = 'Minden erőforrás';
        $strings['TakeOffline'] = 'Elérhetetlenné tétel';
        $strings['BringOnline'] = 'Elérhetővé tétel';
        $strings['AddImage'] = 'Kép hozzáadása';
        $strings['NoImage'] = 'Nincs kiválasztott kép';
        $strings['Move'] = 'Áthelyezés';
        $strings['AppearsOn'] = 'Megjelenik %s';
        $strings['Location'] = 'Helyszín';
        $strings['NoLocationLabel'] = '(nincs helyszín bejelölve)';
        $strings['Contact'] = 'Kapcsolat';
        $strings['NoContactLabel'] = '(nincs kapcsolati információ)';
        $strings['Description'] = 'Leírás';
        $strings['NoDescriptionLabel'] = '(nincs leírás)';
        $strings['Notes'] = 'Jegyzetek';
        $strings['NoNotesLabel'] = '(nincsenek jegyzetek)';
        $strings['NoTitleLabel'] = '(nincs cím)';
        $strings['UsageConfiguration'] = 'Használati beállítások';
        $strings['ChangeConfiguration'] = 'Beállítások módosítása';
        $strings['ResourceMinLength'] = 'A foglalás minimális időtartama: %s';
        $strings['ResourceMinLengthNone'] = 'Nincs minimális foglalási időtartam';
        $strings['ResourceMaxLength'] = 'A foglalás nem tarthat tovább, mint %s';
        $strings['ResourceMaxLengthNone'] = 'Nincs maximális foglalási időtartam.';
        $strings['ResourceRequiresApproval'] = 'A foglalás jóváhagyást igényel';
        $strings['ResourceRequiresApprovalNone'] = 'A foglalásokhoz nem szükséges jóváhagyás.';
        $strings['ResourcePermissionAutoGranted'] = 'Automatikus hozzáférés';
        $strings['ResourcePermissionNotAutoGranted'] = 'Nincs automatikus hozzáférés';
        $strings['ResourceMinNotice'] = 'A foglalást legalább %s idővel a kezdés előtt kell leadni.';
        $strings['ResourceMinNoticeNone'] = 'A foglalásokat egészen az aktuális időpontig lehet végezni.';
        $strings['ResourceMinNoticeUpdate'] = 'A foglalást legalább %s idővel a kezdés előtt kell módosítani.';
        $strings['ResourceMinNoticeNoneUpdate'] = 'A foglalásokat legfeljebb az aktuális időpontig lehet frissíteni';
        $strings['ResourceMinNoticeDelete'] = 'A foglalást legalább %s idővel a kezdés előtt kell törölni.';
        $strings['ResourceMinNoticeNoneDelete'] = 'A foglalásokat az aktuális időpontig lehet törölni';
        $strings['ResourceMaxNotice'] = 'A foglalás legfeljebb %s idővel később érhet véget a jelenlegi időpontnál.';
        $strings['ResourceMaxNoticeNone'] = 'A foglalás befejezése bármilyen jövőbeli időpont lehet.';
        $strings['ResourceBufferTime'] = 'Két foglalás között legalább %s időt kell hagyni.';
        $strings['ResourceBufferTimeNone'] = 'Nincs kötelező szünet a foglalások között.';
        $strings['ResourceAllowMultiDay'] = 'A foglalás több napra is átnyúlhat.';
        $strings['ResourceNotAllowMultiDay'] = 'A foglalás nem nyúlhat át másik napra.';
        $strings['ResourceCapacity'] = 'Az erőforrás legfeljebb %s résztvevőt fogadhat.';
        $strings['ResourceCapacityNone'] = 'Az erőforrás kapacitása nincs korlátozva.';
        $strings['AddNewResource'] = 'Új erőforrás hozzáadása';
        $strings['AddNewUser'] = 'Új felhasználó hozzáadása';
        $strings['AddResource'] = 'Erőforrás hozzáadása';
        $strings['Capacity'] = 'Kapacitás';
        $strings['Access'] = 'Hozzáférés';
        $strings['Duration'] = 'Időtartam';
        $strings['Active'] = 'Aktív';
        $strings['Inactive'] = 'Inaktív';
        $strings['ResetPassword'] = 'Jelszó visszaállítása';
        $strings['LastLogin'] = 'Legutóbbi bejelentkezés';
        $strings['Search'] = 'Keresés';
        $strings['ResourcePermissions'] = 'Erőforrás-jogosultságok';
        $strings['Reservations'] = 'Foglalások';
        $strings['Groups'] = 'Csoportok';
        $strings['AllUsers'] = 'Minden felhasználó';
        $strings['AllGroups'] = 'Minden csoport';
        $strings['AllSchedules'] = 'Minden naptár';
        $strings['UsernameOrEmail'] = 'Felhasználónév vagy e-mail-cím';
        $strings['Members'] = 'Tagok';
        $strings['QuickSlotCreation'] = 'Idősávok létrehozása %s percenként, %s és %s között';
        $strings['ApplyUpdatesTo'] = 'A módosítások érvényesítése';
        $strings['CancelParticipation'] = 'Részvétel lemondása';
        $strings['Attending'] = 'Részt vesz';
        $strings['QuotaConfiguration'] = 'Naptár: %s; erőforrás: %s; csoport: %s; korlát: %s %s / %s';
        $strings['QuotaEnforcement'] = 'Kényszerítve %s %s';
        $strings['reservations'] = 'foglalások';
        $strings['reservation'] = 'foglalás';
        $strings['ChangeCalendar'] = 'Naptár váltása';
        $strings['AddQuota'] = 'Kvóta hozzáadása';
        $strings['FindUser'] = 'Felhasználó keresése';
        $strings['Created'] = 'Létrehozva';
        $strings['LastModified'] = 'Utoljára módosítva';
        $strings['GroupName'] = 'Csoport neve';
        $strings['GroupMembers'] = 'Csoport tagjai';
        $strings['GroupRoles'] = 'Csoport szerepkörei';
        $strings['GroupAdmin'] = 'Csoportadminisztrátor';
        $strings['Actions'] = 'Műveletek';
        $strings['CurrentPassword'] = 'Jelenlegi jelszó';
        $strings['NewPassword'] = 'Új jelszó';
        $strings['InvalidPassword'] = 'A jelenlegi jelszó helytelen';
        $strings['PasswordChangedSuccessfully'] = 'A jelszava sikeresen megváltozott';
        $strings['SignedInAs'] = 'Bejelentkezve mint';
        $strings['NotSignedIn'] = 'Nincs bejelentkezve';
        $strings['ReservationTitle'] = 'A foglalás elnevezése';
        $strings['ReservationDescription'] = 'A foglalás leírása';
        $strings['ResourceList'] = 'Erőforrások listája';
        $strings['Accessories'] = 'Kiegészítők';
        $strings['InvitationList'] = 'Meghívottak';
        $strings['AccessoryName'] = 'A kiegészítő neve';
        $strings['QuantityAvailable'] = 'Elérhető mennyiség';
        $strings['Resources'] = 'Erőforrások';
        $strings['Participants'] = 'Résztvevők';
        $strings['User'] = 'Felhasználó';
        $strings['Resource'] = 'Erőforrás';
        $strings['Status'] = 'Állapot';
        $strings['Approve'] = 'Jóváhagyás';
        $strings['Page'] = 'Oldal';
        $strings['Rows'] = 'Sorok';
        $strings['Unlimited'] = 'Korlátlan';
        $strings['Email'] = 'E-mail';
        $strings['EmailAddress'] = 'E-mail-cím';
        $strings['Phone'] = 'Telefon';
        $strings['Organization'] = 'Szervezet';
        $strings['Position'] = 'Munkakör';
        $strings['Language'] = 'Nyelv';
        $strings['Permissions'] = 'Jogosultságok';
        $strings['Reset'] = 'Visszaállítás';
        $strings['FindGroup'] = 'Csoport keresése';
        $strings['Manage'] = 'Kezelés';
        $strings['None'] = 'Nincs';
        $strings['AddToOutlook'] = 'Hozzáadás az Outlook-naptárhoz';
        $strings['Done'] = 'Kész';
        $strings['RememberMe'] = 'Emlékezzen rám';
        $strings['FirstTimeUser?'] = 'Először jársz itt?';
        $strings['CreateAnAccount'] = 'Fiók létrehozása';
        $strings['ViewSchedule'] = 'Naptár megtekintése';
        $strings['ForgotMyPassword'] = 'Elfelejtettem a jelszavam';
        $strings['YouWillBeEmailedANewPassword'] = 'E-mailben küldünk egy véletlen generált jelszót.';
        $strings['Close'] = 'Bezárás';
        $strings['ExportToCSV'] = 'Exportálás CSV formátumba';
        $strings['OK'] = 'Rendben';
        $strings['Working'] = 'Dolgozunk...';
        $strings['Login'] = 'Bejelentkezés';
        $strings['AdditionalInformation'] = 'További információ';
        $strings['AllFieldsAreRequired'] = 'Minden mező kötelező';
        $strings['Optional'] = 'Opcionális';
        $strings['YourProfileWasUpdated'] = 'A profilod frissült.';
        $strings['YourSettingsWereUpdated'] = 'A beállításaid frissültek.';
        $strings['Register'] = 'Regisztrálás';
        $strings['SecurityCode'] = 'Biztonsági kód';
        $strings['ReservationCreatedPreference'] = 'Ha foglalok, vagy egy foglalás történt a megbízásom alapján';
        $strings['ReservationUpdatedPreference'] = 'Ha frissítek egy foglalást, vagy módosítottak egy foglalást a megbízásom alapján.';
        $strings['ReservationDeletedPreference'] = 'Ha törlök vagy töröltek egy foglalást a megbízásom alapján';
        $strings['ReservationApprovalPreference'] = 'Amikor egy függőben lévő foglalásom engedélyezésre kerül';
        $strings['PreferenceSendEmail'] = 'Küldjön e-mailt a részemre';
        $strings['PreferenceNoEmail'] = 'Ne értesítsen';
        $strings['ReservationCreated'] = 'A foglalás sikeresen létrejött.';
        $strings['ReservationUpdated'] = 'A foglalás sikeresen frissült.';
        $strings['ReservationRemoved'] = 'A foglalás törölve.';
        $strings['ReservationRequiresApproval'] = 'Egy vagy több erőforrás használatához jóváhagyás szükséges. A foglalás addig jóváhagyásra vár.';
        $strings['YourReferenceNumber'] = 'Az Ön referencia száma %s';
        $strings['ChangeUser'] = 'Felhasználó váltása';
        $strings['MoreResources'] = 'További erőforrások';
        $strings['ReservationLength'] = 'A foglalás hossza';
        $strings['ParticipantList'] = 'Résztvevők';
        $strings['AddParticipants'] = 'Résztvevők hozzáadása';
        $strings['InviteOthers'] = 'Mások meghívása';
        $strings['AddResources'] = 'Erőforrások hozzáadása';
        $strings['AddAccessories'] = 'Kiegészítők hozzáadása';
        $strings['Accessory'] = 'Kiegészítő';
        $strings['QuantityRequested'] = 'Igényelt mennyiség';
        $strings['CreatingReservation'] = 'Foglalás létrehozása';
        $strings['UpdatingReservation'] = 'Foglalás frissítése';
        $strings['DeleteWarning'] = 'Ez a művelet végleges és nincs mód a visszavonásra!';
        $strings['DeleteAccessoryWarning'] = 'Ezen kiegészítő törlése esetén törlődik minden foglalásból.';
        $strings['AddAccessory'] = 'Kiegészítő hozzáadása';
        $strings['AddBlackout'] = 'Üzemszünet hozzáadása';
        $strings['AllResourcesOn'] = 'A naptár összes erőforrása:';
        $strings['Reason'] = 'Indok';
        $strings['BlackoutShowMe'] = 'Mutassa meg az ütköző foglalásokat';
        $strings['BlackoutDeleteConflicts'] = 'Törölje az ütköző foglalásokat';
        $strings['Filter'] = 'Szűrő';
        $strings['Between'] = 'alábbiak között';
        $strings['CreatedBy'] = 'Létrehozta';
        $strings['BlackoutCreated'] = 'Üzemszünet hozzáadva';
        $strings['BlackoutNotCreated'] = 'Az üzemszünetet nem lehet létrehozni';
        $strings['BlackoutUpdated'] = 'Üzemszünet frissítve';
        $strings['BlackoutNotUpdated'] = 'Üzemszünet nem frissíthető';
        $strings['BlackoutConflicts'] = 'Ütközés van az üzemszünetek között';
        $strings['ReservationConflicts'] = 'Ütköző foglalások';
        $strings['UsersInGroup'] = 'Felhasználók ebben a csoportban';
        $strings['Browse'] = 'Tallózás';
        $strings['DeleteGroupWarning'] = 'A csoport eltávolításával törlődnek a hozzá tartozó engedélyek.  A csoport felhasználói elveszthetik a foglalásaik hozzáférését.';
        $strings['WhatRolesApplyToThisGroup'] = 'Mely szerepkörök tartoznak ehhez a csoporthoz?';
        $strings['WhoCanManageThisGroup'] = 'Ki kezelheti a csoportot?';
        $strings['WhoCanManageThisSchedule'] = 'Ki kezelheti ezt a naptárt?';
        $strings['AllQuotas'] = 'Minden kvóta';
        $strings['QuotaReminder'] = 'A kvóták a naptár időzónájához igazodnak.';
        $strings['AllReservations'] = 'Minden foglalás';
        $strings['PendingReservations'] = 'Jóváhagyásra váró foglalások';
        $strings['Approving'] = 'Jóváhagyás';
        $strings['MoveToSchedule'] = 'Áthelyezés másik naptárba';
        $strings['DeleteResourceWarning'] = 'Az erőforrás törlésével minden hozzá tartozó adat törlődik, köztük:';
        $strings['DeleteResourceWarningReservations'] = 'minden hozzá tartozó múltbéli, jelenlegi és jövőbeli foglalás';
        $strings['DeleteResourceWarningPermissions'] = 'minden kiosztott jogosultság';
        $strings['DeleteResourceWarningReassign'] = 'A megtartandó adatokat a folytatás előtt rendeld másik erőforráshoz.';
        $strings['ScheduleLayout'] = 'Elrendezés (%s)';
        $strings['ReservableTimeSlots'] = 'Foglalható idősávok';
        $strings['BlockedTimeSlots'] = 'Nem foglalható idősávok';
        $strings['ThisIsTheDefaultSchedule'] = 'Ez az alapértelmezett naptár.';
        $strings['DefaultScheduleCannotBeDeleted'] = 'Az alapértelmezett naptár nem törölhető.';
        $strings['MakeDefault'] = 'Beállítás alapértelmezettként';
        $strings['BringDown'] = 'Mozgatás lejjebb';
        $strings['ChangeLayout'] = 'Elrendezés változtatása';
        $strings['AddSchedule'] = 'Naptár hozzáadása';
        $strings['StartsOn'] = 'Kezdő időpont';
        $strings['NumberOfDaysVisible'] = 'Látható napok száma';
        $strings['UseSameLayoutAs'] = 'Másik naptár elrendezésének használata';
        $strings['Format'] = 'Formátum';
        $strings['OptionalLabel'] = 'Opcionális címke';
        $strings['LayoutInstructions'] = 'Soronként egy idősávot adj meg. Az idősávoknak a teljes napot le kell fedniük 00:00-tól a következő nap 00:00 órájáig.';
        $strings['AddUser'] = 'Felhasználó hozzáadása';
        $strings['UserPermissionInfo'] = 'Az erőforrás elérhetőségét a felhasználói és csoportjogosultságok, valamint a külső hozzáférési beállítások határozzák meg.';
        $strings['DeleteUserWarning'] = 'A felhasználó törlésével minden múltbeli, jelenlegi és jövőbeli foglalása is törlődik.';
        $strings['AddAnnouncement'] = 'Közlemény hozzáadása';
        $strings['Announcement'] = 'Közlemény';
        $strings['Priority'] = 'Prioritás';
        $strings['Reservable'] = 'Foglalható';
        $strings['Unreservable'] = 'Nem foglalható';
        $strings['Reserved'] = 'Foglalt';
        $strings['MyReservation'] = 'Foglalásom';
        $strings['Pending'] = 'Jóváhagyásra vár';
        $strings['Past'] = 'Múlt';
        $strings['Restricted'] = 'Korlátozott';
        $strings['ViewAll'] = 'Mind megtekintése';
        $strings['MoveResourcesAndReservations'] = 'Erőforrások és foglalások áthelyezése';
        $strings['TurnOffSubscription'] = 'Elrejtés';
        $strings['TurnOnSubscription'] = 'Nyilvánossá tesz (RSS, iCalendar)';
        $strings['SubscribeToCalendar'] = 'Feliratkozás erre a naptárra';
        $strings['SubscriptionsAreDisabled'] = 'Az adminisztrátor letiltotta a naptárra való feliratkozást';
        $strings['NoResourceAdministratorLabel'] = '(nincs erőforrás-adminisztrátor)';
        $strings['WhoCanManageThisResource'] = 'Ki kezelheti ezt az erőforrást?';
        $strings['ResourceAdministrator'] = 'Erőforrás-adminisztrátor';
        $strings['Private'] = 'Privát';
        $strings['Accept'] = 'Elfogadás';
        $strings['Decline'] = 'Elutasítás';
        $strings['ShowFullWeek'] = 'Teljes hét mutatása';
        $strings['CustomAttributes'] = 'Egyedi attribútumok';
        $strings['AddAttribute'] = 'Attribútum hozzáadása';
        $strings['EditAttribute'] = 'Attribútum frissítése';
        $strings['DisplayLabel'] = 'Megjelenő címke';
        $strings['Type'] = 'Típus';
        $strings['Required'] = 'Kötelező';
        $strings['ValidationExpression'] = 'Érvényesítési kifejezés';
        $strings['PossibleValues'] = 'Lehetséges értékek';
        $strings['SingleLineTextbox'] = 'Egy sorból álló szövegdoboz';
        $strings['MultiLineTextbox'] = 'Több sorból álló szövegdoboz';
        $strings['Checkbox'] = 'Jelölőnégyzet';
        $strings['SelectList'] = 'Legördülő lista';
        $strings['CommaSeparated'] = 'vesszővel elválasztott';
        $strings['Category'] = 'Kategória';
        $strings['CategoryReservation'] = 'Foglalás';
        $strings['CategoryGroup'] = 'Csoport';
        $strings['SortOrder'] = 'Rendezési sorrend';
        $strings['Title'] = 'Megnevezés';
        $strings['AdditionalAttributes'] = 'További attribútumok';
        $strings['True'] = 'Igaz';
        $strings['False'] = 'Hamis';
        $strings['ForgotPasswordEmailSent'] = 'Egy e-mail kiküldésre került a jelszó visszaállításához szükséges utasításokkal';
        $strings['ActivationEmailSent'] = 'Hamarosan e-mailt fog kapni.';
        $strings['AccountActivationError'] = 'Sajnáljuk, nem tudjuk aktiválni a fiókját.';
        $strings['Attachments'] = 'Csatolmányok';
        $strings['AttachFile'] = 'Fájl csatolása';
        $strings['Maximum'] = 'maximum';
        $strings['NoScheduleAdministratorLabel'] = 'Nincs naptáradminisztrátor';
        $strings['ScheduleAdministrator'] = 'Naptáradminisztrátor';
        $strings['Total'] = 'Összesen';
        $strings['QuantityReserved'] = 'Mennyiség foglalva';
        $strings['AllAccessories'] = 'Minden kiegészítő';
        $strings['GetReport'] = 'Kimutatás lehívása';
        $strings['NoResultsFound'] = 'Nem található megfelelő eredmény';
        $strings['SaveThisReport'] = 'Kimutatás mentése';
        $strings['ReportSaved'] = 'Kimutatás elmentve!';
        $strings['EmailReport'] = 'Kimutatás küldése e-mailben';
        $strings['ReportSent'] = 'Kimutatás elküldve!';
        $strings['RunReport'] = 'Kimutatás futtatása';
        $strings['NoSavedReports'] = 'Nincs mentett kimutatása.';
        $strings['CurrentWeek'] = 'Aktuális hét';
        $strings['CurrentMonth'] = 'Aktuális hónap';
        $strings['AllTime'] = 'Teljes időszak';
        $strings['FilterBy'] = 'Szűrés alapja';
        $strings['Select'] = 'Kiválasztás';
        $strings['TotalTime'] = 'Idő';
        $strings['Count'] = 'Mennyiség';
        $strings['Usage'] = 'Használat';
        $strings['AggregateBy'] = 'Összesítés alapja';
        $strings['Range'] = 'Időszak';
        $strings['Choose'] = 'Kiválasztás';
        $strings['All'] = 'Mind';
        $strings['ViewAsChart'] = 'Megtekintés diagramként';
        $strings['ReservedResources'] = 'Lefoglalt erőforrások';
        $strings['ReservedAccessories'] = 'Foglalt kiegészítők';
        $strings['ResourceUsageTimeBooked'] = 'Erőforrás-kihasználtság a foglalási idő alapján';
        $strings['ResourceUsageReservationCount'] = 'Erőforrás-kihasználtság a foglalások száma alapján';
        $strings['Top20UsersTimeBooked'] = 'A 20 legtöbbet foglaló felhasználó a foglalási idő alapján';
        $strings['Top20UsersReservationCount'] = 'A 20 legtöbbet foglaló felhasználó a foglalások száma alapján';
        $strings['ConfigurationUpdated'] = 'A konfigurációs fájl mentve';
        $strings['ConfigurationUiNotEnabled'] = 'A beállítások webes szerkesztését a rendszergazda letiltotta.';
        $strings['ConfigurationFileNotWritable'] = 'A konfigurációs fájl nem írható. Ellenőrizd a jogosultságait, majd próbáld újra.';
        $strings['ConfigurationUpdateHelp'] = 'A beállítások leírását a <a target="_blank" rel="noopener noreferrer" href="%s" class="link-primary">súgóban</a> találod.';
        $strings['GeneralConfigSettings'] = 'Általános beállítások';
        $strings['UseSameLayoutForAllDays'] = 'Azonos elrendezés minden napra';
        $strings['LayoutVariesByDay'] = 'Naponként eltérő elrendezés';
        $strings['ManageReminders'] = 'Emlékeztetők';
        $strings['ReminderUser'] = 'Felhasználói azonosító';
        $strings['ReminderMessage'] = 'Üzenet';
        $strings['ReminderAddress'] = 'Címek';
        $strings['ReminderSendtime'] = 'Küldés időpontja';
        $strings['ReminderRefNumber'] = 'Foglalás referenciaszáma';
        $strings['ReminderSendtimeDate'] = 'Emlékeztető dátuma';
        $strings['ReminderSendtimeTime'] = 'Emlékeztető időpontja (óra:perc)';
        $strings['ReminderSendtimeAMPM'] = 'DE / DU';
        $strings['AddReminder'] = 'Emlékeztető hozzáadása';
        $strings['DeleteReminderWarning'] = 'Valóban törli?';
        $strings['NoReminders'] = 'Nincs közelgő emlékeztetője.';
        $strings['Reminders'] = 'Emlékeztetők';
        $strings['SendReminder'] = 'Emlékeztető küldése';
        $strings['minutes'] = 'perc';
        $strings['hours'] = 'óra';
        $strings['days'] = 'nap';
        $strings['ReminderBeforeStart'] = 'kezdeti időpont előtt';
        $strings['ReminderBeforeEnd'] = 'befejezés időpontja előtt';
        $strings['Logo'] = 'Logó';
        $strings['CssFile'] = 'CSS-fájl';
        $strings['ThemeUploadSuccess'] = 'A megjelenés beállításai elmentve. A változásokhoz frissítsd az oldalt.';
        $strings['MakeDefaultSchedule'] = 'Beállítás saját alapértelmezett naptárként';
        $strings['DefaultScheduleSet'] = 'Ez lett a saját alapértelmezett naptárad.';
        $strings['FlipSchedule'] = 'Naptárnézet elforgatása';
        $strings['Next'] = 'Következő';
        $strings['Success'] = 'Sikeres';
        $strings['Participant'] = 'Résztvevő';
        $strings['ResourceFilter'] = 'Erőforrásszűrő';
        $strings['ResourceGroups'] = 'Erőforráscsoportok';
        $strings['AddNewGroup'] = 'Új csoport hozzáadása';
        $strings['Quit'] = 'Kilépés';
        $strings['AddGroup'] = 'Csoport hozzáadása';
        $strings['StandardScheduleDisplay'] = 'Alapértelmezett naptárnézet';
        $strings['TallScheduleDisplay'] = 'Függőleges naptárnézet';
        $strings['WideScheduleDisplay'] = 'Vízszintes naptárnézet';
        $strings['CondensedWeekScheduleDisplay'] = 'Tömör heti naptárnézet';
        $strings['ResourceGroupHelp1'] = 'Húzással rendezheted át az erőforráscsoportokat.';
        $strings['ResourceGroupHelp2'] = 'További műveletekhez kattints jobb gombbal egy erőforráscsoportra.';
        $strings['ResourceGroupHelp3'] = 'Az erőforrásokat húzással adhatod a csoportokhoz.';
        $strings['ResourceGroupWarning'] = 'Erőforráscsoportok használatakor minden erőforrást legalább egy csoportba be kell sorolni. A csoport nélküli erőforrások nem lesznek foglalhatók.';
        $strings['ResourceType'] = 'Erőforrástípus';
        $strings['AppliesTo'] = 'Alkalmazható a következőre';
        $strings['UniquePerInstance'] = 'Alkalmanként egyedi érték';
        $strings['AddResourceType'] = 'Erőforrástípus hozzáadása';
        $strings['NoResourceTypeLabel'] = '(nincs erőforrástípus)';
        $strings['ClearFilter'] = 'Szűrő törlése';
        $strings['MinimumCapacity'] = 'Minimum kapacitás';
        $strings['Color'] = 'Szín';
        $strings['Available'] = 'Elérhető';
        $strings['Unavailable'] = 'Nem elérhető';
        $strings['Hidden'] = 'Rejtett';
        $strings['ResourceStatus'] = 'Erőforrás állapota';
        $strings['CurrentStatus'] = 'Jelenlegi állapot';
        $strings['AllReservationResources'] = 'A foglalás összes erőforrása';
        $strings['File'] = 'Fájl';
        $strings['BulkResourceUpdate'] = 'Erőforrások tömeges frissítése';
        $strings['Unchanged'] = 'Változatlan';
        $strings['Common'] = 'Közös';
        $strings['AdminOnly'] = 'Csak adminisztrátoroknak';
        $strings['AdvancedFilter'] = 'Bővített szűrő';
        $strings['MinimumQuantity'] = 'Minimum mennyiség';
        $strings['MaximumQuantity'] = 'Max mennyiség';
        $strings['ChangeLanguage'] = 'Nyelvválasztás';
        $strings['AddRule'] = 'Szabály hozzáadása';
        $strings['Attribute'] = 'Attribútum';
        $strings['RequiredValue'] = 'Elvárt érték';
        $strings['ReservationCustomRuleAdd'] = 'Az alábbi szín használata, ha a foglalási mező értéke:';
        $strings['AddReservationColorRule'] = 'Foglalási színszabály hozzáadása';
        $strings['LimitAttributeScope'] = 'Adatbekérés csak meghatározott esetekben';
        $strings['CollectFor'] = 'Adatbekérés ehhez:';
        $strings['SignIn'] = 'Bejelentkezés';
        $strings['AllParticipants'] = 'Minden résztvevő';
        $strings['RegisterANewAccount'] = 'Egy új fiók regisztrálása';
        $strings['Dates'] = 'Dátumok';
        $strings['More'] = 'Több';
        $strings['ResourceAvailability'] = 'Erőforrások elérhetősége';
        $strings['UnavailableAllDay'] = 'Egész nap nem elérhető';
        $strings['AvailableUntil'] = 'Elérhető eddig:';
        $strings['AvailableBeginningAt'] = 'Elérhető ettől:';
        $strings['AvailableAt'] = 'Elérhető ekkor:';
        $strings['AllResourceTypes'] = 'Minden erőforrástípus';
        $strings['AllResourceStatuses'] = 'Minden erőforrásállapot';
        $strings['AllowParticipantsToJoin'] = 'Mások is csatlakozhatnak résztvevőként';
        $strings['Join'] = 'Csatlakozom';
        $strings['YouAreAParticipant'] = 'Résztvevője vagy ennek a foglalásnak.';
        $strings['YouAreInvited'] = 'Meghívtak erre a foglalásra.';
        $strings['YouCanJoinThisReservation'] = 'Csatlakozhatsz ehhez a foglaláshoz.';
        $strings['Import'] = 'Importálás';
        $strings['GetTemplate'] = 'Sablon letöltése';
        $strings['UserImportInstructions'] = '<ul><li>A fájl legyen CSV formátumú.</li><li>A felhasználónév és az e-mail-cím kötelező.</li><li>Az egyedi mezők érvényességét az importálás nem ellenőrzi.</li><li>A többi mező üresen hagyásakor az alapértékek érvényesülnek, a jelszó pedig <code>password</code> lesz.</li><li>Mintának használd a mellékelt sablont.</li></ul>';
        $strings['RowsImported'] = 'Sor importálva';
        $strings['RowsSkipped'] = 'Sor átugorva';
        $strings['Columns'] = 'Oszlop';
        $strings['Reserve'] = 'Foglalás';
        $strings['AllDay'] = 'Egész nap';
        $strings['Everyday'] = 'Minden nap';
        $strings['IncludingCompletedReservations'] = 'beleértve teljesített foglalást';
        $strings['NotCountingCompletedReservations'] = 'kivéve teljesített foglalások';
        $strings['RetrySkipConflicts'] = 'ütköző foglalások átugrása';
        $strings['Retry'] = 'Újrapróbálás';
        $strings['RemoveExistingPermissions'] = 'Létező engedélyek eltávolítása?';
        $strings['Continue'] = 'Folytatás';
        $strings['WeNeedYourEmailAddress'] = 'Szükségünk van az e-mail címére a foglaláshoz';
        $strings['ResourceColor'] = 'Erőforrás színe';
        $strings['DateTime'] = 'Dátum és idő';
        $strings['AutoReleaseNotification'] = 'A foglalás automatikusan felszabadul, ha %s percen belül nem rögzíted az érkezést.';
        $strings['RequiresCheckInNotification'] = 'Érkezés és távozás rögzítése szükséges';
        $strings['NoCheckInRequiredNotification'] = 'Érkezés és távozás rögzítése nem szükséges';
        $strings['RequiresApproval'] = 'Jóváhagyás szükséges';
        $strings['CheckingIn'] = 'Érkezés rögzítése';
        $strings['CheckingOut'] = 'Távozás rögzítése';
        $strings['CheckIn'] = 'Érkezés rögzítése';
        $strings['CheckOut'] = 'Távozás rögzítése';
        $strings['ReleasedIn'] = 'Felszabadítva';
        $strings['CheckedInSuccess'] = 'Az érkezés rögzítve.';
        $strings['CheckedOutSuccess'] = 'A távozás rögzítve.';
        $strings['CheckInFailed'] = 'Az érkezés rögzítése nem sikerült.';
        $strings['CheckOutFailed'] = 'A távozás rögzítése nem sikerült.';
        $strings['CheckInTime'] = 'Érkezés időpontja';
        $strings['CheckOutTime'] = 'Távozás időpontja';
        $strings['OriginalEndDate'] = 'Eredeti befejezés';
        $strings['SpecificDates'] = 'Mutassa a megadott dátumokat';
        $strings['Users'] = 'Felhasználók';
        $strings['Guest'] = 'Vendég';
        $strings['ResourceDisplayPrompt'] = 'Erőforrás megjelenítése';
        $strings['Credits'] = 'Egység';
        $strings['AvailableCredits'] = 'Elérhető egységek';
        $strings['CreditUsagePerSlot'] = 'Szükséges %s egység rekeszenként (csúcsidőn kívül)';
        $strings['PeakCreditUsagePerSlot'] = 'Szükséges %s egység rekeszenként (csúcsidőben)';
        $strings['CreditsRule'] = 'Nincs rendelkezésre álló egység. Szükséges: %s. Egység a fiókjában: %s';
        $strings['PeakTimes'] = 'Csúcsidő';
        $strings['AllYear'] = 'Egész évben';
        $strings['MoreOptions'] = 'További opciók';
        $strings['SendAsEmail'] = 'Küldés e-mailként';
        $strings['UsersInGroups'] = 'Felhasználók a csoportokban';
        $strings['UsersWithAccessToResources'] = 'Az erőforrásokhoz hozzáférő felhasználók';
        $strings['AnnouncementSubject'] = 'Új közleményt tett közzé: %s';
        $strings['AnnouncementEmailNotice'] = 'A közleményt a felhasználók e-mailben kapják meg.';
        $strings['Day'] = 'Nap';
        $strings['NotifyWhenAvailable'] = 'Értesítsen ha elérhető';
        $strings['AddingToWaitlist'] = 'Hozzáadva a várólistához';
        $strings['WaitlistRequestAdded'] = 'Értesítve lesz, ha ez az időpont elérhető lesz.';
        $strings['PrintQRCode'] = 'QR kód nyomtatása';
        $strings['FindATime'] = 'Időpont keresése';
        $strings['AnyResource'] = 'Bármely erőforrás';
        $strings['ThisWeek'] = 'Ezen a héten';
        $strings['Hours'] = 'Óra';
        $strings['Minutes'] = 'Perc';
        $strings['ImportICS'] = 'Importálás ICS-ből';
        $strings['ImportQuartzy'] = 'Importálás Quartzy-ból';
        $strings['OnlyIcs'] = 'Csak *.ics fájlok feltölthetőek.';
        $strings['IcsLocationsAsResources'] = 'A helyszínek erőforrásként lesznek importálva.';
        $strings['IcsMissingOrganizer'] = 'A szervező nélküli események foglalója az aktuális felhasználó lesz.';
        $strings['IcsWarning'] = 'A foglalási szabályok nem lesznek kényszerítve - ütközések, duplikációk előfordulhatnak.';
        $strings['BlackoutAroundConflicts'] = 'Üzemszünet az ütköző foglalások környékén';
        $strings['DuplicateReservation'] = 'Foglalás másolása';
        $strings['UnavailableNow'] = 'Jelenleg nem elérhető';
        $strings['ReserveLater'] = 'Foglalás későbbre';
        $strings['CollectedFor'] = 'Adatbekérés ehhez:';
        $strings['IncludeDeleted'] = 'A törölt foglalásokat is beleértve';
        $strings['Deleted'] = 'Törölve';
        $strings['Back'] = 'Vissza';
        $strings['Forward'] = 'Előre';
        $strings['DateRange'] = 'Dátumtartomány';
        $strings['Copy'] = 'Másolás';
        $strings['Detect'] = 'Felismerés';
        $strings['Autofill'] = 'Kitöltés automatikusan';
        $strings['NameOrEmail'] = 'név vagy e-mail';
        $strings['ImportResources'] = 'Erőforrások importálása';
        $strings['ExportResources'] = 'Erőforrások exportálása';
        $strings['ResourceImportInstructions'] = '<ul><li>A fájl legyen UTF-8 kódolású CSV.</li><li>A név kötelező; az üres mezők az alapértékeket kapják.</li><li>Állapotértékek: <code>Available</code>, <code>Unavailable</code>, <code>Hidden</code>.</li><li>A színt hexadecimálisan add meg, például: <code>#ffffff</code>.</li><li>Az automatikus hozzáférés és a jóváhagyás értéke <code>true</code> vagy <code>false</code> lehet.</li><li>Az egyedi mezők érvényességét az importálás nem ellenőrzi.</li><li>Az erőforráscsoportokat vesszővel válaszd el.</li><li>Időtartamként <code>#d#h#m</code> vagy <code>HH:mm</code> formátum használható, például <code>1d3h30m</code> vagy <code>27:30</code>.</li><li>Mintának használd a mellékelt sablont.</li></ul>';
        $strings['ReservationImportInstructions'] = '<ul><li>A fájl legyen UTF-8 kódolású CSV.</li><li>Az e-mail-cím, az erőforrásnevek, a kezdés és a befejezés kötelező.</li><li>A kezdés és befejezés teljes dátumot és időpontot igényel. Ajánlott formátum: <code>YYYY-mm-dd HH:mm</code>, például <code>2026-10-18 20:30</code>.</li><li>A foglalási szabályokat, ütközéseket és foglalható idősávokat az importálás nem ellenőrzi.</li><li>Értesítéseket nem küld.</li><li>Az egyedi mezők érvényességét nem ellenőrzi.</li><li>Az erőforrásneveket vesszővel válaszd el.</li><li>Mintának használd a mellékelt sablont.</li></ul>';
        $strings['AutoReleaseMinutes'] = 'Automatikus felszabadítás ennyi perc után';
        $strings['CreditsPeak'] = 'Egység (csúcsidőben)';
        $strings['CreditsOffPeak'] = 'Egység (csúcsidőn kívül)';
        $strings['ResourceMinLengthCsv'] = 'Foglalás minimális hossza';
        $strings['ResourceMaxLengthCsv'] = 'Foglalás maximális hossza';
        $strings['ResourceBufferTimeCsv'] = 'Foglalások közötti szünet';
        $strings['ResourceMinNoticeAddCsv'] = 'Foglalás leadásának minimális előideje';
        $strings['ResourceMinNoticeUpdateCsv'] = 'Foglalás módosításának minimális előideje';
        $strings['ResourceMinNoticeDeleteCsv'] = 'Foglalás törlésének minimális előideje';
        $strings['ResourceMaxNoticeCsv'] = 'A foglalás maximális befejezése';
        $strings['Export'] = 'Exportálás';
        $strings['DeleteMultipleUserWarning'] = 'A felhasználók törlésével eltávolításra kerül minden múltbéli, jelenlegi és jövőbeli foglalás. E-mail nem kerül kiküldésre.';
        $strings['DeleteMultipleReservationsWarning'] = 'E-mail nem kerül kiküldésre.';
        $strings['ErrorMovingReservation'] = 'Hiba: Foglalások mozgatása';
        $strings['SelectUser'] = 'Felhasználó kijelölése';
        $strings['InviteUsers'] = 'Felhasználók meghívása';
        $strings['InviteUsersLabel'] = 'Adja meg a meghívandó emberek e-mail címét';
        $strings['ApplyToCurrentUsers'] = 'Alkalmazás a meglévő felhasználókra is';
        $strings['ReasonText'] = 'Indoklás szövege';
        $strings['NoAvailableMatchingTimes'] = 'A keresés alapján nincs elérhető időpont';
        $strings['Schedules'] = 'Naptárak';
        $strings['NotifyUser'] = 'Felhasználó értesítése';
        $strings['UpdateUsersOnImport'] = 'Létező felhasználó frissítése, ha az e-mail cím már létezik';
        $strings['UpdateResourcesOnImport'] = 'Meglévő erőforrások frissítése névegyezés esetén';
        $strings['Reject'] = 'Elutasítás';
        $strings['CheckingAvailability'] = 'Szabad időpontok keresése';
        $strings['CreditPurchaseNotEnabled'] = 'Az egységek vásárlása nincs engedélyezve.';
        $strings['CreditsCost'] = 'Egységek darabára';
        $strings['Currency'] = 'Pénznem';
        $strings['PayPalClientId'] = 'Ügyfél azonosítója';
        $strings['PayPalSecret'] = 'Titkos';
        $strings['PayPalEnvironment'] = 'Környezet';
        $strings['Sandbox'] = 'Homokozó';
        $strings['Live'] = 'Élő';
        $strings['StripePublishableKey'] = 'Nyilvános kulcs';
        $strings['StripeSecretKey'] = 'Titkos kulcs';
        $strings['CreditsUpdated'] = 'Az egységek darabára frissült.';
        $strings['GatewaysUpdated'] = 'A fizetési szolgáltatók beállításai frissültek.';
        $strings['PurchaseSummary'] = 'Vásárlások összesítése';
        $strings['EachCreditCosts'] = 'Az egységek darabára';
        $strings['Checkout'] = 'Fizetés';
        $strings['Quantity'] = 'Mennyiség';
        $strings['CreditPurchase'] = 'Egységvásárlás';
        $strings['EmptyCart'] = 'A kosár üres.';
        $strings['BuyCredits'] = 'Egység vásárlása';
        $strings['CreditsPurchased'] = 'egység megvásárolva.';
        $strings['ViewYourCredits'] = 'Egységek megtekintése';
        $strings['TryAgain'] = 'Újrapróbálás';
        $strings['PurchaseFailed'] = 'Probléma a fizetés közben.';
        $strings['NoteCreditsPurchased'] = 'Egység megvásárolva';
        $strings['CreditsUpdatedLog'] = 'Egység frissítve %s által';
        $strings['ReservationCreatedLog'] = 'Foglalás létrehozva. Referenciaszám %s';
        $strings['ReservationUpdatedLog'] = 'Foglalás frissítve. Referenciaszám %s';
        $strings['ReservationDeletedLog'] = 'Foglalás törölve. Referenciaszám %s';
        $strings['BuyMoreCredits'] = 'További egység vásárlása';
        $strings['Transactions'] = 'Tranzakciók';
        $strings['Cost'] = 'Költség';
        $strings['PaymentGateways'] = 'Fizetési szolgáltatók';
        $strings['CreditHistory'] = 'Egységtörténet';
        $strings['TransactionHistory'] = 'Tranzakciós előzmények';
        $strings['Date'] = 'Dátum';
        $strings['Note'] = 'Megjegyzés';
        $strings['CreditsBefore'] = 'Egységek megelőzően';
        $strings['CreditsAfter'] = 'Egységek utána';
        $strings['TransactionFee'] = 'Tranzakciós díj';
        $strings['InvoiceNumber'] = 'Számla sorszáma';
        $strings['TransactionId'] = 'Tranzakció azonosítója';
        $strings['Gateway'] = 'Átjáró';
        $strings['GatewayTransactionDate'] = 'Átjáró tranzakciós dátuma';
        $strings['Refund'] = 'Visszatérítés';
        $strings['IssueRefund'] = 'Jóváírás indítása';
        $strings['RefundIssued'] = 'Jóváírás sikeresen kiutalva';
        $strings['RefundAmount'] = 'Jóváírás összege';
        $strings['AmountRefunded'] = 'Jóváírva';
        $strings['FullyRefunded'] = 'Teljesen jóváírva';
        $strings['YourCredits'] = 'A rendelkezésedre álló egységek';
        $strings['PayWithCard'] = 'Fizetés kártyával';
        $strings['or'] = 'vagy';
        $strings['CreditsRequired'] = 'Egység szükséges';
        $strings['AddToGoogleCalendar'] = 'Hozzáadás a Google Naptárhoz';
        $strings['Image'] = 'Kép';
        $strings['ChooseOrDropFile'] = 'Válasszon egy fájlt, vagy húzza ide';
        $strings['SlackBookResource'] = 'A(z) %s foglalása most';
        $strings['SlackBookNow'] = 'Foglalás most';
        $strings['SlackNotFound'] = 'Nem található erőforrás ezzel a névvel. A Foglalás most gombbal új foglalást indíthatsz.';
        $strings['AutomaticallyAddToGroup'] = 'Automatikusan adja hozzá az új felhasználókat ehhez a csoporthoz';
        $strings['GroupAutomaticallyAdd'] = 'Automatikus hozzáadás';
        $strings['TermsOfService'] = 'Felhasználási feltételek';
        $strings['EnterTermsManually'] = 'Feltételek manuális hozzáadása';
        $strings['LinkToTerms'] = 'Link a feltételekhez';
        $strings['UploadTerms'] = 'Feltételek feltöltése';
        $strings['RequireTermsOfServiceAcknowledgement'] = 'Tegye kötelezővé a felhasználási feltételek elfogadását';
        $strings['UponReservation'] = 'Foglaláskor';
        $strings['UponRegistration'] = 'Regisztráláskor';
        $strings['ViewTerms'] = 'Felhasználási feltételek megtekintése';
        $strings['IAccept'] = 'Elfogadom';
        $strings['TheTermsOfService'] = 'a felhasználási feltételeket';
        $strings['DisplayPage'] = 'Oldal megtekintése';
        $strings['AvailableAllYear'] = 'Egész évben';
        $strings['Availability'] = 'Elérhetőség';
        $strings['AvailableBetween'] = 'Elérhető az alábbi időpontok között';
        $strings['ConcurrentYes'] = 'Az erőforrásra egyszerre több foglalás is leadható.';
        $strings['ConcurrentNo'] = 'Az erőforrásra egyszerre csak egy foglalás adható le.';
        $strings['ScheduleAvailabilityEarly'] = 'Ez a naptár még nem érhető el. Elérhetőség:';
        $strings['ScheduleAvailabilityLate'] = 'Ez a naptár már nem érhető el. Korábbi elérhetőség:';
        $strings['ResourceImages'] = 'Az erőforrás képei';
        $strings['FullAccess'] = 'Teljes hozzáférés';
        $strings['ViewOnly'] = 'Csak megtekintés';
        $strings['Purge'] = 'Végleges törlés';
        $strings['UsersWillBeDeleted'] = 'felhasználók törlésre kerülnek';
        $strings['BlackoutsWillBeDeleted'] = 'üzemszünet időpontjai törölve lesznek';
        $strings['ReservationsWillBePurged'] = 'foglalások törlésre kerülnek';
        $strings['ReservationsWillBeDeleted'] = 'foglalások törlésre kerülnek';
        $strings['PermanentlyDeleteUsers'] = 'Véglegesen törölje a felhasználókat akik nem jelentkeztek be az alábbi ideje';
        $strings['DeleteBlackoutsBefore'] = 'Üzemszünetek törlése mielőtt';
        $strings['DeletedReservations'] = 'Törölt foglalások';
        $strings['DeleteReservationsBefore'] = 'Foglalások törlése mielőtt';
        $strings['SwitchToACustomLayout'] = 'Váltás egyedi elrendezésre';
        $strings['SwitchToAStandardLayout'] = 'Váltás alapértelmezett elrendezésre';
        $strings['ThisScheduleUsesACustomLayout'] = 'Ez a naptár egyedi elrendezést használ.';
        $strings['ThisScheduleUsesAStandardLayout'] = 'Ez a naptár alapértelmezett elrendezést használ.';
        $strings['SwitchLayoutWarning'] = 'Biztosan megváltoztatod az elrendezés típusát? Ezzel az összes idősáv törlődik.';
        $strings['DeleteThisTimeSlot'] = 'Törlöd ezt az idősávot?';
        $strings['Refresh'] = 'Frissítés';
        $strings['ViewReservation'] = 'Foglalás megtekintése';
        $strings['PublicId'] = 'Nyilvános azonosító';
        $strings['Public'] = 'Nyilvános';
        $strings['AtomFeedTitle'] = '%s foglalások';
        $strings['DefaultStyle'] = 'Alapértelmezett stílus';
        $strings['Standard'] = 'Alap';
        $strings['Wide'] = 'Széles';
        $strings['Tall'] = 'Magas';
        $strings['EmailTemplate'] = 'E-mail-sablon';
        $strings['SelectEmailTemplate'] = 'E-mail-sablon kiválasztása';
        $strings['ReloadOriginalContents'] = 'Eredeti tartalom újratöltése';
        $strings['UpdateEmailTemplateSuccess'] = 'Az e-mail-sablon frissült.';
        $strings['UpdateEmailTemplateFailure'] = 'Az e-mail-sablon nem frissíthető. Ellenőrizd, hogy a mappa írható-e.';
        $strings['BulkResourceDelete'] = 'Erőforrások tömeges törlése';
        $strings['NewVersion'] = 'Új verzió!';
        $strings['WhatsNew'] = 'Mi változott?';
        $strings['OnlyViewedCalendar'] = 'Ez a naptár csak naptárnézetben tekinthető meg.';
        $strings['Grid'] = 'Rács';
        $strings['List'] = 'Lista';
        $strings['NoReservationsFound'] = 'Nem található foglalás.';
        $strings['EmailReservation'] = 'Foglalás küldése e-mailben';
        $strings['AdHocMeeting'] = 'Alkalmi találkozó';
        $strings['NextReservation'] = 'Következő foglalás';
        $strings['MissedCheckin'] = 'Elmaradt érkezésrögzítés';
        $strings['MissedCheckout'] = 'Elmaradt távozásrögzítés';
        $strings['Utilization'] = 'Felhasználás';
        $strings['SpecificTime'] = 'Megadott időpont';
        $strings['ReservationSeriesEndingPreference'] = 'Amikor az ismétlődő foglalássorozatom a végéhez közeledik';
        $strings['NotAttending'] = 'Nem vesz részt';
        $strings['ViewAvailability'] = 'Szabad időpontok megtekintése';
        $strings['ReservationDetails'] = 'Foglalás részletei';
        $strings['StartTime'] = 'Kezdési időpont';
        $strings['EndTime'] = 'Befejezés időpontja';
        // End Strings

        // Install
        $strings['InstallApplication'] = 'LibreBooking telepítése';
        $strings['IncorrectInstallPassword'] = 'Sajnáljuk, a jelszó nem megfelelő.';
        $strings['SetInstallPassword'] = 'A telepítő futtatása előtt állíts be telepítési jelszót.';
        $strings['InstallPasswordInstructions'] = 'A(z) %s fájlban állítsd a(z) %s értékét egy véletlenszerű, nehezen kitalálható jelszóra, majd térj vissza ide.<br/>Használható például: %s';
        $strings['NoUpgradeNeeded'] = 'A LibreBooking naprakész. Nincs szükség frissítésre.';
        $strings['ProvideInstallPassword'] = 'Kérjük, adja meg a telepítői jelszavát.';
        $strings['InstallPasswordLocation'] = 'Konfigurációs fájl: %s; beállítás: %s.';
        $strings['VerifyInstallSettings'] = 'Erősítse meg az alapértelmezett beállításokat, mielőtt folytatjuk. Később itt megváltoztathatja %s.';
        $strings['DatabaseName'] = 'Adatbázis neve';
        $strings['DatabaseUser'] = 'Adatbázis felhasználója';
        $strings['DatabaseHost'] = 'Adatbázis kiszolgálója';
        $strings['DatabaseCredentials'] = 'Adj meg olyan MySQL-felhasználót, amely jogosult az adatbázis tábláinak létrehozására. A hozzáférési adatokat a rendszergazdától kérheted el.';
        $strings['MySQLUser'] = 'MySQL felhasználó';
        $strings['InstallOptionsWarning'] = 'Megosztott tárhelyen az alábbi lehetőségek nem feltétlenül működnek. Ilyenkor az adatbázist és a felhasználót a tárhely kezelőfelületén hozd létre.';
        $strings['CreateDatabase'] = 'Adatbázis létrehozása';
        $strings['CreateDatabaseUser'] = 'Adatbázis felhasználó létrehozása';
        $strings['PopulateExampleData'] = 'Mintaadatok importálása. Létrejön az admin/password adminisztrátori és a user/password felhasználói fiók.';
        $strings['DataWipeWarning'] = 'Figyelem: ezzel minden meglévő adat törlődik.';
        $strings['RunInstallation'] = 'Telepítés futtatása';
        $strings['UpgradeNotice'] = 'Az alábbi verzióról frissít <b>%s</b> az alábbira <b>%s</b>';
        $strings['RunUpgrade'] = 'Frissítés futtatása';
        $strings['Executing'] = 'Végrehajtás';
        $strings['StatementFailed'] = 'Sikertelen. Részletek:';
        $strings['SQLStatement'] = 'SQL-utasítás:';
        $strings['ErrorCode'] = 'Hibakód:';
        $strings['ErrorText'] = 'Hiba szövege:';
        $strings['InstallationSuccess'] = 'A telepítés sikeresen végrehajtva!';
        $strings['RegisterAdminUser'] = 'Hozz létre adminisztrátori fiókot, ha nem importáltál mintaadatokat. A(z) %s fájlban ehhez engedélyezni kell az önálló regisztrációt.';
        $strings['LoginWithSampleAccounts'] = 'Ha importáltad a mintaadatokat, adminisztrátorként az admin/password, általános felhasználóként a user/password adatokkal léphetsz be.';
        $strings['InstalledVersion'] = 'A LibreBooking telepített verziója: %s';
        $strings['InstallUpgradeConfig'] = 'Ajánlott a konfigurációs fájl frissítése';
        $strings['InstallationFailure'] = 'Hiba történt a telepítés során. Javítsd a jelzett problémákat, majd próbáld újra.';
        $strings['ConfigureApplication'] = 'LibreBooking beállítása';
        $strings['ConfigUpdateSuccess'] = 'A konfigurációs fájl már aktuális!';
        $strings['ConfigUpdateFailure'] = 'Nem tudjuk automatikusan frissíteni a konfigurációs fájlt. Kérjük, írja felül a config.php tartalmát a következőekkel:';
        $strings['ScriptUrlWarning'] = 'Az Ön <em>script.url</em> valószínűleg nem helyes. Jelenleg <strong>%s</strong>, úgy gondoljuk <strong>%s</strong>';
        // End Install

        // Errors
        $strings['LoginError'] = 'Nem találjuk a felhasználónevét vagy jelszavát';
        $strings['ReservationFailed'] = 'Foglalása nem hozható létre';
        $strings['MinNoticeError'] = 'A foglalást előre kell leadni. A legkorábbi foglalható kezdés: %s.';
        $strings['MinNoticeErrorUpdate'] = 'A foglalás módosítását előre kell jelezni. A(z) %s előtt kezdődő foglalások már nem módosíthatók.';
        $strings['MinNoticeErrorDelete'] = 'A foglalás törlését előre kell jelezni. A(z) %s előtt kezdődő foglalások már nem törölhetők.';
        $strings['MaxNoticeError'] = 'Erre az időpontra még túl korai foglalni. A legkésőbbi foglalható időpont: %s.';
        $strings['MinDurationError'] = 'A foglalás időtartama legalább %s.';
        $strings['MaxDurationError'] = 'A foglalás nem tarthat tovább, mint %s.';
        $strings['ConflictingAccessoryDates'] = 'Nincs elegendő mennyiség az alábbi kiegészítőkből:';
        $strings['NoResourcePermission'] = 'Egy vagy több erőforráshoz nincs megfelelő hozzáférésed.';
        $strings['ConflictingReservationDates'] = 'Ütköző foglalások vannak az alábbi időpontokban:';
        $strings['StartDateBeforeEndDateRule'] = 'A kezdésnek meg kell előznie a befejezést.';
        $strings['RecurringWithoutTerminationRule'] = 'Az ismétlődő foglalásokhoz befejezési dátum szükséges.';
        $strings['StartIsInPast'] = 'A kezdés dátuma és időpontja nem lehet a múltban.';
        $strings['EmailDisabled'] = 'Az admin letiltotta az e-mail értesítőket.';
        $strings['ValidLayoutRequired'] = 'Az idősávoknak a nap teljes 24 óráját le kell fedniük, 00:00-tól a következő nap 00:00 órájáig.';
        $strings['CustomAttributeErrors'] = 'Ellenőrizd a foglalási mezők alábbi hibáit:';
        $strings['CustomAttributeRequired'] = 'A(z) %s mező kitöltése kötelező.';
        $strings['CustomAttributeInvalid'] = 'A(z) %s mező értéke érvénytelen.';
        $strings['AttachmentLoadingError'] = 'Sajnáljuk, probléma adódott a kért fájl betöltésével.';
        $strings['InvalidAttachmentExtension'] = 'Csak az alábbi típusú fájlok tölthetők fel: %s';
        $strings['InvalidStartSlot'] = 'A megadott kezdési dátum vagy időpont érvénytelen.';
        $strings['InvalidEndSlot'] = 'A megadott befejezési dátum vagy időpont érvénytelen.';
        $strings['MaxParticipantsError'] = '%s: a résztvevők maximális száma %s.';
        $strings['ReservationCriticalError'] = 'Kritikus hiba történt a foglalás rögzítésekor. Amennyiben újra előfordul, lépjen kapcsolatba adminisztrátorával.';
        $strings['InvalidStartReminderTime'] = 'A kezdő időpont emlékeztetője nem érvényes.';
        $strings['InvalidEndReminderTime'] = 'A befejező időpont emlékeztetője nem érvényes.';
        $strings['QuotaExceeded'] = 'A foglalás túllépné a megengedett kvótát.';
        $strings['MultiDayRule'] = 'A(z) %s nem engedélyez több napra átnyúló foglalást.';
        $strings['InvalidReservationData'] = 'Probléma adódott az igényelt foglalásával.';
        $strings['PasswordError'] = 'A jelszónak tartalmaznia kell %s betűt, %s számot és %s speciális karaktert.';
        $strings['PasswordErrorRequirements'] = 'A jelszónak tartalmaznia kell %s nagy és kisbetűt, %s számot valamint %s speciális karaktert.';
        $strings['NoReservationAccess'] = 'Nincs jogosultságod a foglalás módosításához.';
        $strings['PasswordControlledExternallyError'] = 'Jelszavát egy külső rendszer kezeli, így innen nem frissíthető.';
        $strings['AccessoryResourceRequiredErrorMessage'] = 'A(z) %s kiegészítő csak ezekkel az erőforrásokkal együtt foglalható: %s';
        $strings['AccessoryMinQuantityErrorMessage'] = 'Legalább %s darabot kell foglalni ebből a kiegészítőből: %s';
        $strings['AccessoryMaxQuantityErrorMessage'] = 'Legfeljebb %s darab foglalható ebből a kiegészítőből: %s';
        $strings['AccessoryResourceAssociationErrorMessage'] = 'A(z) %s kiegészítő nem foglalható a kiválasztott erőforrással.';
        $strings['NoResources'] = 'Nincs kiválasztott erőforrás.';
        $strings['ParticipationNotAllowed'] = 'Nincs jogosultsága csatlakozni ehhez a foglaláshoz.';
        $strings['ReservationCannotBeCheckedOutFrom'] = 'Ehhez a foglaláshoz nem rögzíthető távozás.';
        $strings['ReservationCannotBeCheckedInTo'] = 'Ehhez a foglaláshoz nem rögzíthető érkezés.';
        $strings['InvalidEmailDomain'] = 'Az e-mail-cím tartománya nem engedélyezett.';
        $strings['TermsOfServiceError'] = 'El kell fogadnia a Felhasználási Feltételeket';
        $strings['UserNotFound'] = 'Ez a felhasználó nem található';
        $strings['ScheduleAvailabilityError'] = 'Ez a naptár %s és %s között érhető el.';
        $strings['ReservationNotFoundError'] = 'Foglalás nem található';
        $strings['ReservationNotAvailable'] = 'A foglalás nem érhető el.';
        $strings['TitleRequiredRule'] = 'Foglalás megnevezése szükséges';
        $strings['DescriptionRequiredRule'] = 'Foglalás leírása szükséges';
        $strings['WhatCanThisGroupManage'] = 'Mit kezelhet ez a csoport?';
        $strings['ReservationParticipationActivityPreference'] = 'Amikor valaki csatlakozik a foglalásomhoz vagy lemondja a részvételét';
        $strings['RegisteredAccountRequired'] = 'Csak regisztrált felhasználók foglalhatnak';
        // End Errors

        // Page Titles
        $strings['CreateReservation'] = 'Foglalás létrehozása';
        $strings['EditReservation'] = 'Foglalás módosítása';
        $strings['LogIn'] = 'Bejelentkezés';
        $strings['ManageReservations'] = 'Foglalások';
        $strings['AwaitingActivation'] = 'Várakozás az aktiválásra';
        $strings['PendingApproval'] = 'Jóváhagyásra vár';
        $strings['ManageSchedules'] = 'Naptárak kezelése';
        $strings['ManageResources'] = 'Erőforrások kezelése';
        $strings['ManageAccessories'] = 'Kiegészítők';
        $strings['ManageUsers'] = 'Felhasználók';
        $strings['ManageGroups'] = 'Csoportok';
        $strings['ManageQuotas'] = 'Kvóták';
        $strings['ManageBlackouts'] = 'Üzemszünetek';
        $strings['MyDashboard'] = 'Saját irányítópult';
        $strings['ServerSettings'] = 'Kiszolgáló beállításai';
        $strings['Dashboard'] = 'Irányítópult';
        $strings['Help'] = 'Segítség';
        $strings['Administration'] = 'Adminisztráció';
        $strings['About'] = 'Rólunk';
        $strings['Bookings'] = 'Foglalások';
        $strings['Schedule'] = 'Naptár';
        $strings['Account'] = 'Fiók';
        $strings['EditProfile'] = 'Profil szerkesztése';
        $strings['FindAnOpening'] = 'Szabad időpont keresése';
        $strings['OpenInvitations'] = 'Nyitott meghívások';
        $strings['ResourceCalendar'] = 'Erőforrásnaptár';
        $strings['Reservation'] = 'Új foglalás';
        $strings['Install'] = 'Telepítés';
        $strings['ChangePassword'] = 'Jelszó megváltoztatása';
        $strings['MyAccount'] = 'Fiókom';
        $strings['Profile'] = 'Profil';
        $strings['ApplicationManagement'] = 'Rendszerkezelés';
        $strings['ForgotPassword'] = 'Jelszó elfelejtése';
        $strings['NotificationPreferences'] = 'Értesítések kezelése';
        $strings['ManageAnnouncements'] = 'Közlemények kezelése';
        $strings['Responsibilities'] = 'Felelősségek';
        $strings['GroupReservations'] = 'Csoportfoglalások';
        $strings['ResourceReservations'] = 'Erőforrás-foglalások';
        $strings['Customization'] = 'Testreszabás';
        $strings['Attributes'] = 'Jellemzők';
        $strings['AccountActivation'] = 'Fiókaktiválás';
        $strings['ScheduleReservations'] = 'Naptár foglalásai';
        $strings['Reports'] = 'Jelentések';
        $strings['GenerateReport'] = 'Új jelentés készítése';
        $strings['MySavedReports'] = 'Mentett jelentéseim';
        $strings['CommonReports'] = 'Közös jelentések';
        $strings['ViewDay'] = 'Nap megtekintése';
        $strings['Group'] = 'Csoport';
        $strings['ManageConfiguration'] = 'Rendszerbeállítások';
        $strings['LookAndFeel'] = 'Megjelenés';
        $strings['ManageResourceGroups'] = 'Erőforráscsoportok kezelése';
        $strings['ManageResourceTypes'] = 'Erőforrástípusok kezelése';
        $strings['ManageResourceStatus'] = 'Erőforrásállapotok kezelése';
        $strings['ReservationColors'] = 'Foglalások színei';
        $strings['SearchReservations'] = 'Foglalás keresése';
        $strings['ManagePayments'] = 'Kifizetések';
        $strings['ViewCalendar'] = 'Naptár megtekintése';
        $strings['DataCleanup'] = 'Adatok törlése';
        $strings['ManageEmailTemplates'] = 'E-mail-sablonok kezelése';
        // End Page Titles

        // Day representations
        $strings['DaySundaySingle'] = 'V';
        $strings['DayMondaySingle'] = 'H';
        $strings['DayTuesdaySingle'] = 'K';
        $strings['DayWednesdaySingle'] = 'Sze';
        $strings['DayThursdaySingle'] = 'Cs';
        $strings['DayFridaySingle'] = 'P';
        $strings['DaySaturdaySingle'] = 'Szo';

        $strings['DaySundayAbbr'] = 'vas.';
        $strings['DayMondayAbbr'] = 'hét.';
        $strings['DayTuesdayAbbr'] = 'kedd';
        $strings['DayWednesdayAbbr'] = 'sze.';
        $strings['DayThursdayAbbr'] = 'csüt.';
        $strings['DayFridayAbbr'] = 'pén.';
        $strings['DaySaturdayAbbr'] = 'szo.';
        // End Day representations

        // Email Subjects
        $strings['ReservationApprovedSubject'] = 'A foglalásodat jóváhagyták';
        $strings['ReservationCreatedSubject'] = 'A foglalásod létrejött';
        $strings['ReservationUpdatedSubject'] = 'A foglalásod módosult';
        $strings['ReservationDeletedSubject'] = 'A foglalásodat törölték';
        $strings['ReservationCreatedAdminSubject'] = 'Értesítés: Egy foglalás létrehozva';
        $strings['ReservationUpdatedAdminSubject'] = 'Értesítés: egy foglalás módosult';
        $strings['ReservationDeleteAdminSubject'] = 'Értesítés: Egy foglalás eltávolítva';
        $strings['ReservationApprovalAdminSubject'] = 'Értesítés: Foglalás az engedélyét igényli';
        $strings['ParticipantAddedSubject'] = 'Hozzáadtak egy foglalás résztvevőihez';
        $strings['ParticipantDeletedSubject'] = 'Eltávolítottak egy foglalás résztvevői közül';
        $strings['InviteeAddedSubject'] = 'Meghívás egy foglalásra';
        $strings['ResetPasswordRequest'] = 'Jelszó visszaállítás igény';
        $strings['ActivateYourAccount'] = 'Kérjük, aktiválja fiókját';
        $strings['ReportSubject'] = 'Az igényelt kimutatás (%s)';
        $strings['ReservationStartingSoonSubject'] = 'Foglalása %s hamarosan kezdődik';
        $strings['ReservationEndingSoonSubject'] = 'Foglalása %s hamarosan befejeződik';
        $strings['UserAdded'] = 'Egy felhasználó hozzáadásra került';
        $strings['UserDeleted'] = 'Felhasználói fiók %s törlésre került %s által';
        $strings['GuestAccountCreatedSubject'] = '%s fiókjának részletei';
        $strings['AccountCreatedSubject'] = 'Fiókja %s részletei';
        $strings['InviteUserSubject'] = '%s meghívta, hogy csatlakozzon ehhez: %s';

        $strings['ReservationApprovedSubjectWithResource'] = 'A foglalásodat jóváhagyták: %s';
        $strings['ReservationCreatedSubjectWithResource'] = 'A foglalásod létrejött: %s';
        $strings['ReservationUpdatedSubjectWithResource'] = 'A foglalásod módosult: %s';
        $strings['ReservationDeletedSubjectWithResource'] = 'A foglalásodat törölték: %s';
        $strings['ReservationCreatedAdminSubjectWithResource'] = 'Értesítés: új foglalás ehhez: %s';
        $strings['ReservationUpdatedAdminSubjectWithResource'] = 'Értesítés: foglalás módosult ehhez: %s';
        $strings['ReservationDeleteAdminSubjectWithResource'] = 'Értesítés: foglalás törölve ehhez: %s';
        $strings['ReservationApprovalAdminSubjectWithResource'] = 'Jóváhagyásra váró foglalás ehhez: %s';
        $strings['ParticipantAddedSubjectWithResource'] = '%s hozzáadott egy foglalás résztvevőihez: %s';
        $strings['ParticipantDeletedSubjectWithResource'] = '%s eltávolított egy foglalás résztvevői közül: %s';
        $strings['InviteeAddedSubjectWithResource'] = '%s meghívott egy foglalásra: %s';
        $strings['MissedCheckinEmailSubject'] = 'Nem rögzítetted az érkezést ehhez a foglaláshoz: %s';
        $strings['ReservationShareSubject'] = '%s megosztott egy foglalást %s';
        $strings['ReservationSeriesEndingSubject'] = 'A(z) %s erőforrás ismétlődő foglalássorozata ekkor ér véget: %s';
        $strings['ReservationParticipantAccept'] = '%s elfogadta a meghívást: %s (%s)';
        $strings['ReservationParticipantDecline'] = '%s elutasította a meghívást: %s (%s)';
        $strings['ReservationParticipantJoin'] = '%s csatlakozott ehhez: %s (%s)';
        // End Email Subjects

        //NEEDS CHECKING
        //Past Reservations
        $strings['NoPastReservations'] = 'Még nincs korábbi foglalásod.';
        $strings['PastReservations'] = 'Korábbi foglalások';
        $strings['AllNoPastReservations'] = 'Az elmúlt %s napban nem volt foglalásod.';
        $strings['AllPastReservations'] = 'Az összes korábbi foglalás';
        $strings['Yesterday'] = 'Tegnap';
        $strings['EarlierThisWeek'] = 'Korábban ezen a héten';
        $strings['PreviousWeek'] = 'Előző hét';
        //End Past Reservations

        //Group Upcoming Reservations
        $strings['NoGroupUpcomingReservations'] = 'A csoportjaidnak nincs közelgő foglalása.';
        $strings['GroupUpcomingReservations'] = 'Csoportjaim közelgő foglalásai';
        //End Group Upcoming Reservations

        //Facebook Login SDK Error
        $strings['FacebookLoginErrorMessage'] = 'Hiba történt a bejelentkezés során a Facebookkal. Kérjük, próbálja újra.';
        //End Facebook Login SDK Error

        //Pending Approval Reservations in Dashboard
        $strings['NoPendingApprovalReservations'] = 'Jelenleg nincs jóváhagyásra váró foglalás.';
        $strings['PendingApprovalReservations'] = 'Jóváhagyásra váró foglalások';
        $strings['LaterThisMonth'] = 'Később ebben a hónapban';
        $strings['LaterThisYear'] = 'Később idén';
        //End Pending Approval Reservations in Dashboard

        //Missing Check In/Out Reservations in Dashboard
        $strings['NoMissingCheckOutReservations'] = 'Nincs távozásrögzítésre váró foglalás.';
        $strings['MissingCheckOutReservations'] = 'Távozásrögzítésre váró foglalások';
        //End Missing Check In/Out Reservations in Dashboard

        //Schedule Resource Permissions
        $strings['NoResourcePermissions'] = 'Nincs jogosultságod a foglalás erőforrásainak megtekintéséhez.';
        //End Schedule Resource Permissions
        //END NEEDS CHECKING


        $strings['DatabaseConnectionError'] = 'Nem sikerült kapcsolódni az adatbázishoz. Keresd a rendszergazdát.';
        $strings['DatabaseNotFoundError'] = 'A beállított adatbázis nem érhető el. Keresd a rendszergazdát.';
        $strings['JavascriptRequired'] = 'Az alkalmazás használatához engedélyezd a JavaScriptet a böngésződben.';
        $strings['UrlCopiedToClipboard'] = 'A hivatkozás a vágólapra került.';
        $strings['ConfigurationEnvWarning'] = 'Egyes beállításokat környezeti változók vagy a <code>.env</code> fájl felülírnak. Módosításukhoz előbb ezeket kell eltávolítani vagy átállítani.';
        $strings['SignInWith'] = 'Bejelentkezés ezzel:';
        $strings['CreditsEachCost1'] = 'Minden';
        $strings['CreditsEachCost2'] = 'egység ára';
        $strings['CreditsCount'] = 'Egységek száma';
        $strings['PermanentlyPurgeAllDeletedReservations'] = 'Az összes törölt foglalás végleges eltávolítása';
        $strings['CurrentReservation'] = 'Aktuális foglalás';
        $strings['New'] = 'Új';
        $strings['Updated'] = 'Frissítve';
        $strings['Custom'] = 'Egyedi';
        $strings['AddDate'] = 'Dátum hozzáadása';
        $strings['RepeatOn'] = 'Ismétlés napja';
        $strings['ScheduleConcurrentMaximum'] = 'Egyszerre összesen <b>%s</b> erőforrás foglalható.';
        $strings['ScheduleConcurrentMaximumNone'] = 'Az egyszerre foglalható erőforrások száma nincs korlátozva.';
        $strings['ScheduleMaximumConcurrent'] = 'Egyszerre foglalható erőforrások maximális száma';
        $strings['ScheduleMaximumConcurrentNote'] = 'A beállítás korlátozza, hogy ebben a naptárban egyszerre összesen hány erőforrás lehet foglalva.';
        $strings['ScheduleResourcesPerReservationMaximum'] = 'Egy foglalás legfeljebb <b>%s</b> erőforrást tartalmazhat.';
        $strings['ScheduleResourcesPerReservationNone'] = 'Az egy foglaláshoz tartozó erőforrások száma nincs korlátozva.';
        $strings['ScheduleResourcesPerReservation'] = 'Erőforrások maximális száma foglalásonként';
        $strings['ResourceConcurrentReservations'] = 'Legfeljebb %s párhuzamos foglalás engedélyezése';
        $strings['ResourceConcurrentReservationsNone'] = 'Párhuzamos foglalások tiltása';
        $strings['AllowConcurrentReservations'] = 'Párhuzamos foglalások engedélyezése';
        $strings['ResourceDisplayInstructions'] = 'Nincs kiválasztott erőforrás. A megjelenítéshez szükséges hivatkozás a Rendszerkezelés / Erőforrások menüben található. Az erőforrásnak nyilvánosan elérhetőnek kell lennie.';
        $strings['Owner'] = 'Foglaló';
        $strings['MaximumConcurrentReservations'] = 'Párhuzamos foglalások maximális száma';
        $strings['NotifyUsers'] = 'Felhasználók értesítése';
        $strings['Message'] = 'Üzenet';
        $strings['AllUsersWhoHaveAReservationInTheNext'] = 'Mindenki, akinek foglalása van a következő időszakban:';
        $strings['ChangeResourceStatus'] = 'Erőforrás állapotának módosítása';
        $strings['UpdateGroupsOnImport'] = 'Meglévő csoportok frissítése névegyezés esetén';
        $strings['GroupsImportInstructions'] = '<ul><li>A fájl legyen CSV formátumú.</li><li>A név kötelező.</li><li>A tagokat vesszővel elválasztott e-mail-címekkel add meg.</li><li>Frissítéskor az üres taglista megtartja a meglévő tagságokat.</li><li>A jogosultságoknál vesszővel elválasztott erőforrásneveket adj meg.</li><li>Frissítéskor az üres jogosultságlista megtartja a meglévő jogosultságokat.</li><li>Mintának használd a mellékelt sablont.</li></ul>';
        $strings['PhoneRequired'] = 'Add meg a telefonszámot.';
        $strings['OrganizationRequired'] = 'Add meg a szervezet nevét.';
        $strings['PositionRequired'] = 'Add meg a beosztást.';
        $strings['GroupMembership'] = 'Csoporttagság';
        $strings['AvailableGroups'] = 'Elérhető csoportok';
        $strings['CheckingAvailabilityError'] = 'A szabad időpontok nem kérdezhetők le: túl sok erőforrás van kiválasztva.';
        $strings['ScanToSchedule'] = 'A foglaláshoz olvasd be a kódot';
        $strings['MaintenanceNotice'] = 'Karbantartás folyamatban. Hamarosan újra elérhető lesz az oldal.';
        $strings['MoreResourceActions'] = 'További erőforrás-műveletek';
        $strings['PopulateLargeExampleData'] = 'Nagyobb mintaadatkészlet importálása további felhasználókkal, erőforrásokkal, csoportokkal és foglalásokkal a valósághű teszteléshez.';
        $strings['LdapConnectionErrorMessage'] = 'Nem sikerült kapcsolódni az LDAP-kiszolgálóhoz. Keresd a rendszergazdát.';
        $strings['LdapDependencyMissingMessage'] = 'Az LDAP-hitelesítéshez hiányzik a <code>pear/net_ldap2</code> csomag. Telepítés: <code>composer require pear/net_ldap2</code>';
        $strings['InstancesOverlapRule'] = 'Az ismétlődő foglalás egyes alkalmai átfedik egymást:';
        $strings['InvalidNumberOfResourcesError'] = 'Egy foglalás legfeljebb %s erőforrást tartalmazhat.';
        $strings['ScheduleTotalReservationsError'] = 'Ebben a naptárban egyszerre legfeljebb %s erőforrás foglalható. A foglalás az alábbi időpontokban túllépné ezt a korlátot:';
        $strings['SelfRegistrationDisabled'] = 'Ehhez az e-mail-címhez még nincs fiók, az önálló regisztráció pedig nem engedélyezett. Fiók létrehozásához keresd a rendszergazdát.';
        $strings['CheckResources'] = 'Erőforrások megtekintése';
        $strings['CheckSchedules'] = 'Naptárak megtekintése';
        $strings['ParticipantUpdatedSubjectWithResource'] = '%s módosított egy foglalást ehhez: %s';
        $strings['ReservationAvailableSubject'] = '%s elérhető ekkor: %s';
        $strings['ResourceStatusChangedSubject'] = 'Megváltozott az erőforrás elérhetősége: %s';
        $strings['Other'] = 'Egyéb';
        $strings['Check'] = 'Áttekintés';
        $strings['PermissionType'] = 'Jogosultság típusa';
        $strings['NoResourcesToView'] = 'Nincs megjeleníthető erőforrás.';
        $strings['Info'] = '_PAGE_ / _PAGES_ oldal (összesen _MAX_ bejegyzés)';
        $strings['LengthMenu'] = 'Oldalanként _MENU_ bejegyzés';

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
        $days['full'] = ['vasárnap', 'hétfő', 'kedd', 'szerda', 'csütörtök', 'péntek', 'szombat'];
        // The three letter abbreviation
        $days['abbr'] = ['vas.', 'hét.', 'kedd', 'sze.', 'csüt.', 'pén.', 'szo.'];
        // The two letter abbreviation
        $days['two'] = ['V', 'H', 'K', 'Sze', 'Cs', 'P', 'Szo'];
        // The one letter abbreviation
        $days['letter'] = ['V', 'H', 'K', 'Sze', 'Cs', 'P', 'Szo'];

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
        $months['full'] = ['január', 'február', 'március', 'április', 'május', 'június', 'július', 'augusztus', 'szeptember', 'október', 'november', 'december'];
        // The three letter month name
        $months['abbr'] = ['jan.', 'febr.', 'márc.', 'ápr.', 'máj.', 'jún.', 'júl.', 'aug.', 'szept.', 'okt.', 'nov.', 'dec.'];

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
        return 'hu';
    }
}
