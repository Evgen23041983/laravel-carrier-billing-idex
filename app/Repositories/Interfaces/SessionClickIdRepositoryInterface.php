<?php

namespace App\Repositories\Interfaces;

interface SessionClickIdRepositoryInterface
{
    public function createSessionClickId($sessionId, $description, $click_id, $msisdn, $user_ip, $operator, $status, $service, $advertId = null): int;
    public function getCorClickId($sessionId): ?string;
    public function getCorClickIdData($msisdn);
    public function getSessionIdByMsisdn($msisdn): mixed;
    public function getMsisdnBySessionId($sessionId);
    public function updatePin($pin, $msisdn, $description,  $disable_postback): int;
}
