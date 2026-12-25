<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Application\Attribute;

use FakeAuthorizationService;
use FakeBookableResource;
use FakeUserRepository;
use LibreBooking\Application\Attribute\AttributeViewerAccess;
use LibreBooking\Domain\Attribute\AccessContext;
use NullUserSession;
use TestBase;
use User;
use UserGroup;
use UserSession;

class AttributeViewerAccessTest extends TestBase
{
    private const VIEWER_ID = 2;
    private const OWNER_ID = 1;

    private FakeAuthorizationService $authorization;

    private UserSession $viewer;

    public function setUp(): void
    {
        parent::setUp();

        $this->authorization = new FakeAuthorizationService();
        $this->viewer = new UserSession(self::VIEWER_ID);
    }

    public function testAnAnonymousViewerIsNeitherOwnerNorAdmin(): void
    {
        $this->AllowEverything();
        $none = AccessContext::nobody();
        $resource = new FakeBookableResource(10);

        foreach ([null, new NullUserSession()] as $viewer) {
            $this->assertEquals($none, $this->access()->forReservation(viewer: $viewer, ownerId: 0, resources: [$resource]));
            $this->assertEquals($none, $this->access()->forUser(viewer: $viewer, userId: 0));
            $this->assertEquals($none, $this->access()->forResource(viewer: $viewer, resource: $resource));
            $this->assertEquals($none, $this->access()->forResourceType(viewer: $viewer));
        }
    }

    public function testTheReservationOwnerIsOwner(): void
    {
        $this->assertEquals(
            AccessContext::owner(),
            $this->access()->forReservation(viewer: $this->viewer, ownerId: self::VIEWER_ID, resources: [])
        );
    }

    public function testWhoMayBookForTheOwnerIsOwner(): void
    {
        $this->assertFalse($this->access()->forReservation(viewer: $this->viewer, ownerId: self::OWNER_ID, resources: [])->isOwner);

        $this->authorization->_CanReserveFor = true;

        $this->assertTrue($this->access()->forReservation(viewer: $this->viewer, ownerId: self::OWNER_ID, resources: [])->isOwner);
    }

    public function testAReservationWithoutOwnerHasNoOwner(): void
    {
        $this->authorization->_CanReserveFor = true;

        $this->assertFalse($this->access()->forReservation(viewer: $this->viewer, ownerId: null, resources: [])->isOwner);
    }

    public function testAnAdminForTheOwnerIsAReservationAdmin(): void
    {
        $this->authorization->_IsAdminFor = true;

        $this->assertTrue($this->access()->forReservation(viewer: $this->viewer, ownerId: self::OWNER_ID, resources: [])->isAdmin);
    }

    public function testAResourceAdminOfABookedResourceIsAReservationAdmin(): void
    {
        $this->authorization->_CanEditForResource = true;

        $this->assertFalse($this->access()->forReservation(viewer: $this->viewer, ownerId: self::OWNER_ID, resources: [])->isAdmin, 'no booked resource');
        $this->assertTrue($this->access()->forReservation(viewer: $this->viewer, ownerId: self::OWNER_ID, resources: [new FakeBookableResource(10)])->isAdmin);
    }

    public function testStrippedAdminRightsStayStripped(): void
    {
        $this->AllowEverything();
        $this->viewer->IsAdmin = true;
        $stripped = $this->viewer->WithoutAdminPrivileges();
        $resource = new FakeBookableResource(10);

        $this->assertEquals(
            AccessContext::owner(),
            $this->access()->forReservation(viewer: $stripped, ownerId: self::OWNER_ID, resources: [$resource])
        );
        $this->assertFalse($this->access()->forUser(viewer: $stripped, userId: self::OWNER_ID)->isAdmin);
        $this->assertFalse($this->access()->forResource(viewer: $stripped, resource: $resource)->isAdmin);
        $this->assertFalse($this->access()->forResourceType(viewer: $stripped)->isAdmin);
    }

    public function testAUserIsOwnerOfThemselvesOnly(): void
    {
        $this->authorization->_CanReserveFor = true;

        $this->assertEquals(AccessContext::owner(), $this->access()->forUser(viewer: $this->viewer, userId: self::VIEWER_ID));
        $this->assertFalse($this->access()->forUser(viewer: $this->viewer, userId: self::OWNER_ID)->isOwner, 'booking for a user does not make one their owner');
    }

    public function testAnAdminForTheUserIsAUserAdmin(): void
    {
        $this->assertFalse($this->access()->forUser(viewer: $this->viewer, userId: self::OWNER_ID)->isAdmin);

        $this->authorization->_IsAdminFor = true;

        $this->assertTrue($this->access()->forUser(viewer: $this->viewer, userId: self::OWNER_ID)->isAdmin);
    }

    public function testWhoMayEditAResourceIsItsAdmin(): void
    {
        $resource = new FakeBookableResource(10);
        $this->assertEquals(AccessContext::nobody(), $this->access()->forResource(viewer: $this->viewer, resource: $resource));

        $this->authorization->_CanEditForResource = true;

        $this->assertEquals(AccessContext::admin(), $this->access()->forResource(viewer: $this->viewer, resource: $resource));
    }

