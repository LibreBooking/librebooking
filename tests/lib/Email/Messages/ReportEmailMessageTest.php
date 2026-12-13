<?php

declare(strict_types=1);

require_once(ROOT_DIR . 'lib/Application/Reporting/namespace.php');
require_once(ROOT_DIR . 'lib/Email/Messages/ReportEmailMessage.php');

class ReportEmailMessageTest extends TestBase
{
    public function testAttachesTheReportAsCsv(): void
    {
        $rows = [
            [ColumnNames::ACCESSORY_NAME => 'Projector', ColumnNames::RESOURCE_NAME_ALIAS => 'Room 1'],
            [ColumnNames::ACCESSORY_NAME => 'Say "hi"', ColumnNames::RESOURCE_NAME_ALIAS => 'Room 2'],
        ];
        $report = new CustomReport(rows: $rows, attributeRepository: new FakeAttributeRepository());
        $savedReport = new GeneratedSavedReport(savedReport: new FakeSavedReport(), report: $report);

        $message = new ReportEmailMessage(
            report: $savedReport,
            definition: new ReportDefinition(report: $report, timezone: null),
            toAddress: 'to@example.com',
            reportUser: $this->fakeUser,
            selectedColumns: ''
        );

        $this->assertTrue($message->HasStringAttachment());
        $this->assertSame('fake.csv', $message->AttachmentFileName());
        $this->assertSame(
            "\"Accessory\",\"Resource\"\n\"Projector\",\"Room 1\"\n\"Say \"\"hi\"\"\",\"Room 2\"\n",
            $message->AttachmentContents()
        );
    }
}
