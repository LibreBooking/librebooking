<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

require_once(ROOT_DIR . 'Pages/Credits/CheckoutPage.php');

class CheckoutPageTest extends TestBase
{
    /**
     * Stripe expects the smallest unit of the currency: cents, but whole yen.
     */
    #[DataProvider('totals')]
    public function testStripeAmountIsInTheSmallestUnitOfTheCurrency(
        string $currency,
        float $price,
        float $quantity,
        int $expectedAmount
    ): void {
        $page = new class () extends CheckoutPage {
            public function StripeAmount(): mixed
            {
                return $this->GetVar('StripeAmount');
            }
        };
        $cost = new CreditCost(count: 1, cost: $price, currency: $currency);

        $page->SetTotals(total: $cost->GetTotal($quantity), cost: $cost, creditQuantity: $quantity);

        $this->assertSame($expectedAmount, $page->StripeAmount());
    }

    /**
     * @return array<string, array{string, float, float, int}>
     */
    public static function totals(): array
    {
        return [
            'dollars' => ['USD', 5.0, 3.0, 1500],
            'a product that is slightly less than a whole cent' => ['USD', 19.99, 1.0, 1999],
            'yen have no smaller unit' => ['JPY', 500.0, 3.0, 1500],
        ];
    }
}
