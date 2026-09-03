<?php

namespace App\Repositories\Interfaces;

interface Rebill2RepositoryInterface
{
    public function existsForSessionAndDate(string $sessionId, string $date): bool;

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
    ): int;
}
