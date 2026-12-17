<?php

use LibreBooking\Application\Attribute\AttributeViewerAccess;
use LibreBooking\Domain\Attribute\AttributeCategory;

require_once(ROOT_DIR . 'Pages/Admin/AdminPage.php');
require_once(ROOT_DIR . 'Presenters/ActionPresenter.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');

interface IManageReservationColorsPage extends IActionPage
{
    /**
     * @param LBAttribute[] $attributes
     */
    public function SetAttributes($attributes);

    /**
     * @param ReservationColorRule[] $rules
     */
    public function SetRules($rules);

    /**
     * @return array<int, string> attribute id => value
     */
    public function GetAttributes();

    /**
     * @return string|null
     */
    public function GetColor();

    public function GetRuleId(): ?int;
}

class ManageReservationColorsPresenter extends ActionPresenter
{
    /**
     * @var IReservationRepository
     */
    private $reservationRepository;

    /**
     * @var IAttributeRepository
     */
    private $attributeRepository;

    /**
     * @var IManageReservationColorsPage
     */
    private $page;

    public function __construct(IManageReservationColorsPage $page, IReservationRepository $reservationRepository, IAttributeRepository $attributeRepository)
    {
        parent::__construct($page);
        $this->page = $page;
        $this->reservationRepository = $reservationRepository;
        $this->attributeRepository = $attributeRepository;

        $this->AddAction('add', 'Add');
        $this->AddAction('delete', 'Delete');
    }

    public function PageLoad()
    {
        $attrs = [];
        foreach ($this->OfferedAttributes() as $a) {
            $attrs[] = new LBAttribute($a);
        }
        $this->page->SetAttributes($attrs);

        $rules = $this->reservationRepository->GetReservationColorRules();
        $this->page->SetRules($rules);
    }

    public function Add()
    {
        $values = AttributeFilter::Filtering(
            values: $this->page->GetAttributes(),
            definitions: $this->OfferedAttributes(),
            category: AttributeCategory::Reservation,
        );
        if (count($values) == 1) {
            [$attribute, $value] = reset($values);
            $colorRule = ReservationColorRule::Create(attributeId: $attribute->Id(), requiredValue: $value, color: $this->page->GetColor());
            $this->reservationRepository->AddReservationColorRule($colorRule);
        }
    }

    /**
     * The reservation attributes the admin may base a color on: those whose
     * values it may see.
     *
     * @return CustomAttribute[]
     */
    private function OfferedAttributes(): array
    {
        return AttributeFilter::Offered(
            definitions: $this->attributeRepository->GetByCategory(CustomAttributeCategory::RESERVATION),
            viewer: AttributeViewerAccess::forSomeEntity(viewer: ServiceLocator::GetServer()->GetUserSession())
        );
    }

    public function Delete()
    {
        $ruleId = $this->page->GetRuleId();
        $rule = $this->reservationRepository->GetReservationColorRule($ruleId);
        $this->reservationRepository->DeleteReservationColorRule($rule);
    }
}

class ManageReservationColorsPage extends ActionPage implements IManageReservationColorsPage
{
    /**
     * @var ManageReservationColorsPresenter
     */
    private $presenter;

    public function __construct()
    {
        parent::__construct('ReservationColors', 1);

        $this->presenter = new ManageReservationColorsPresenter($this, new ReservationRepository(), new AttributeRepository());
    }

    public function ProcessAction()
    {
        $this->presenter->ProcessAction();
    }

    public function ProcessDataRequest($dataRequest)
    {
        // TODO: Implement ProcessDataRequest() method.
    }

    public function ProcessPageLoad()
    {
        $this->presenter->PageLoad();
        $this->Display('Admin/Reservations/manage_reservation_colors.tpl');
    }

    public function SetAttributes($attributes)
    {
        $this->Set('Attributes', $attributes);
    }

    public function SetRules($rules)
    {
        $this->Set('Rules', $rules);
    }

    public function GetAttributes()
    {
        return iterator_to_array(iterator: AttributeFormParser::GetAttributeValues(posted: $this->GetForm(FormKeys::ATTRIBUTE_PREFIX)));
    }

    public function GetColor(): ?string
    {
        return $this->GetFormString(key: FormKeys::RESERVATION_COLOR);
    }

    public function GetRuleId(): ?int
    {
        return $this->GetFormInt(key: FormKeys::RESERVATION_COLOR_RULE_ID);
    }
}
