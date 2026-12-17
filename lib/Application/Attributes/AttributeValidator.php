<?php

use LibreBooking\Domain\Attribute\AttributeSubject;

require_once(ROOT_DIR . 'lib/Common/Validators/namespace.php');

class AttributeValidator extends ValidatorBase
{
    /**
     * @var IAttributeService
     */
    private $service;

    /**
     * @var CustomAttributeCategory|int
     */
    private $category;

    /**
     * @var array<int, string|null> by attribute id
     */
    private array $attributes;

    /**
     * @var array|string[]
     */
    protected $messages;

    /**
     * @var int|null
     */
    private $entityId;

    /**
     * @var bool
     */
    private $isAdmin;

    /**
     * @param IAttributeService $service
     * @param $category int|CustomAttributeCategory
     * @param array<int, string|null> $attributes submitted values by attribute id
     * @param $entityId int
     * @param bool $isAdmin
     * @param list<AttributeSubject> $subjects the subjects the values are
     *                                         saved with, each checked; none
     *                                         to check the entity's subject
     */
    public function __construct(IAttributeService $service, $category, array $attributes, $entityId = null, $isAdmin = false, private array $subjects = [])
    {
        $this->service = $service;
        $this->category = $category;
        $this->attributes = $attributes;
        $this->entityId = $entityId;
        $this->isAdmin = $isAdmin;
    }

    /**
     * @return void
     */
    public function Validate()
    {
        if (empty($this->attributes)) {
            $this->isValid = true;
            return;
        }

        $this->isValid = true;
        $this->messages = [];
        foreach ($this->subjects === [] ? [null] : $this->subjects as $subject) {
            $result = $this->service->Validate(category: $this->category, attributeValues: $this->attributes, entityIds: $this->entityId, isAdmin: $this->isAdmin, subject: $subject);
            $this->isValid = $this->isValid && $result->IsValid();
            $this->messages = array_values(array_unique(array: array_merge($this->messages, (array) $result->Errors())));
        }
    }

    public function Messages()
    {
        return $this->messages;
    }
}

class AttributeValidatorInline extends AttributeValidator
{
    private bool $attributeMissing;

    /**
     * @param IAttributeService $service
     * @param int|CustomAttributeCategory $category
     * @param array<int, string>|null $attribute the one submitted value by
     *                                           attribute id; null when the
     *                                           submitted attribute name or
     *                                           value is not usable, which
     *                                           fails validation
     * @param int|null $entityId
     * @param bool $isAdmin
     */
    public function __construct(
        IAttributeService $service,
        $category,
        ?array $attribute,
        $entityId = null,
        $isAdmin = false
    ) {
        parent::__construct(
            service: $service,
            category: $category,
            attributes: $attribute ?? [],
            entityId: $entityId,
            isAdmin: $isAdmin,
        );
        $this->attributeMissing = $attribute === null;
    }

    /**
     * @return void
     */
    public function Validate()
    {
        if ($this->attributeMissing) {
            $this->isValid = false;
            $this->messages = [self::MissingAttributeMessage()];

            return;
        }

        parent::Validate();
    }

    /**
     * The error shown when the attribute name or value of an inline
     * attribute update is not usable.
     */
    public static function MissingAttributeMessage(): string
    {
        $resources = Resources::GetInstance();

        return $resources->GetString(
            key: 'CustomAttributeInvalid',
            args: [$resources->GetString(key: 'Attribute')],
        );
    }

    public function ReturnsErrorResponse()
    {
        return true;
    }
}
