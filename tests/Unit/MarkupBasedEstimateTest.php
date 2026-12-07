<?php

namespace Tests\Unit;

use App\Support\MarkupBasedEstimate;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MarkupBasedEstimateTest extends TestCase
{
    #[DataProvider('validAmounts')]
    public function test_calculates_estimated_cogs_and_gross_profit_with_peso_rounding(
        string $revenue,
        string $expectedCogs,
        string $expectedGrossProfit,
    ): void {
        $estimate = MarkupBasedEstimate::fromRevenue($revenue);

        $this->assertNotNull($estimate);
        $this->assertSame($expectedCogs, $estimate['estimated_cogs']);
        $this->assertSame($expectedGrossProfit, $estimate['estimated_gross_profit']);
        $this->assertSame($estimate['revenue_cents'], $estimate['estimated_cogs_cents'] + $estimate['estimated_gross_profit_cents']);
    }

    public static function validAmounts(): array
    {
        return [
            'exact markup example' => ['130.00', '100.00', '30.00'],
            'fractional cents round half up' => ['0.03', '0.02', '0.01'],
            'one cent' => ['0.01', '0.01', '0.00'],
            'large amount' => ['1000000.00', '769,230.77', '230,769.23'],
            'zero revenue' => ['0.00', '0.00', '0.00'],
        ];
    }

    #[DataProvider('invalidAmounts')]
    public function test_negative_or_invalid_revenue_is_unavailable(mixed $revenue): void
    {
        $this->assertNull(MarkupBasedEstimate::fromRevenue($revenue));
    }

    public static function invalidAmounts(): array
    {
        return [
            'negative' => ['-0.01'],
            'malformed' => ['not-a-number'],
            'too many decimals' => ['1.001'],
            'infinite' => [INF],
            'out of range' => ['999999999999999999999999.00'],
        ];
    }
}
