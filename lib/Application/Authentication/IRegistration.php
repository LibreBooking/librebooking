<?php

use LibreBooking\Domain\Attribute\SubmittedAttributeValues;
use LibreBooking\Domain\Attribute\AccessContext;

interface IRegistration
{
    /**
     * @param string $login
     * @param string $email
     * @param string $firstName
     * @param string $lastName
     * @param string $password unencrypted password
     * @param string|null $timezone name of user timezone; empty for the
     *        configured default timezone
     * @param string $language preferred language code
     * @param int|null $homepageId lookup id of the page to redirect the user to on login; null for the default page
     * @param array $additionalFields key value pair of additional fields to use during registration
     * @param SubmittedAttributeValues|null $attributeValues the submitted values; null for none
     * @param null|UserGroup[] $groups
     * @param bool $acceptTerms
     * @param AccessContext $attributeAccess who sets the values
     * @return User
     */
    public function Register(
        $login,
        $email,
        $firstName,
        $lastName,
        $password,
        $timezone,
        $language,
        $homepageId,
        $additionalFields = [],
        ?SubmittedAttributeValues $attributeValues = null,
        $groups = null,
        $acceptTerms = false,
        AccessContext $attributeAccess = new AccessContext(isOwner: true, isAdmin: false)
    );

    /**
     * @param string $loginName
     * @param string $emailAddress
     * @return bool if the user exists or not
     */
    public function UserExists($loginName, $emailAddress);

    /**
     * Add or update a user who has already been authenticated
     * @param AuthenticatedUser $user
     * @param bool $insertOnly
     * @param bool $overwritePassword
     * @return void
     */
    public function Synchronize(AuthenticatedUser $user, $insertOnly = false, $overwritePassword = true);
}
