<?php

declare(strict_types=1);

namespace LibreBooking\Application\Attribute;

use IAuthorizationService;
use IResource;
use IUserRepository;
use LibreBooking\Domain\Attribute\AccessContext;
use PluginManager;
use ReservationItemView;
use SlotLabelResource;
use User;
use UserRepository;
use UserSession;

/**
 * Who a viewer is for the subject of an attribute: its owner and whether an
 * admin for it. Admin rights stripped from the session (the resource display)
 * are never restored from stored roles. A missing or anonymous session is
 * neither owner nor admin.
 *
 * The authorization service can be a plugin, whose parameter names are its
 * own: the calls on it stay positional.
 *
 * Depends on legacy global classes (UserSession, IResource,
 * IAuthorizationService, PluginManager, User, UserRepository,
 * ReservationItemView, SlotLabelResource); callers must have loaded them
 * through the legacy include chain.
 */
class AttributeViewerAccess
{
    private ?User $viewerUser = null;

    /**
     * @var array<string, AccessContext> by viewer, owner and resource
     */
    private array $itemAccess = [];

    public function __construct(private ?IAuthorizationService $authorizationService = null, private ?IUserRepository $userRepository = null)
    {
    }

    /**
     * Owner: the viewer is the owner or may book for them. Admin: an admin
     * for the owner or a resource admin of one of the booked resources.
     *
     * @param IResource[] $resources the booked resources
     */
    public function forReservation(?UserSession $viewer, ?int $ownerId, array $resources): AccessContext
    {
        if (!self::isSignedIn(viewer: $viewer)) {
            return AccessContext::nobody();
        }

        $ownerId = $ownerId ?: null;
        $isOwner = $ownerId !== null
            && ((int) $viewer->UserId === $ownerId || $this->authorization()->CanReserveFor($viewer, $ownerId));
        $isAdmin = $viewer->AllowAdminPrivileges
            && (($ownerId !== null && $this->authorization()->IsAdminFor($viewer, $ownerId)) || $this->canEditOneOf(viewer: $viewer, resources: $resources));

        return new AccessContext(isOwner: $isOwner, isAdmin: $isAdmin);
    }

    /**
     * Owner: the viewer is that user. Admin: an admin for that user.
     */
    public function forUser(?UserSession $viewer, int $userId): AccessContext
    {
        if (!self::isSignedIn(viewer: $viewer)) {
            return AccessContext::nobody();
        }

        return new AccessContext(
            isOwner: (int) $viewer->UserId === $userId,
            isAdmin: $viewer->AllowAdminPrivileges && $this->authorization()->IsAdminFor($viewer, $userId),
        );
    }

    /**
     * As ForUser, for a list whose users' groups are known: a group admin is
     * admin for a listed user in a group they administer, decided from the
     * viewer's groups, loaded once, instead of loading every listed user.
     * This is the rule of the built-in authorization service.
     *
     * @param int[] $groupIds the listed user's groups
     */
    public function forListedUser(?UserSession $viewer, int $userId, array $groupIds): AccessContext
    {
        if (!self::isSignedIn(viewer: $viewer)) {
            return AccessContext::nobody();
        }

        $isGroupAdmin = $viewer->IsGroupAdmin && $groupIds !== [] && $this->viewerUser(viewer: $viewer)->IsGroupAdminFor($groupIds);

        return new AccessContext(
            isOwner: (int) $viewer->UserId === $userId,
            isAdmin: $viewer->AllowAdminPrivileges && ($viewer->IsAdmin || $isGroupAdmin),
        );
    }

    /**
     * No owner. Admin: the viewer may edit the resource.
     */
    public function forResource(?UserSession $viewer, IResource $resource): AccessContext
    {
        if (!self::isSignedIn(viewer: $viewer)) {
            return AccessContext::nobody();
        }

        return new AccessContext(
            isOwner: false,
            isAdmin: $viewer->AllowAdminPrivileges && $this->authorization()->CanEditForResource($viewer, $resource),
        );
    }

