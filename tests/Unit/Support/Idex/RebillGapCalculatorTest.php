<?php

namespace Tests\Unit\Support\Idex;

use App\Support\Idex\RebillGapCalculator;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class RebillGapCalculatorTest extends TestCase
{
    public function test_returns_empty_when_last_renewal_is_not_after_last_known(): void
    {
        $lastKnown = CarbonImmutable::parse('2026-08-05 10:00:00');
        $lastRenewal = CarbonImmutable::parse('2026-08-05 22:00:00');
        $today = CarbonImmutable::parse('2026-08-13');

        $result = RebillGapCalculator::missingDates($lastKnown, $lastRenewal, null, $today);

        $this->assertSame([], $result);
    }

    public function test_returns_single_day_for_one_day_gap(): void
    {
        $lastKnown = CarbonImmutable::parse('2026-08-05 10:00:00');
        $lastRenewal = CarbonImmutable::parse('2026-08-06 10:00:00');
        $today = CarbonImmutable::parse('2026-08-13');

        $result = RebillGapCalculator::missingDates($lastKnown, $lastRenewal, null, $today);

        $this->assertCount(1, $result);
        $this->assertSame('2026-08-06', $result[0]->toDateString());
    }

    public function test_fills_every_missed_day_in_a_multi_day_gap(): void
    {
        $lastKnown = CarbonImmutable::parse('2026-08-01 02:39:00');
        $lastRenewal = CarbonImmutable::parse('2026-08-04 02:36:00');
        $today = CarbonImmutable::parse('2026-08-13');

        $result = RebillGapCalculator::missingDates($lastKnown, $lastRenewal, null, $today);

        $this->assertSame(['2026-08-02', '2026-08-03', '2026-08-04'], array_map(
            fn (CarbonImmutable $date) => $date->toDateString(),
            $result,
        ));
    }

    public function test_caps_fill_range_at_unsubscribe_date(): void
    {
        $lastKnown = CarbonImmutable::parse('2026-08-01 00:00:00');
        $lastRenewal = CarbonImmutable::parse('2026-08-10 00:00:00');
        $unsubscribed = CarbonImmutable::parse('2026-08-03 15:00:00');
        $today = CarbonImmutable::parse('2026-08-13');

        $result = RebillGapCalculator::missingDates($lastKnown, $lastRenewal, $unsubscribed, $today);

        $this->assertSame(['2026-08-02', '2026-08-03'], array_map(
            fn (CarbonImmutable $date) => $date->toDateString(),
            $result,
        ));
    }

    public function test_caps_fill_range_at_today(): void
    {
        $lastKnown = CarbonImmutable::parse('2026-08-10 00:00:00');
        $lastRenewal = CarbonImmutable::parse('2026-08-20 00:00:00');
        $today = CarbonImmutable::parse('2026-08-13 09:00:00');

        $result = RebillGapCalculator::missingDates($lastKnown, $lastRenewal, null, $today);

        $this->assertSame(['2026-08-11', '2026-08-12', '2026-08-13'], array_map(
            fn (CarbonImmutable $date) => $date->toDateString(),
            $result,
        ));
    }

    public function test_returns_empty_when_unsubscribed_before_last_known(): void
    {
        $lastKnown = CarbonImmutable::parse('2026-08-05 00:00:00');
        $lastRenewal = CarbonImmutable::parse('2026-08-10 00:00:00');
        $unsubscribed = CarbonImmutable::parse('2026-08-02 00:00:00');
        $today = CarbonImmutable::parse('2026-08-13');

        $result = RebillGapCalculator::missingDates($lastKnown, $lastRenewal, $unsubscribed, $today);

        $this->assertSame([], $result);
    }
}
