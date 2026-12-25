<?php

use LibreBooking\Domain\Attribute\SubmittedAttributeValues;

class AttributeValueRequest
{
    public function __construct(public $attributeId, public $attributeValue)
    {
    }

    public static function Example()
    {
        return new AttributeValueRequest(1, 'attribute value');
    }

    /**
     * The attribute values of an API request, as sent.
     *
     * @param iterable<object> $requests with attributeId and attributeValue
     */
    public static function ToSubmitted(iterable $requests): SubmittedAttributeValues
    {
        $values = [];
        foreach ($requests as $request) {
            $values[(int) $request->attributeId] = (string) ($request->attributeValue ?? '');
        }

        return SubmittedAttributeValues::fromArray(values: $values);
    }
}
