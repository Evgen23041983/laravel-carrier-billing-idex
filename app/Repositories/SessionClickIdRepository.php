<?php

namespace App\Repositories;

use App\Repositories\Interfaces\SessionClickIdRepositoryInterface;
use Illuminate\Support\Facades\DB;

class SessionClickIdRepository implements SessionClickIdRepositoryInterface
{

    public function createSessionClickId($sessionId, $description, $click_id, $msisdn, $user_ip, $operator, $status, $service, $advertId = null): int
    {
        return DB::table('session_click_ids')->insert([
            'session_id'  => $sessionId,
            'description' => $description,
            'advert_id'   => $advertId,
            'click_id'    => $click_id,
            'msisdn'     => $msisdn,
            'user_ip'    => $user_ip,
            'operator'   => $operator,
            'status'     => $status,
            'service'    => $service,
            'time'       => date("Y-m-d H:i:s"),
        ]);
    }

    /**
     * @param $sessionId
     * @return string|null
     */
    public function getCorClickId($sessionId): ?string
    {
        return DB::table('session_click_ids')
            ->where('session_id', '=', $sessionId)
            ->latest('time')
            ->value('click_id');
    }

    public function getCorClickIdData($msisdn)
    {
        return DB::table('session_click_ids')
            ->where('msisdn', '=', $msisdn)
            ->latest('id')
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->first();
    }

    /**
     * @param $msisdn
     * @return mixed
     */
    public function getSessionIdByMsisdn($msisdn): mixed
    {
        return DB::table('session_click_ids')
            ->where('msisdn', '=', $msisdn)
            ->get()
            ->map(function ($item) {
                return json_decode(json_encode($item), true);
            })
            ->last();
    }

    public function getMsisdnBySessionId($sessionId)
    {
        return DB::table('session_click_ids')
            ->select('msisdn')
            ->where('session_id', '=', $sessionId )
            ->value('msisdn');
    }

    public function updatePin($pin, $msisdn, $description,  $disable_postback ): int
    {
        return DB::table('session_click_ids')
            ->where('session_click_ids.msisdn', '=', $msisdn)
            ->orderBy('id', 'DESC')
            ->limit(1)
            ->update([
                'session_click_ids.pin' => $pin,
                'session_click_ids.description_pin' => $description,
                'session_click_ids.disable_postback' => $disable_postback
            ]);
    }
}
