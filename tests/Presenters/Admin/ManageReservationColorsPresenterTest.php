<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'Pages/Admin/ManageReservationColorsPage.php');

use LibreBooking\Domain\Attribute\AttributeAccess;
use LibreBooking\Domain\Attribute\AttributeAccessLevel;
use LibreBooking\Domain\Attribute\AttributeCategory;
use LibreBooking\Domain\Attribute\AttributeDefinition;
use LibreBooking\Domain\Attribute\AttributeType;

class ManageReservationColorsPresenterTest extends TestBase
{
    private IManageReservationColorsPage&\PHPUnit\Framework\MockObject\MockObject $page;

    private IReservationRepository&\PHPUnit\Framework\MockObject\MockObject $reservationRepository;

    private ManageReservationColorsPresenter $presenter;

    public function setUp(): void
    {
        parent::setup();

        $attributeRepository = new FakeAttributeRepository();
        $attributeRepository->_CustomAttributes = [
            self::Attribute(id: 1, viewLevel: AttributeAccessLevel::Everyone),
            self::Attribute(id: 2, viewLevel: AttributeAccessLevel::Admin),
        ];
        $this->page = $this->createMock(IManageReservationColorsPage::class);
        $this->reservationRepository = $this->createMock(IReservationRepository::class);
        $this->reservationRepository->method('GetReservationColorRules')->willReturn([]);
        $this->presenter = new ManageReservationColorsPresenter(
            page: $this->page,
            reservationRepository: $this->reservationRepository,
            attributeRepository: $attributeRepository,
        );
    }

    public function testOnlyAttributesTheViewerMaySeeAreOffered(): void
    {
        $offered = [];
        $this->page->method('SetAttributes')->willReturnCallback(
            static function (array $attributes) use (&$offered): void {
                $offered[] = array_map(callback: static fn (CustomAttribute $attribute): int => $attribute->Id(), array: $attributes);
            }
        );

        $this->fakeUser->IsResourceAdmin = false;
        $this->presenter->PageLoad();
        $this->fakeUser->IsGroupAdmin = true;
        $this->presenter->PageLoad();

        $this->assertSame([[1], [1, 2]], $offered);
    }

    public function testARuleForAnAttributeNotOfferedIsNotAdded(): void
    {
        $this->fakeUser->IsResourceAdmin = false;
        $this->page->method('GetAttributes')->willReturn([2 => 'secret']);
        $this->page->method('GetColor')->willReturn('ff0000');

        $this->reservationRepository->expects($this->never())->method('AddReservationColorRule');

        $this->presenter->Add();
    }

    public function testARuleForAnOfferedAttributeIsAdded(): void
    {
        $this->fakeUser->IsResourceAdmin = false;
        $this->page->method('GetAttributes')->willReturn([1 => 'open']);
        $this->page->method('GetColor')->willReturn('ff0000');

        $this->reservationRepository->expects($this->once())->method('AddReservationColorRule')
            ->with($this->callback(static fn (ReservationColorRule $rule): bool => $rule->AttributeId == 1 && $rule->RequiredValue === 'open'));

        $this->presenter->Add();
    }

    private static function Attribute(int $id, AttributeAccessLevel $viewLevel): CustomAttribute
    {
        return CustomAttribute::FromDefinition(definition: new AttributeDefinition(
            id: $id,
            label: "a$id",
            type: AttributeType::SingleLineText,
            category: AttributeCategory::Reservation,
            access: new AttributeAccess(viewLevel: $viewLevel, editLevel: AttributeAccessLevel::Admin),
        ));
    }
}
