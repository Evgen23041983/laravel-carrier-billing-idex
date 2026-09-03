<?php

namespace App\Support\Idex;

use Carbon\CarbonImmutable;

class RebillLogStreakBuilder
{
    private const OUTCOME_SUCCESS = 'success';
    private const OUTCOME_FAILURE = 'failure';

    private const SUCCESS_STATUSES = ['RSC-BL', 'FSC-BL', 'FSC-SB'];
    private const FAILURE_STATUSES = ['RFL-BL'];
    private const FIRST_BILL_STATUSES = ['FSC-BL', 'FSC-SB'];
    // Virgin (Evina channel 200002) — subscribe/query is broken for this channel (always empty,
    // even for confirmed-active subscribers — see ContinueIdexRebills::OPERATOR_CODE_VIRGIN), so
    // there is no live liveness backstop to ever cut off a runaway synthesis for this operator.
    // A first bill (FSC-BL/FSC-SB) with no subsequent webhook at all — success, failure, or an
    // explicit stop — never confirmed an ongoing billing relationship, so it must not seed an
    // open-ended segment continuing all the way to today (see the FFL-BL note below for the same
    // failure mode already found and fixed for a different status).
    private const OPERATOR_CODE_VIRGIN = 42005;
    // FFL-BL (first bill failed) is deliberately not a segment seed, matching the existing
    // production convention in getRenewalStreakSubscriptionsWithServiceData (which only seeds a
    // continuation streak from a *successful* first bill). A failed first bill never confirmed an
    // ongoing billing relationship, so — unlike a failed renewal on an already-active subscription
    // — nothing here justifies assuming IDEX keeps silently retrying it every day. Verified against
    // the aggregator's own daily "Hits" report: treating FFL-BL as a failure seed inflated rebills2
    // ~7x above real activity (nearly the entire Mobily subscriber base got synthesized as a
    // permanent, unresolved failure streak). Treated the same as ACT-SB: ignored entirely.
    private const STOP_STATUS = 'BLD-SB';
    private const EXCLUDED_OPERATOR_CODES = [42001]; // STC — see design doc

    /**
     * @param array<int, array{msisdn:string, channelId:string, operatorId:string, requestId:string, status:string, price:float, time:\Carbon\Carbon}> $events
     * @param bool $includeStc Include STC (operator code 42001) in synthesis. Defaults to excluded —
     *     see the class-level note on EXCLUDED_OPERATOR_CODES for why. Opt in explicitly per run.
     * @return array<int, array{msisdn:string, operatorId:int, outcome:string, amount:float, eventTime:CarbonImmutable, boundDate:?string}>
     */
    public static function buildSegments(array $events, bool $includeStc = false): array
    {
        $groups = [];
        foreach ($events as $event) {
            $status = $event['status'] === 'RCS-BL' ? 'RSC-BL' : $event['status'];
            $operatorId = (int) $event['operatorId'];

            if ($status === 'ACT-SB'
                || (!$includeStc && in_array($operatorId, self::EXCLUDED_OPERATOR_CODES, true))
            ) {
                continue;
            }
            if (!in_array($status, self::SUCCESS_STATUSES, true)
                && !in_array($status, self::FAILURE_STATUSES, true)
                && $status !== self::STOP_STATUS
            ) {
                continue;
            }

            $key = $event['msisdn'] . '|' . $operatorId;
            $groups[$key][] = [
                'msisdn'     => $event['msisdn'],
                'operatorId' => $operatorId,
                'status'     => $status,
                'price'      => (float) $event['price'],
                'time'       => CarbonImmutable::instance($event['time']),
            ];
        }

        $segments = [];
        foreach ($groups as $group) {
            usort($group, fn ($a, $b) => $a['time']->timestamp <=> $b['time']->timestamp);

            foreach ($group as $index => $current) {
                if ($current['status'] === self::STOP_STATUS) {
                    continue;
                }

                $next = $group[$index + 1] ?? null;

                if ($current['operatorId'] === self::OPERATOR_CODE_VIRGIN
                    && in_array($current['status'], self::FIRST_BILL_STATUSES, true)
                    && $next === null
                ) {
                    continue;
                }

                $outcome = in_array($current['status'], self::SUCCESS_STATUSES, true)
                    ? self::OUTCOME_SUCCESS
                    : self::OUTCOME_FAILURE;

                $segments[] = [
                    'msisdn'     => $current['msisdn'],
                    'operatorId' => $current['operatorId'],
                    'outcome'    => $outcome,
                    'amount'     => $current['price'],
                    'eventTime'  => $current['time'],
                    'boundDate'  => $next !== null ? $next['time']->toDateString() : null,
                ];
            }
        }

        return $segments;
    }
}
