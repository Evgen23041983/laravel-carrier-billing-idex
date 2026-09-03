<?php

namespace App\Repositories;

use App\Repositories\Interfaces\Rebill2RepositoryInterface;
use Illuminate\Support\Facades\DB;

class Rebill2Repository implements Rebill2RepositoryInterface
{
    public function existsForSessionAndDate(string $sessionId, string $date): bool
    {
        return DB::table('rebills2')
            ->where('session_id', $sessionId)
            ->whereDate('rebill_time', $date)
            ->exists();
    }

    public function createRebill(
        string $msisdn,
        string $sessionId,
        int $messageStatusId,
        float $amount,
        string $rebillTime,
        ?int $operatorCodeId,
        ?int $clickIdId,
        bool $isFirst,
        ?string $messageId = null
    ): int {
        return DB::table('rebills2')->insertGetId([
            'msisdn'            => $msisdn,
            'message_id'        => $messageId,
            'session_id'        => $sessionId,
            'id_message_status' => $messageStatusId,
            'amount'            => $amount,
            'rebill_time'       => $rebillTime,
            'id_operator_code'  => $operatorCodeId,
            'id_click_id'       => $clickIdId,
            'is_first'          => $isFirst,
        ]);
    }
}
