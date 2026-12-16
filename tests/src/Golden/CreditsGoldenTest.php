<?php

declare(strict_types=1);

namespace LibreBooking\Tests\Golden;

use CreditCost;
use CreditLogView;
use Date;
use PageInfo;
use PHPUnit\Framework\Attributes\DataProvider;
use TransactionLogView;

require_once(ROOT_DIR . 'lib/Common/namespace.php');
require_once(ROOT_DIR . 'Domain/Access/namespace.php');
require_once(ROOT_DIR . 'Domain/CreditCost.php');
require_once(ROOT_DIR . 'Domain/Values/CreditLogView.php');
require_once(ROOT_DIR . 'Domain/Values/TransactionLogView.php');

/**
 * The page "Credits", with its two logs, and the checkout.
 */
class CreditsGoldenTest extends GoldenTemplateTestCase
{
    private const TIMEZONE = 'America/New_York';

    protected function setUp(): void
    {
        parent::setUp();

        $_SERVER['SCRIPT_NAME'] = "/Web/a'b&c.php";
    }

    #[DataProvider('purchaseSettings')]
    public function testUserCredits(bool $allowPurchase, bool $isCostSet): void
    {
        $vars = [
            'CurrentCredits' => 2.5,
            'AllowPurchasingCredits' => $allowPurchase,
            'IsCreditCostSet' => $isCostSet,
            'CreditCosts' => [
                new CreditCost(count: 1, cost: 1.0, currency: 'USD'),
                new CreditCost(count: 5, cost: 4.5, currency: 'USD'),
            ],
            'CreditCost' => '$1.00',
        ] + self::pageVariables();

        $this->assertEnginesMatch(templateName: 'Credits/user_credits', vars: $vars);

        $output = $this->twigRenderer()->render(templateName: 'Credits/user_credits.twig', vars: $vars);
        $this->assertStringContainsString("creditLogUrl: '/Web/a\\'b&c.php?dr=creditLog", $output);
    }

    /**
     * @return array<string, array{bool, bool}>
     */
    public static function purchaseSettings(): array
    {
        return [
            'credits can be bought' => [true, true],
            'no price is set' => [true, false],
            'credits cannot be bought' => [false, true],
        ];
    }

    public function testCreditLog(): void
    {
        $vars = [
            'CreditLog' => [
                self::creditLogEntry('Credits updated by Ann O&#039;Neil <b>'),
                self::creditLogEntry(null),
            ],
            'PageInfo' => new PageInfo(totalResults: 12, pageNumber: 2, pageSize: 5),
            'Timezone' => self::TIMEZONE,
        ];

        $this->assertEnginesMatch(templateName: 'Credits/credit_log', vars: $vars);
        $this->assertStringContainsString(
            '<td>Credits updated by Ann O&#039;Neil &lt;b&gt;</td>',
            $this->twigRenderer()->render(templateName: 'Credits/credit_log.twig', vars: $vars)
        );
    }

    public function testTransactionLog(): void
    {
        $entry = new TransactionLogView(
            transactionDate: self::date(),
            status: 'a<b',
            invoiceNumber: 'c<d',
            transactionId: 'e<f',
            total: 19.99,
            fee: 0.58,
            currency: 'EUR',
            transactionHref: '',
            refundHref: '',
            gatewayTransactionDate: '',
            gatewayName: 'g<h',
            userId: 1
        );
        $entry->AmountRefunded = 5.25;
        $vars = [
            'TransactionLog' => [$entry],
            'PageInfo' => new PageInfo(totalResults: 1, pageNumber: 1, pageSize: 5),
            'Timezone' => self::TIMEZONE,
        ];

        $this->assertEnginesMatch(templateName: 'Credits/transaction_log', vars: $vars);

        $output = $this->twigRenderer()->render(templateName: 'Credits/transaction_log.twig', vars: $vars);
        foreach (['a&lt;b', 'c&lt;d', 'e&lt;f', 'g&lt;h'] as $value) {
            $this->assertStringContainsString("<td>$value</td>", $output);
        }
    }

    /**
     * CheckoutPresenter sets nothing else for an empty cart.
     */
    public function testCheckoutWithAnEmptyCart(): void
    {
        $this->assertEnginesMatch(
            templateName: 'Credits/checkout',
            vars: ['IsCartEmpty' => true, 'Email' => 'ann@example.com'] + self::pageVariables()
        );
    }

    #[DataProvider('paymentGateways')]
    public function testCheckout(bool $payPal, bool $stripe): void
    {
        $this->assertEnginesMatch(
            templateName: 'Credits/checkout',
            vars: self::checkoutVariables(payPal: $payPal, stripe: $stripe)
        );
    }

    /**
     * @return array<string, array{bool, bool}>
     */
    public static function paymentGateways(): array
    {
        return [
            'PayPal' => [true, false],
            'Stripe' => [false, true],
            'both' => [true, true],
        ];
    }

    public function testCheckoutEscapesItsValues(): void
    {
        $output = $this->twigRenderer()->render(
            templateName: 'Credits/checkout.twig',
            vars: self::checkoutVariables(payPal: true, stripe: true)
        );

        $this->assertStringContainsString('client-id=pay%26%22pal&intent=capture&currency=EUR&', $output);
        $this->assertStringContainsString("CREATE_PAYMENT_URL = '/Web/a\\'b&c.php?action=", $output);
        $this->assertStringContainsString("key: 'pk\\'1'", $output);
        $this->assertStringContainsString("email: 'o\\'neil@example.com'", $output);
        $this->assertStringContainsString("description: '€\\'59.97', amount: 5997", $output);
    }

    /**
     * @return array<string, mixed>
     */
    private static function checkoutVariables(bool $payPal, bool $stripe): array
    {
        return [
            'IsCartEmpty' => false,
            'PayPalEnabled' => $payPal,
            'PayPalClientId' => 'pay&"pal',
            'StripeEnabled' => $stripe,
            'StripePublishableKey' => "pk'1",
            'Currency' => 'EUR',
            'Email' => 'o&#039;neil@example.com',
            'CreditCount' => 5,
            'CreditQuantity' => 3.0,
            'CreditCost' => '€19.99',
            'Total' => "€'59.97",
            'TotalUnformatted' => 59.97,
        ] + self::pageVariables();
    }

    private static function creditLogEntry(?string $note): CreditLogView
    {
        return new CreditLogView(date: self::date(), note: $note, originalCount: 10, count: 8);
    }

    private static function date(): Date
    {
        return Date::Parse(dateString: '2026-03-06 14:00', timezone: 'UTC');
    }
}
