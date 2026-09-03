<?php

namespace Tests\Unit\Support\Idex;

use App\Support\Idex\RebillLogStreakBuilder;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class RebillLogStreakBuilderTest extends TestCase
{
    private function event(string $msisdn, string $operatorId, string $status, float $price, string $time): array
    {
        return [
            'msisdn'     => $msisdn,
            'channelId'  => '200001',
            'operatorId' => $operatorId,
            'requestId'  => 'req-1',
            'status'     => $status,
            'price'      => $price,
            'time'       => Carbon::parse($time),
        ];
    }

    public function test_open_ended_success_streak_has_null_bound_date(): void
    {
        $events = [
            $this->event('9665', '42003', 'RSC-BL', 2.0, '2026-08-01 10:00:00'),
        ];

        $segments = RebillLogStreakBuilder::buildSegments($events);

        $this->assertCount(1, $segments);
        $this->assertSame('9665', $segments[0]['msisdn']);
        $this->assertSame(42003, $segments[0]['operatorId']);
        $this->assertSame('success', $segments[0]['outcome']);
        $this->assertSame(2.0, $segments[0]['amount']);
        $this->assertSame('2026-08-01 10:00:00', $segments[0]['eventTime']->toDateTimeString());
        $this->assertNull($segments[0]['boundDate']);
    }

    public function test_status_change_bounds_the_previous_segment(): void
    {
        $events = [
            $this->event('9665', '42003', 'RSC-BL', 2.0, '2026-08-01 10:00:00'),
            $this->event('9665', '42003', 'RFL-BL', 0.0, '2026-08-05 10:00:00'),
        ];

        $segments = RebillLogStreakBuilder::buildSegments($events);

        $this->assertCount(2, $segments);
        $this->assertSame('success', $segments[0]['outcome']);
        $this->assertSame('2026-08-05', $segments[0]['boundDate']);
        $this->assertSame('failure', $segments[1]['outcome']);
        $this->assertNull($segments[1]['boundDate']);
    }

    public function test_deactivation_bounds_but_does_not_emit_its_own_segment(): void
    {
        $events = [
            $this->event('9665', '42003', 'RSC-BL', 2.0, '2026-08-01 10:00:00'),
            $this->event('9665', '42003', 'BLD-SB', 0.0, '2026-08-10 10:00:00'),
        ];

        $segments = RebillLogStreakBuilder::buildSegments($events);

        $this->assertCount(1, $segments);
        $this->assertSame('success', $segments[0]['outcome']);
        $this->assertSame('2026-08-10', $segments[0]['boundDate']);
    }

    public function test_resubscribe_after_deactivation_starts_a_new_segment(): void
    {
        $events = [
            $this->event('9665', '42003', 'RSC-BL', 2.0, '2026-08-01 10:00:00'),
            $this->event('9665', '42003', 'BLD-SB', 0.0, '2026-08-10 10:00:00'),
            $this->event('9665', '42003', 'FSC-BL', 3.0, '2026-08-20 10:00:00'),
        ];

        $segments = RebillLogStreakBuilder::buildSegments($events);

        $this->assertCount(2, $segments);
        $this->assertSame('2026-08-10', $segments[0]['boundDate']);
        $this->assertSame('success', $segments[1]['outcome']);
        $this->assertSame(3.0, $segments[1]['amount']);
        $this->assertNull($segments[1]['boundDate']);
    }

    public function test_first_bill_failed_alone_seeds_no_segment(): void
    {
        $events = [
            $this->event('9665', '42003', 'FFL-BL', 0.0, '2026-08-01 10:00:00'),
        ];

        $segments = RebillLogStreakBuilder::buildSegments($events);

        $this->assertCount(0, $segments);
    }

    public function test_first_bill_failed_then_success_only_segments_the_success(): void
    {
        $events = [
            $this->event('9665', '42003', 'FFL-BL', 0.0, '2026-08-01 10:00:00'),
            $this->event('9665', '42003', 'FSC-BL', 2.0, '2026-08-03 10:00:00'),
        ];

        $segments = RebillLogStreakBuilder::buildSegments($events);

        $this->assertCount(1, $segments);
        $this->assertSame('success', $segments[0]['outcome']);
        $this->assertSame('2026-08-03 10:00:00', $segments[0]['eventTime']->toDateTimeString());
    }

    public function test_virgin_rcs_bl_is_normalized_to_success(): void
    {
        $events = [
            $this->event('9665', '42005', 'RCS-BL', 2.0, '2026-08-01 10:00:00'),
        ];

        $segments = RebillLogStreakBuilder::buildSegments($events);

        $this->assertCount(1, $segments);
        $this->assertSame('success', $segments[0]['outcome']);
    }

    public function test_activation_events_are_ignored(): void
    {
        $events = [
            $this->event('9665', '42003', 'ACT-SB', 0.0, '2026-08-01 09:00:00'),
            $this->event('9665', '42003', 'RSC-BL', 2.0, '2026-08-01 10:00:00'),
        ];

        $segments = RebillLogStreakBuilder::buildSegments($events);

        $this->assertCount(1, $segments);
    }

    public function test_stc_operator_events_are_excluded(): void
    {
        $events = [
            $this->event('9665', '42001', 'RSC-BL', 2.0, '2026-08-01 10:00:00'),
        ];

        $segments = RebillLogStreakBuilder::buildSegments($events);

        $this->assertCount(0, $segments);
    }

    public function test_different_msisdn_or_operator_are_independent_groups(): void
    {
        $events = [
            $this->event('9665', '42003', 'RSC-BL', 2.0, '2026-08-01 10:00:00'),
            $this->event('9666', '42003', 'RFL-BL', 0.0, '2026-08-01 11:00:00'),
            $this->event('9665', '42004', 'RSC-BL', 1.0, '2026-08-01 12:00:00'),
        ];

        $segments = RebillLogStreakBuilder::buildSegments($events);

        $this->assertCount(3, $segments);
    }

    public function test_virgin_first_bill_alone_seeds_no_segment(): void
    {
        // Virgin's subscribe/query is broken (always empty), so there is no live liveness
        // backstop to ever cut off synthesis for this operator — an unconfirmed first bill (no
        // subsequent webhook of any kind) must not seed an open-ended segment to today, the same
        // failure mode already fixed for FFL-BL.
        $events = [
            $this->event('9665', '42005', 'FSC-BL', 1.0, '2026-08-01 10:00:00'),
        ];

        $segments = RebillLogStreakBuilder::buildSegments($events);

        $this->assertCount(0, $segments);
    }

    public function test_virgin_first_bill_confirmed_by_later_renewal_segments_both(): void
    {
        // A subsequent real webhook (of either outcome) confirms the billing relationship, so the
        // first-bill segment is legitimate — it's bounded by the confirmation, not open-ended.
        $events = [
            $this->event('9665', '42005', 'FSC-BL', 1.0, '2026-08-01 10:00:00'),
            $this->event('9665', '42005', 'RSC-BL', 2.0, '2026-08-10 10:00:00'),
        ];

        $segments = RebillLogStreakBuilder::buildSegments($events);

        $this->assertCount(2, $segments);
        $this->assertSame('success', $segments[0]['outcome']);
        $this->assertSame('2026-08-10', $segments[0]['boundDate']);
        $this->assertSame('success', $segments[1]['outcome']);
        $this->assertNull($segments[1]['boundDate']);
    }

    public function test_non_virgin_first_bill_alone_still_seeds_an_open_ended_segment(): void
    {
        // The Virgin exclusion above is operator-specific — every other operator's daily
        // continuation has a live subscribe/query backstop (via ContinueIdexRebills) that will
        // eventually cut off synthesis once IDEX confirms the subscription is no longer active, so
        // an unconfirmed first bill is still a legitimate open-ended seed for them.
        $events = [
            $this->event('9665', '42003', 'FSC-BL', 1.0, '2026-08-01 10:00:00'),
        ];

        $segments = RebillLogStreakBuilder::buildSegments($events);

        $this->assertCount(1, $segments);
        $this->assertSame('success', $segments[0]['outcome']);
        $this->assertNull($segments[0]['boundDate']);
    }

    public function test_events_are_processed_in_time_order_regardless_of_input_order(): void
    {
        $events = [
            $this->event('9665', '42003', 'RFL-BL', 0.0, '2026-08-05 10:00:00'),
            $this->event('9665', '42003', 'RSC-BL', 2.0, '2026-08-01 10:00:00'),
        ];

        $segments = RebillLogStreakBuilder::buildSegments($events);

        $this->assertCount(2, $segments);
        $this->assertSame('success', $segments[0]['outcome']);
        $this->assertSame('2026-08-05', $segments[0]['boundDate']);
        $this->assertSame('failure', $segments[1]['outcome']);
    }
}
