<?php

namespace App\Repositories\Interfaces;

interface RebillRepositoryInterface
{
    /**
     * @param $data
     * @return array
     */
    public function getRebilAdmin($data): array;

    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function getRebillDate($dateStart, $dateEnd): array;

    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function getRebillDateService($dateStart, $dateEnd): array;

    public function getLastRebillTime(string $sessionId): ?string;

    public function existsForSessionDateAndStatus(string $sessionId, string $date, int $statusId): bool;

    /**
     * Like createRebill(), but also stamps id_operator_code — used when backfilling
     * historical rebills from notification logs, where the operator is already known
     * and doesn't need to be left for a later join to resolve.
     */
    public function createHistoricalRebill(
        $msisdn,
        $messageId,
        $sessionId,
        $messageStatusId,
        $amount,
        $time,
        int $operatorId,
        ?int $clickIdId = null,
        bool $isFirst = false,
    ): int;
    public function createRebill($msisdn, $messageId, $sessionId, $messageStatusId, $amount, $time, ?int $operatorId = null): int;
    public function getRebillDateForAdmin($dateStart, $dateEnd): array;
    public function getRebillDateForAdminOld($dateStart, $dateEnd): array;
    public function getRebillId(string $sessionId, string $messageId): int|null;
    public function updateStatusRebill($rebillId, $messageStatusesId): bool;
    public function loadAllRebillCSV($dateStart, $dateEnd): array;
    public function loadAllRebillCSVOld($dateStart, $dateEnd): array;
    public function getRawRebillDataNew($data): array;
}
