<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\RevenueForecast;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RevenueForecastTest extends TestCase
{
    private function today(string $date = '2026-10-26'): CarbonImmutable
    {
        return CarbonImmutable::parse($date.' 15:00:00', 'Asia/Manila');
    }

    private function completeDays(int $days, CarbonImmutable $today, float $amount = 100): array
    {
        $daily = [];
        for ($offset = $days; $offset >= 1; $offset--) {
            $daily[$today->subDays($offset)->toDateString()] = $amount;
        }
        return $daily;
    }

    public function test_sparse_dates_use_calendar_denominator_without_claiming_zero_business_activity(): void
    {
        $daily = ['2026-10-19' => 93806, '2026-10-20' => 6587.50, '2026-10-22' => 1282.50,
            '2026-10-23' => 16000, '2026-10-26' => 47500];
        $result = (new RevenueForecast)->forecast($daily, $this->today());
        $week = $result['periods']['7days'];
        $this->assertSame('ready', $result['status']);
        $this->assertSame('2026-10-19', $week['historical']['start']);
        $this->assertSame('2026-10-25', $week['historical']['end']);
        $this->assertSame(4, $week['historical']['recordedDays']);
        $this->assertSame(7, $week['historical']['windowDays']);
        $this->assertEquals(117676, $week['historical']['actualTotal']);
        $this->assertEqualsWithDelta(117676 / 7, $week['historical']['averageDailyRevenue'], 0.00001);
        $this->assertTrue($week['forecastAvailable']);
        $this->assertTrue($week['historical']['provisional']);
        $this->assertEquals(117676, $week['total']);
        $this->assertCount(7, array_filter($week['predicted'], static fn ($value) => $value !== null));
        $this->assertNull($week['actual'][array_search('2026-10-21', $week['dates'], true)]);
        $this->assertEquals(47500, $week['actual'][array_search('2026-10-26', $week['dates'], true)]);
        $this->assertStringContainsString('Provisional recorded-data forecast', $week['explanation']);
        $this->assertStringContainsString('unknown business activity', $result['limitations']);
        $this->assertEquals(array_values($daily), $result['history']['amounts']);
    }

    public function test_complete_daily_observations_use_calendar_day_baseline_and_round_to_centavos(): void
    {
        $daily = $this->completeDays(30, $this->today(), 100.25);
        $daily['2026-10-01'] = 0;
        $result = (new RevenueForecast)->forecast($daily, $this->today());
        $month = $result['periods']['30days'];
        $this->assertTrue($month['forecastAvailable']);
        $this->assertSame(30, $month['historical']['recordedDays']);
        $this->assertEquals(2907.25, $month['historical']['actualTotal']);
        $this->assertEqualsWithDelta(2907.25 / 30, $month['historical']['averageDailyRevenue'], 0.00001);
        $this->assertEquals(2907.25, $month['total']);
        $this->assertEquals(0, $month['actual'][array_search('2026-10-01', $month['dates'], true)]);
        $this->assertCount(30, array_filter($month['predicted'], static fn ($value) => $value !== null));
        $this->assertTrue($result['periods']['quarter']['forecastAvailable']);
        $this->assertSame(90, $result['periods']['quarter']['historical']['windowDays']);
    }

    public function test_today_is_visible_but_excluded_from_training_and_future_sales_do_not_leak(): void
    {
        $daily = $this->completeDays(7, $this->today(), 100);
        $daily['2026-10-26'] = 999999;
        $daily['2026-10-27'] = 888888;
        $result = (new RevenueForecast)->forecast($daily, $this->today());
        $week = $result['periods']['7days'];
        $this->assertTrue($week['forecastAvailable']);
        $this->assertEquals(700, $week['historical']['actualTotal']);
        $this->assertEquals(700, $week['total']);
        $this->assertEquals(999999, $week['actual'][array_search('2026-10-26', $week['dates'], true)]);
        $this->assertNull($week['actual'][array_search('2026-10-27', $week['dates'], true)]);
        $this->assertNotContains(888888, $result['history']['amounts']);
    }

    public function test_old_large_sale_is_preserved_without_entering_recent_observation_windows(): void
    {
        $daily = ['2026-07-11' => 5040000, '2026-10-20' => 100];
        $result = (new RevenueForecast)->forecast($daily, $this->today());
        $this->assertEquals([5040000, 100], $result['history']['amounts']);
        foreach ($result['periods'] as $period) {
            $this->assertEquals(100 * $period['days'] / $period['historical']['windowDays'], $period['total']);
            $this->assertTrue($period['forecastAvailable']);
        }
        $this->assertEquals(100, $result['periods']['quarter']['historical']['actualTotal']);
    }

    public function test_large_sale_remains_in_a_fully_observed_window_without_capping(): void
    {
        $daily = $this->completeDays(7, $this->today(), 100);
        $daily['2026-10-20'] = 5040000;
        $result = (new RevenueForecast)->forecast($daily, $this->today());
        $week = $result['periods']['7days'];
        $this->assertTrue($week['forecastAvailable']);
        $this->assertEquals(5040600, $week['historical']['actualTotal']);
        $this->assertEquals(5040600, $week['total']);
        $this->assertEquals(5040000, $week['actual'][array_search('2026-10-20', $week['dates'], true)]);
    }

    public function test_old_history_does_not_shift_recent_observation_window_backwards(): void
    {
        $result = (new RevenueForecast)->forecast(['2024-01-03' => 150], $this->today());
        $week = $result['periods']['7days'];
        $this->assertSame('2026-10-19', $week['historical']['start']);
        $this->assertSame(0, $week['historical']['recordedDays']);
        $this->assertNull($week['historical']['actualTotal']);
        $this->assertNull($week['total']);
        $this->assertCount(1, $result['history']['dates']);
    }

    #[DataProvider('dateRanges')]
    public function test_all_periods_follow_manila_calendar_boundaries(string $snapshot, string $weekStart,
        string $weekEnd, string $monthEnd, string $quarterStart, string $quarterEnd, int $quarterDays): void
    {
        $now = CarbonImmutable::parse($snapshot);
        $result = (new RevenueForecast)->forecast([], $now);
        $week = $result['periods']['7days'];
        $month = $result['periods']['30days'];
        $quarter = $result['periods']['quarter'];
        $this->assertSame($weekStart, $week['start']);
        $this->assertSame($weekEnd, $week['end']);
        $this->assertSame($weekStart, $month['start']);
        $this->assertSame($monthEnd, $month['end']);
        $this->assertSame($quarterStart, $quarter['start']);
        $this->assertSame($quarterEnd, $quarter['end']);
        $this->assertSame($quarterDays, $quarter['days']);
        $this->assertSame(90, $quarter['historical']['windowDays']);
        $this->assertNull($quarter['total']);
        $this->assertSame('Asia/Manila', $result['timezone']);
    }

    public static function dateRanges(): array
    {
        return [
            ['2026-10-26T12:00:00+08:00', '2026-10-27', '2026-11-02', '2026-11-25', '2027-01-01', '2027-03-31', 90],
            ['2026-10-26T04:00:00+00:00', '2026-10-27', '2026-11-02', '2026-11-25', '2027-01-01', '2027-03-31', 90],
            ['2026-12-31T23:00:00+08:00', '2027-01-01', '2027-01-07', '2027-01-30', '2027-01-01', '2027-03-31', 90],
            ['2028-02-28T12:00:00+08:00', '2028-02-29', '2028-03-06', '2028-03-29', '2028-04-01', '2028-06-30', 91],
            ['2027-04-30T12:00:00+08:00', '2027-05-01', '2027-05-07', '2027-05-30', '2027-07-01', '2027-09-30', 92],
        ];
    }

    public function test_complete_quarter_uses_its_exact_length_without_future_observations(): void
    {
        $daily = $this->completeDays(90, $this->today(), 25.50);
        $result = (new RevenueForecast)->forecast($daily, $this->today());
        $quarter = $result['periods']['quarter'];
        $this->assertTrue($quarter['forecastAvailable']);
        $this->assertEquals(2295, $quarter['total']);
        $this->assertSame('2027-01-01', $quarter['start']);
        $this->assertSame('2027-03-31', $quarter['end']);
        $this->assertNull($quarter['actual'][array_search('2026-11-01', $quarter['dates'], true)]);
        $this->assertNull($quarter['predicted'][array_search('2026-11-01', $quarter['dates'], true)]);
    }

    public function test_next_quarter_uses_previous_ninety_days_even_when_future_quarter_has_ninety_one_days(): void
    {
        $today = $this->today('2028-02-28');
        $result = (new RevenueForecast)->forecast($this->completeDays(90, $today, 10), $today);
        $quarter = $result['periods']['quarter'];
        $this->assertSame(90, $quarter['historical']['windowDays']);
        $this->assertSame(91, $quarter['days']);
        $this->assertSame('2027-11-30', $quarter['historical']['start']);
        $this->assertSame('2028-02-27', $quarter['historical']['end']);
        $this->assertEquals(900, $quarter['historical']['actualTotal']);
        $this->assertEquals(10, $quarter['historical']['averageDailyRevenue']);
        $this->assertEquals(910, $quarter['total']);
    }

    public function test_sparse_leap_year_quarter_uses_ninety_calendar_days_and_rounds_final_total(): void
    {
        $today = $this->today('2028-02-28');
        $result = (new RevenueForecast)->forecast(['2028-02-27' => 100.25], $today);
        $quarter = $result['periods']['quarter'];
        $this->assertTrue($quarter['forecastAvailable']);
        $this->assertSame(1, $quarter['historical']['recordedDays']);
        $this->assertSame(90, $quarter['historical']['windowDays']);
        $this->assertSame(91, $quarter['days']);
        $this->assertEqualsWithDelta(100.25 / 90, $quarter['historical']['averageDailyRevenue'], 0.00001);
        $this->assertEquals(101.36, $quarter['total']);
        $this->assertNull($quarter['actual'][array_search('2028-02-26', $quarter['dates'], true)]);
        $this->assertNull($quarter['predicted'][array_search('2028-03-15', $quarter['dates'], true)]);
    }

    public function test_ninety_two_day_quarter_projects_from_ninety_completed_days(): void
    {
        $today = $this->today('2027-04-30');
        $result = (new RevenueForecast)->forecast(['2027-04-29' => 100.25], $today);
        $quarter = $result['periods']['quarter'];
        $this->assertSame('2027-07-01', $quarter['start']);
        $this->assertSame('2027-09-30', $quarter['end']);
        $this->assertSame(90, $quarter['historical']['windowDays']);
        $this->assertSame(92, $quarter['days']);
        $this->assertEquals(102.48, $quarter['total']);
    }

    public function test_no_usable_revenue_withholds_numeric_forecast_even_with_zero_observations(): void
    {
        $result = (new RevenueForecast)->forecast(['2026-10-25' => 0], $this->today());
        foreach ($result['periods'] as $period) {
            $this->assertFalse($period['forecastAvailable']);
            $this->assertNull($period['total']);
            $this->assertEquals(0, $period['historical']['actualTotal']);
        }
    }

    public function test_large_recorded_transaction_remains_in_sparse_baseline_and_is_disclosed(): void
    {
        $result = (new RevenueForecast)->forecast(['2026-10-20' => 5_040_000], $this->today());
        $week = $result['periods']['7days'];
        $this->assertSame(1, $week['historical']['recordedDays']);
        $this->assertEquals(720000, $week['historical']['averageDailyRevenue']);
        $this->assertEquals(5040000, $week['total']);
        $this->assertNull($week['actual'][array_search('2026-10-21', $week['dates'], true)]);
        $this->assertStringContainsString('large transactions may strongly affect', $result['limitations']);
    }

    public function test_chart_buckets_keep_exact_recorded_totals_unknown_gaps_and_forecast_total(): void
    {
        $daily = ['2026-09-26' => 100.10, '2026-09-27' => 0,
            '2026-10-03' => 20.20, '2026-10-17' => 300.30, '2026-10-25' => 0.05];
        $result = (new RevenueForecast)->forecast($daily, $this->today());
        $month = $result['periods']['30days'];
        $chart = $month['chart'];
        $this->assertSame(7, $chart['bucketDays']);
        $this->assertSame([100.10, 20.20, null, 300.30, 0.05], array_slice($chart['actual'], 0, 5));
        $this->assertSame([2, 1, 0, 1, 1], array_column(array_slice($chart['buckets'], 0, 5), 'recordedDays'));
        $this->assertSame([7, 7, 7, 7, 2], array_column(array_slice($chart['buckets'], 0, 5), 'days'));
        $this->assertSame('2026-09-26', $chart['buckets'][0]['start']);
        $this->assertSame('2026-10-25', $chart['buckets'][4]['end']);
        $this->assertSame('gap', $chart['buckets'][5]['kind']);
        $this->assertSame('2026-10-26', $chart['buckets'][5]['start']);
        $this->assertSame('2026-10-27', $chart['buckets'][$chart['forecastStartIndex']]['start']);
        $this->assertSame('2026-11-25', $chart['buckets'][array_key_last($chart['buckets'])]['end']);
        $this->assertEquals(420.65, $month['total']);
        $this->assertEqualsWithDelta(420.65, array_sum(array_filter($chart['predicted'], static fn ($value) => $value !== null)), 0.00001);
        $this->assertSame(2, $chart['buckets'][array_key_last($chart['buckets'])]['days']);
    }

    public function test_daily_chart_excludes_todays_partial_sale_but_preserves_it_in_sales_history(): void
    {
        $result = (new RevenueForecast)->forecast(['2026-10-24' => 25.25,
            '2026-10-25' => 50.50, '2026-10-26' => 75.75], $this->today());
        $week = $result['periods']['7days'];
        $chart = $week['chart'];
        $this->assertSame(1, $chart['bucketDays']);
        $this->assertSame('2026-10-25', $week['chartHistory']['end']);
        $this->assertSame('2026-10-25', $chart['buckets'][$chart['historyEndIndex']]['end']);
        $this->assertSame('2026-10-27', $chart['buckets'][$chart['forecastStartIndex']]['start']);
        $this->assertSame('gap', $chart['buckets'][$chart['historyEndIndex'] + 1]['kind']);
        $this->assertEqualsWithDelta(75.75, array_sum(array_filter($chart['actual'], static fn ($value) => $value !== null)), 0.00001);
        $this->assertEqualsWithDelta(75.75, $result['history']['amounts'][array_search('2026-10-26', $result['history']['dates'], true)], 0.00001);
        $this->assertEqualsWithDelta(75.75, $week['total'], 0.00001);
    }

    public function test_quarter_chart_uses_biweekly_totals_and_keeps_intervening_months_blank(): void
    {
        $daily = ['2026-07-28' => 50, '2026-10-25' => 100];
        $quarter = (new RevenueForecast)->forecast($daily, $this->today())['periods']['quarter'];
        $chart = $quarter['chart'];
        $this->assertSame(14, $chart['bucketDays']);
        $this->assertEquals(150, array_sum(array_filter($chart['actual'], static fn ($value) => $value !== null)));
        $this->assertEquals(150, $quarter['total']);
        $this->assertSame('2026-07-28', $chart['buckets'][0]['start']);
        $this->assertSame('2026-10-25', $chart['buckets'][$chart['historyEndIndex']]['end']);
        $this->assertSame('2027-01-01', $chart['buckets'][$chart['forecastStartIndex']]['start']);
        $this->assertSame('2027-03-31', $chart['buckets'][array_key_last($chart['buckets'])]['end']);
        foreach (array_slice($chart['buckets'], $chart['historyEndIndex'] + 1,
            $chart['forecastStartIndex'] - $chart['historyEndIndex'] - 1) as $gap) {
            $this->assertSame('gap', $gap['kind']);
            $this->assertNull($gap['amount']);
        }
        $this->assertEquals(150, array_sum(array_filter($chart['predicted'], static fn ($value) => $value !== null)));
    }

    public function test_empty_unavailable_and_unsafe_inputs_fail_closed(): void
    {
        $service = new RevenueForecast;
        $this->assertSame('empty', $service->forecast([], $this->today())['status']);
        $this->assertSame('unavailable', $service->unavailable($this->today())['status']);
        foreach ([['2026-02-30' => 100], ['2026-10-25' => -1], ['2026-10-25' => INF],
            ['2026-10-25' => 1e13]] as $daily) {
            $result = $service->forecast($daily, $this->today());
            $this->assertSame('unavailable', $result['status']);
            $this->assertNull($result['periods']['30days']['total']);
            json_encode($result, JSON_THROW_ON_ERROR);
        }
    }
}