    /**
     * No owner. Admin: an application, schedule or resource admin, the roles
     * the resource type page lets in.
     */
    public function forResourceType(?UserSession $viewer): AccessContext
    {
        if (!self::isSignedIn(viewer: $viewer)) {
            return AccessContext::nobody();
        }

        return new AccessContext(
            isOwner: false,
            isAdmin: $viewer->AllowAdminPrivileges && ($viewer->IsAdmin || $viewer->IsScheduleAdmin || $viewer->IsResourceAdmin),
        );
    }

    /**
     * The viewer on entities it may administer, for a filter over a list: an
     * admin with any admin role. Holds for every entity of the admin pages,
     * which list only what the viewer administers; elsewhere it is only the
     * best case, for a filter that checks each entity. Never owner: a list
     * holds other people's entities.
     */
    public static function forSomeEntity(?UserSession $viewer): AccessContext
    {
        if (!self::isSignedIn(viewer: $viewer)) {
            return AccessContext::nobody();
        }

        return new AccessContext(
            isOwner: false,
            isAdmin: $viewer->AllowAdminPrivileges
                && ($viewer->IsAdmin || $viewer->IsGroupAdmin || $viewer->IsResourceAdmin || $viewer->IsScheduleAdmin),
        );
    }

    /**
     * The viewer on resources it may administer, for a filter over resources:
     * an application, resource or schedule admin. Group admins administer
     * no resource. Only the best case outside the admin pages, as
     * forSomeEntity(). Never owner.
     */
    public static function forSomeResource(?UserSession $viewer): AccessContext
    {
        if (!self::isSignedIn(viewer: $viewer)) {
            return AccessContext::nobody();
        }

        return new AccessContext(
            isOwner: false,
            isAdmin: $viewer->AllowAdminPrivileges
                && ($viewer->IsAdmin || $viewer->IsResourceAdmin || $viewer->IsScheduleAdmin),
        );
    }

    /**
     * The viewer on every entity of a list that may hold any entity: admin
     * only as an application admin. Never owner.
     */
    public static function forEveryEntity(?UserSession $viewer): AccessContext
    {
        if (!self::isSignedIn(viewer: $viewer)) {
            return AccessContext::nobody();
        }

        return new AccessContext(isOwner: false, isAdmin: $viewer->AllowAdminPrivileges && $viewer->IsAdmin);
    }

    /**
     * The owner on their own form, request or email, never as an admin: the
     * profile, the registration, the account API, the owner's reservation
     * emails and the walk-up booker at the resource display, whom an email
     * identifies but does not authenticate. Admin rights apply on the admin
     * pages.
     */
    public static function forOwner(): AccessContext
    {
        return AccessContext::owner();
    }

    /**
     * As ForReservation, for a listed reservation or slot, by its owner and
     * its own resource; the same owner and resource are decided once.
     */
    public function forReservationItem(?UserSession $viewer, ReservationItemView $reservation): AccessContext
    {
        $ownerId = empty($reservation->OwnerId) ? null : (int) $reservation->OwnerId;

        return $this->itemAccess[$viewer?->UserId . '|' . $ownerId . '|' . $reservation->ResourceId] ??= $this->forReservation(
            viewer: $viewer,
            ownerId: $ownerId,
            resources: empty($reservation->ResourceId) ? [] : [new SlotLabelResource($reservation)],
        );
    }

    /**
     * @param IResource[] $resources
     */
    private function canEditOneOf(UserSession $viewer, array $resources): bool
    {
        foreach ($resources as $resource) {
            if ($this->authorization()->CanEditForResource($viewer, $resource)) {
                return true;
            }
        }

        return false;
    }

    private function viewerUser(UserSession $viewer): User
    {
        return $this->viewerUser ??= ($this->userRepository ?? new UserRepository())->LoadById($viewer->UserId);
    }

    private function authorization(): IAuthorizationService
    {
        return $this->authorizationService ??= PluginManager::Instance()->LoadAuthorization();
    }

    /**
     * @phpstan-assert-if-true UserSession $viewer
     */
    private static function isSignedIn(?UserSession $viewer): bool
    {
        return $viewer !== null && $viewer->IsLoggedIn();
    }
}
