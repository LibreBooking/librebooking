<?php

require_once(ROOT_DIR . 'lib/Application/Reporting/namespace.php');
require_once(ROOT_DIR . 'lib/Application/Attributes/namespace.php');

use LibreBooking\Application\Attribute\ReportAttributeVisibility;

class CustomReport implements IReport
{
    /**
     * @var CustomReportData
     */
    private $data;
    /**
     * @var ReportColumns
     */
    private $cols;
    /**
     * @var int
     */
    private $resultCount = 0;

    /**
     * @param array $rows
     * @param IAttributeRepository $attributeRepository
     * @param UserSession $viewer who sees the report; attribute values the
     *                            viewer may not see are left out (see ReportAttributeVisibility)
     */
    public function __construct(
        $rows,
        IAttributeRepository $attributeRepository,
        UserSession $viewer,
        ?IResourceRepository $resourceRepository = null,
        ?IUserRepository $userRepository = null
    ) {
        $this->resultCount = count($rows);

        $definitions = [];

        $this->cols = new ReportColumns();
        if (count($rows) > 0) {
            foreach ($rows[0] as $columnName => $value) {
                $category = ReportAttributeVisibility::LIST_COLUMNS[$columnName] ?? null;
                if ($category === null) {
                    $this->cols->Add($columnName);
                    continue;
                }

                $definitions[$category->value] = [];
                foreach ($attributeRepository->GetByCategory($category) as $attribute) {
                    $definitions[$category->value][$attribute->Id()] = $attribute;
                    $this->cols->AddAttribute(attributeTypeId: $category->value, attributeId: $attribute->Id(), label: $attribute->Label());
                }
            }
        }

        $visibility = new ReportAttributeVisibility(
            viewer: $viewer,
            definitions: $definitions,
            resourceRepository: $resourceRepository ?? new ResourceRepository(),
            userRepository: $userRepository ?? new UserRepository(),
        );
        $this->data = new CustomReportData($visibility->visibleRows(rows: $rows));
    }

    /**
     * @return IReportColumns
     */
    public function GetColumns()
    {
        return $this->cols;
    }

    /**
     * @return IReportData
     */
    public function GetData()
    {
        return $this->data;
    }

    /**
     * @return int
     */
    public function ResultCount()
    {
        return $this->resultCount;
    }
}
