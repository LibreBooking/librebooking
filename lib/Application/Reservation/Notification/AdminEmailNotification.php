<?php

require_once(ROOT_DIR . 'lib/Email/Messages/ReservationCreatedEmailAdmin.php');
require_once(ROOT_DIR . 'lib/Email/Messages/ReservationUpdatedEmailAdmin.php');
require_once(ROOT_DIR . 'lib/Email/Messages/ReservationDeletedEmailAdmin.php');
require_once(ROOT_DIR . 'lib/Email/Messages/ReservationRequiresApprovalEmailAdmin.php');

abstract class AdminEmailNotification implements IReservationNotification
{
    /**
     * @var IUserRepository
     */
    protected $userRepo;

    /**
     * @var IUserViewRepository
     */
    protected $userViewRepo;

    /**
     * @var IAttributeRepository
     */
    protected $attributeRepository;

    /**
     * @param IUserRepository $userRepo
     * @param IUserViewRepository $userViewRepo
     * @param IAttributeRepository $attributeRepository
     */
    public function __construct(IUserRepository $userRepo, IUserViewRepository $userViewRepo, IAttributeRepository $attributeRepository)
    {
        $this->userRepo = $userRepo;
        $this->userViewRepo = $userViewRepo;
        $this->attributeRepository = $attributeRepository;
    }

    /**
     * @param ReservationSeries $reservationSeries
     * @return void
     */
    public function Notify($reservationSeries)
    {
        $resourceAdmins = [];
        $applicationAdmins = [];
        $groupAdmins = [];

        if ($this->SendForResourceAdmins($reservationSeries)) {
            $resourceAdmins = $this->userViewRepo->GetResourceAdmins($reservationSeries->ResourceId());
        }
        if ($this->SendForApplicationAdmins($reservationSeries)) {
            $applicationAdmins = $this->userViewRepo->GetApplicationAdmins();
        }
        if ($this->SendForGroupAdmins($reservationSeries)) {
            $groupAdmins = $this->userViewRepo->GetGroupAdmins($reservationSeries->UserId());
        }

        $admins = array_merge($resourceAdmins, $applicationAdmins, $groupAdmins);

        if (count($admins) == 0) {
            // skip if there is nobody to send to
            return;
        }

        $owner = $this->userRepo->LoadById($reservationSeries->UserId());
        $resource = $reservationSeries->Resource();

        $adminIds = [];
        $resources = Resources::GetInstance();
        $originalLanguage = $resources->CurrentLanguage;
        /** @var UserDto $admin */
        foreach ($admins as $admin) {
            $id = $admin->Id();
            if (array_key_exists($id, $adminIds) || $id == $owner->Id()) {
                // only send to each person once
                continue;
            }
            $adminIds[$id] = true;

            try {
                $message = $this->GetMessage(
                    admin: $admin,
                    owner: $owner,
                    reservationSeries: $reservationSeries,
                    resource: $resource,
                    adminUser: $this->userRepo->LoadById($id)
                );
                ServiceLocator::GetEmailService()->Send($message);
            } finally {
                $resources->SetLanguage($originalLanguage);
            }

        }
    }

    /**
     * @param UserDto $admin
     * @param User $owner
     * @param ReservationSeries $reservationSeries
     * @param BookableResource $resource
     * @param User $adminUser the recipient, for what it may see
     * @return IEmailMessage
     */
    abstract protected function GetMessage($admin, $owner, $reservationSeries, $resource, User $adminUser);

    /**
     * @param ReservationSeries $reservationSeries
     * @return bool
     */
    abstract protected function SendForResourceAdmins(ReservationSeries $reservationSeries);

    /**
     * @param ReservationSeries $reservationSeries
     * @return bool
     */
    abstract protected function SendForApplicationAdmins(ReservationSeries $reservationSeries);

    /**
     * @param ReservationSeries $reservationSeries
     * @return bool
     */
    abstract protected function SendForGroupAdmins(ReservationSeries $reservationSeries);
}

class AdminEmailCreatedNotification extends AdminEmailNotification
{
    protected function GetMessage($admin, $owner, $reservationSeries, $resource, User $adminUser)
    {
        return new ReservationCreatedEmailAdmin(
            adminDto: $admin,
            reservationOwner: $owner,
            reservationSeries: $reservationSeries,
            primaryResource: $resource,
            attributeRepository: $this->attributeRepository,
            adminUser: $adminUser
        );
    }

    protected function SendForResourceAdmins(ReservationSeries $reservationSeries)
    {
        return Configuration::Instance()->GetKey(
            ConfigKeys::RESERVATION_NOTIFY_RESOURCE_ADMIN_ADD,
            new BooleanConverter()
        );
    }

