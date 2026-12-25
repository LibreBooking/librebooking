<?php

require_once(ROOT_DIR . 'lib/Application/Authentication/namespace.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');

interface IManageUsersServiceFactory
{
    /**
     * @return IManageUsersService
     */
    public function CreateAdmin();
}

class ManageUsersServiceFactory implements IManageUsersServiceFactory
{
    public function CreateAdmin()
    {
        $userRepository = new UserRepository();
        return new ManageUsersService(
            registration: new AdminRegistration(),
            userRepository: $userRepository,
            groupRepository: new GroupRepository(),
            userViewRepository: $userRepository,
            passwordEncryption: new PasswordEncryption(),
            attributeService: new AttributeService(attributeRepository: new AttributeRepository()),
        );
    }
}