    public function testApplicationScheduleAndResourceAdminsAreResourceTypeAdmins(): void
    {
        $this->AllowEverything();
        $this->assertEquals(AccessContext::nobody(), $this->access()->forResourceType(viewer: $this->viewer));

        $this->viewer->IsResourceAdmin = true;
        $this->assertEquals(AccessContext::admin(), $this->access()->forResourceType(viewer: $this->viewer));

        $this->viewer->IsResourceAdmin = false;
        $this->viewer->IsAdmin = true;
        $this->assertTrue($this->access()->forResourceType(viewer: $this->viewer)->isAdmin);

        $this->viewer->IsAdmin = false;
        $this->viewer->IsScheduleAdmin = true;
        $this->assertTrue($this->access()->forResourceType(viewer: $this->viewer)->isAdmin);

        $this->viewer->IsScheduleAdmin = false;
        $this->viewer->IsGroupAdmin = true;
        $this->assertFalse($this->access()->forResourceType(viewer: $this->viewer)->isAdmin);
    }

    public function testAnyAdminRoleIsAdminForSomeEntityNeverOwner(): void
    {
        $this->assertEquals(AccessContext::nobody(), AttributeViewerAccess::forSomeEntity(viewer: $this->viewer));
        $this->assertEquals(AccessContext::nobody(), AttributeViewerAccess::forSomeEntity(viewer: null));

        foreach (['IsAdmin', 'IsGroupAdmin', 'IsResourceAdmin', 'IsScheduleAdmin'] as $role) {
            $viewer = new UserSession(self::VIEWER_ID);
            $viewer->{$role} = true;
            $this->assertEquals(AccessContext::admin(), AttributeViewerAccess::forSomeEntity(viewer: $viewer), $role);

            $viewer->AllowAdminPrivileges = false;
            $this->assertFalse(AttributeViewerAccess::forSomeEntity(viewer: $viewer)->isAdmin, $role . ' without admin rights');
        }
    }

    public function testOnlyAnApplicationAdminIsAdminForEveryEntity(): void
    {
        $this->viewer->IsGroupAdmin = true;
        $this->viewer->IsResourceAdmin = true;
        $this->viewer->IsScheduleAdmin = true;
        $this->assertEquals(AccessContext::nobody(), AttributeViewerAccess::forEveryEntity(viewer: $this->viewer));

        $this->viewer->IsAdmin = true;
        $this->assertEquals(AccessContext::admin(), AttributeViewerAccess::forEveryEntity(viewer: $this->viewer));

        $this->viewer->AllowAdminPrivileges = false;
        $this->assertFalse(AttributeViewerAccess::forEveryEntity(viewer: $this->viewer)->isAdmin);
        $this->assertFalse(AttributeViewerAccess::forEveryEntity(viewer: null)->isAdmin);
    }

    public function testOnlyRolesThatEditResourcesAreAdminForSomeResource(): void
    {
        $this->viewer->IsGroupAdmin = true;
        $this->assertEquals(AccessContext::nobody(), AttributeViewerAccess::forSomeResource(viewer: $this->viewer));
        $this->assertFalse(AttributeViewerAccess::forSomeResource(viewer: null)->isAdmin);

        foreach (['IsAdmin', 'IsResourceAdmin', 'IsScheduleAdmin'] as $role) {
            $viewer = new UserSession(self::VIEWER_ID);
            $viewer->{$role} = true;
            $this->assertEquals(AccessContext::admin(), AttributeViewerAccess::forSomeResource(viewer: $viewer), $role);

            $viewer->AllowAdminPrivileges = false;
            $this->assertFalse(AttributeViewerAccess::forSomeResource(viewer: $viewer)->isAdmin, $role . ' without admin rights');
        }
    }

    public function testTheOwnerOnTheirOwnFormIsOwnerNeverAdmin(): void
    {
        $this->assertEquals(AccessContext::owner(), AttributeViewerAccess::forOwner());
    }

    public function testTheConfiguredAuthorizationPluginDecidesWhenNoServiceIsGiven(): void
    {
        $plugin = new FakeAuthorizationService();
        $plugin->_IsAdminFor = true;
        $this->fakePluginManager->authorizationPlugin = $plugin;

        $this->assertTrue((new AttributeViewerAccess())->forUser(viewer: $this->viewer, userId: self::OWNER_ID)->isAdmin);
    }

    private function AllowEverything(): void
    {
        $this->authorization->_CanReserveFor = true;
        $this->authorization->_IsAdminFor = true;
        $this->authorization->_CanEditForResource = true;
    }

    public function testAListedUserIsAdministeredByAnAdminOfOneOfTheirGroups(): void
    {
        $this->viewer->IsGroupAdmin = true;
        $viewerUser = new User();
        $viewerUser->WithOwnedGroups([new UserGroup(groupId: 7, groupName: 'seven')]);
        $users = new FakeUserRepository();
        $users->_User = $viewerUser;
        $access = new AttributeViewerAccess(authorizationService: $this->authorization, userRepository: $users);

        $this->assertTrue($access->forListedUser(viewer: $this->viewer, userId: 5, groupIds: [3, 7])->isAdmin);
        $this->assertFalse($access->forListedUser(viewer: $this->viewer, userId: 6, groupIds: [3])->isAdmin);
        $this->assertTrue($access->forListedUser(viewer: $this->viewer, userId: self::VIEWER_ID, groupIds: [])->isOwner);

        $this->viewer->AllowAdminPrivileges = false;
        $this->assertFalse($access->forListedUser(viewer: $this->viewer, userId: 5, groupIds: [7])->isAdmin);
    }

    private function access(): AttributeViewerAccess
    {
        return new AttributeViewerAccess(authorizationService: $this->authorization);
    }
}
