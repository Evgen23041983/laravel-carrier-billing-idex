<?php

namespace App\Support\Idex;

use Carbon\CarbonImmutable;

class RebillGapCalculator
{
    /**
     * Returns the calendar dates that should get a synthetic RSC-BL rebill row:
     * every day strictly after $lastKnownDate up to and including $lastRenewalDate,
     * capped by $unsubscribedDate (if set) and never later than $today.
     *
     * @return CarbonImmutable[]
     */
    public static function missingDates(
        CarbonImmutable $lastKnownDate,
        CarbonImmutable $lastRenewalDate,
        ?CarbonImmutable $unsubscribedDate,
        CarbonImmutable $today
    ): array {
        $lastKnownDate = $lastKnownDate->startOfDay();
        $end = $lastRenewalDate->startOfDay();
        $today = $today->startOfDay();

        if ($unsubscribedDate !== null) {
            $end = $end->min($unsubscribedDate->startOfDay());
        }
        $end = $end->min($today);

        if ($end->lessThanOrEqualTo($lastKnownDate)) {
            return [];
        }

        $dates = [];
        $cursor = $lastKnownDate->addDay();
        while ($cursor->lessThanOrEqualTo($end)) {
            $dates[] = $cursor;
            $cursor = $cursor->addDay();
        }

        return $dates;
    }
}