    protected function SendForApplicationAdmins(ReservationSeries $reservationSeries)
    {
        return Configuration::Instance()->GetKey(
            ConfigKeys::RESERVATION_NOTIFY_APPLICATION_ADMIN_ADD,
            new BooleanConverter()
        );
    }

    protected function SendForGroupAdmins(ReservationSeries $reservationSeries)
    {
        return Configuration::Instance()->GetKey(
            ConfigKeys::RESERVATION_NOTIFY_GROUP_ADMIN_ADD,
            new BooleanConverter()
        );
    }
}

class AdminEmailUpdatedNotification extends AdminEmailNotification
{
    protected function GetMessage($admin, $owner, $reservationSeries, $resource, User $adminUser)
    {
        return new ReservationUpdatedEmailAdmin(
            adminDto: $admin,
            reservationOwner: $owner,
            reservationSeries: $reservationSeries,
            primaryResource: $resource,
            attributeRepository: $this->attributeRepository,
            adminUser: $adminUser
        );
    }

    protected function SendForResourceAdmins(ReservationSeries $reservationSeries)
    {
        return Configuration::Instance()->GetKey(
            ConfigKeys::RESERVATION_NOTIFY_RESOURCE_ADMIN_UPDATE,
            new BooleanConverter()
        );
    }


    protected function SendForApplicationAdmins(ReservationSeries $reservationSeries)
    {
        return Configuration::Instance()->GetKey(
            ConfigKeys::RESERVATION_NOTIFY_APPLICATION_ADMIN_UPDATE,
            new BooleanConverter()
        );
    }

    protected function SendForGroupAdmins(ReservationSeries $reservationSeries)
    {
        return Configuration::Instance()->GetKey(
            ConfigKeys::RESERVATION_NOTIFY_GROUP_ADMIN_UPDATE,
            new BooleanConverter()
        );
    }
}

class AdminEmailDeletedNotification extends AdminEmailNotification
{
    protected function GetMessage($admin, $owner, $reservationSeries, $resource, User $adminUser)
    {
        return new ReservationDeletedEmailAdmin(
            adminDto: $admin,
            reservationOwner: $owner,
            reservationSeries: $reservationSeries,
            primaryResource: $resource,
            attributeRepository: $this->attributeRepository,
            adminUser: $adminUser
        );
    }

    protected function SendForResourceAdmins(ReservationSeries $reservationSeries)
    {
        return Configuration::Instance()->GetKey(
            ConfigKeys::RESERVATION_NOTIFY_RESOURCE_ADMIN_DELETE,
            new BooleanConverter()
        );
    }


    protected function SendForApplicationAdmins(ReservationSeries $reservationSeries)
    {
        return Configuration::Instance()->GetKey(
            ConfigKeys::RESERVATION_NOTIFY_APPLICATION_ADMIN_DELETE,
            new BooleanConverter()
        );
    }

    protected function SendForGroupAdmins(ReservationSeries $reservationSeries)
    {
        return Configuration::Instance()->GetKey(
            ConfigKeys::RESERVATION_NOTIFY_GROUP_ADMIN_DELETE,
            new BooleanConverter()
        );
    }
}

class AdminEmailApprovalNotification extends AdminEmailNotification
{
    protected function GetMessage($admin, $owner, $reservationSeries, $resource, User $adminUser)
    {
        return new ReservationRequiresApprovalEmailAdmin(
            adminDto: $admin,
            reservationOwner: $owner,
            reservationSeries: $reservationSeries,
            primaryResource: $resource,
            attributeRepository: $this->attributeRepository,
            adminUser: $adminUser
        );
    }

    protected function SendForResourceAdmins(ReservationSeries $reservationSeries)
    {
        return $reservationSeries->RequiresApproval() &&
            Configuration::Instance()->GetKey(
                ConfigKeys::RESERVATION_NOTIFY_RESOURCE_ADMIN_APPROVAL,
                new BooleanConverter()
            );
    }

    protected function SendForApplicationAdmins(ReservationSeries $reservationSeries)
    {
        return $reservationSeries->RequiresApproval() &&
            Configuration::Instance()->GetKey(
                ConfigKeys::RESERVATION_NOTIFY_APPLICATION_ADMIN_APPROVAL,
                new BooleanConverter()
            );
    }

    protected function SendForGroupAdmins(ReservationSeries $reservationSeries)
    {
        return $reservationSeries->RequiresApproval() &&
            Configuration::Instance()->GetKey(
                ConfigKeys::RESERVATION_NOTIFY_GROUP_ADMIN_APPROVAL,
                new BooleanConverter()
            );
    }
}
