<?php

namespace App\Repositories\Interfaces;

interface DeliveryChargeSMSRepositoryInterface
{

    /**
     * @param $serviceId
     * @param $commandId
     * @param $messageId
     * @param $sessionId
     * @param $msisdn
     * @param $content
     * @param $operatorId
     * @param $operatorTypeId,
     * @param $userFlagId
     * @param $time
     */
    public function createDeliveryChargeSmsOt($serviceId, $commandId, $messageId, $sessionId, $msisdn, $content,  $operatorId, $userFlagId, $time);

    /**
     * @param $msIsDn
     * @return array
     */
    public function getForAdmin($msIsDn): array;
    /**
     * @param $msIsDn
     * @return array
     */
    public function getForAdminClickId($msIsDn): array;
    /**
     * @param $binomId
     * @return array
     */
    public function getForAdminClickIdBinomId($binomId): array;
    /**
     * @param $msIsDn
     * @return array
     */
    public function getForAdminOt($msIsDn): array;
    /**
     * @param $msIsDn
     * @return array
     */
    public function getForAdminClickIdOt($msIsDn): array;

    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadAllSmsSubscribeCSV($dateStart, $dateEnd): array;
    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadAllSmsSubscribeCsvOt($dateStart, $dateEnd): array;
    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadAllSmsSubscribeCsvOtOld($dateStart, $dateEnd): array;
    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadAllSmsSubscribeCSVClickIdNullOt($dateStart, $dateEnd) : array;

    /**
     * @param $dateStart
     * @param $dateEnd
     * @return array
     */
    public function loadAllSmsSubscribeCSVClickIdNull($dateStart, $dateEnd): array;
    /**
     * @param $sessionId
     * @return int
     */
    public function updateIsUnsubscribed($sessionId);

    /**
     * @param $sessionId
     * @return int
     */
    public function updateCharge($sessionId);

    /**
     * @param $number
     * @param $businessNumber
     * @param $keyword
     * @return mixed
     */
    public function checkSubscriptionNumber($number, $businessNumber, $keyword): mixed;
    /**
     * @param $sessionId
     * @param $clickIdId
     * @return int
     */
    public function updateIdClickId($sessionId, $idClickId): int;

    /**
     * @param $sessionId
     * @return mixed
     */
    public function getClickIdData($sessionId): mixed;

    /**
     * Данные для новой админской статистики (/rawAdminNew)
     */
    public function loadAllSmsSubscribeAdminSbsNew($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by, $operatorCode): array;

    public function loadAllClickIdSbsNew($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array;

    public function loadAllInputsSbs($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by, $operatorCode): array;

    /**
     * @return array<int, array{
     *     id: int, msisdn: string, session_id: string, id_operator_code: int, id_click_id: ?int,
     *     subscription_time: string, unsubscription_time: ?string,
     *     channel_id: string, username: string, password: string, service_name: string
     * }>
     */
    public function getSubscribedSinceWithServiceData(string $sinceDate): array;

    /**
     * @param int $rscBlStatusId The message_statuses.id row for the 'RSC-BL' status.
     * @param int $rflBlStatusId The message_statuses.id row for the 'RFL-BL' status.
     * @param int[] $firstBillStatusIds The message_statuses.id rows for 'FSC-BL' and 'FSC-SB' —
     *                           a confirmed first bill with no RSC-BL/RFL-BL yet seeds an RSC-BL streak.
     *                           All ids resolved by the caller (e.g. via
     *                           MessageStatusRepositoryInterface::getOrCreateMessageStatus()) since
     *                           they are per-database and must not be hardcoded here.
     * @return array<int, array{
     *     msisdn: string, session_id: string, service_name: string,
     *     last_amount: string, target_status_id: int
     * }>
     */
    public function getRenewalStreakSubscriptionsWithServiceData(int $rscBlStatusId, int $rflBlStatusId, array $firstBillStatusIds, ?string $targetDate = null, ?int $operatorCode = null): array;

    /**
     * The subscription session for $msisdn under $operatorId that was already active at
     * $atTime (latest subscription_time not after it) — used to attribute a historical
     * webhook log entry to the correct session when backfilling missed rebills.
     */
    public function findSessionIdForOperatorAtTime(string $msisdn, int $operatorId, string $atTime): ?string;
    public function createDeliveryChargeSms($serviceId, $comandId, $message_id, $sessionId, $msisdn, $alias, $content, $contentStop, $operatorCodeId, $userFlagId, $event_date): int;
    public function createTrialDeliveryChargeSms($serviceId, $comandId, $sessionId, $msisdn, $operatorCodeId): int;
    public function loadAllSmsSubscribeCsvNullOtOld($dateStart, $dateEnd): array;
    public function checkMsisdn(string $msisdn): mixed;
    public function getSubscribedByNumber($msisdn): mixed;
    public function checkMsisdnSub(string $msisdn): mixed;
    public function checkMsisdnUnsub($msisdn): mixed;
    public function checkMsisdnIsSub($msisdn): mixed;
    public function checkMsisdnSubscribe(string $msisdn, string $service): mixed;
    public function getSubscribedByNumberSub($msisdn): mixed;
    public function getSessionId($msisdn);
    public function updateIsUnsubscribedTest($sessionId, $event_date): int;
    public function updateIsUnsubscribedMsisdn($msisdn): int;
    public function getSubscribedByNumberService($msisdn, $serviceId): mixed;
    public function getSUbBySession($sessionId): mixed;
    public function getKeywordBySession($sessionId): mixed;
    public function updateIdClickIdSub($sessionId, $clickIdId): int;
    public function loadOTResDeliveryChargeSMS($dateStart, $dateEnd): array;
    public function loadOTResClickIds($dateStart, $dateEnd): array;
    public function loadOTResUniqueIds($dateStart, $dateEnd): array;
    public function loadAllSmsSubscribeAdmin($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array;
    public function loadAllSmsSubscribeAdminBinom($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array;
    public function loadAllSmsSubscribeAdminClickIdNull($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array;
    public function loadAllClickId($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array;
    public function loadAllClickIdOld($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array;
    public function subscribedCount($msisdn): mixed;
    public function loadOTResDeliveryChargeSMSOld($dateStart, $dateEnd): array;
    public function loadOTResClickIdsOld($dateStart, $dateEnd): array;
    public function getForAdminClickIdOtOld($msIsDn): array;
    public function loadAllSmsSubscribeAdminOld($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array;
    public function loadAllSmsSubscribeAdminClickIdNullOld($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array;
    public function loadAllSmsSubscribeAdminBinomOld($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array;
    public function loadAllOneTimeSmsSubscribeCSVOld($dateStart, $dateEnd): array;
    public function checkLastSmsSend($timeBefore);
    public function updateDay($sessionId, $lastSendDaySms): int;
    public function loadAllSubscribeSmsSubscribeCSV($dateStart, $dateEnd): array;
    public function loadAllSubscribeSmsSubscribeCSVOld($dateStart, $dateEnd): array;
    public function loadAllSmsSubscribeAdminSbsOld($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array;
    public function loadAllSmsSubscribeAdminSbsOldUnsub($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array;
    public function loadAllSmsSubscribeAdminSbs($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by, $operatorCode): array;
    public function loadAllSmsSubscribeAdminClickIdNullSub($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by, $operatorCode): array;
    public function loadAllSmsSubscribeAdminClickIdNullSubOld($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array;
    public function loadAllSmsSubscribeAdminClickIdNullSubOldUnsub($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array;
    public function loadAllSmsSubscribeAdminBinomSbs($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by, $operatorCode): array;
    public function loadAllSmsSubscribeAdminBinomSbsOld($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array;
    public function loadAllSmsSubscribeAdminBinomSbsOldUnsub($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array;
    public function loadAllClickIdSbs($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array;
    public function loadAllClickIdSbsOld($dateStart, $dateEnd, $partnerId, $pubId, $companyId, $group_by): array;
    public function getSUbBySessionService($sessionId): mixed;
    public function getRawSubscriptionDataNew($data): array;
    public function getReportDataSubscription($start, $end, $filters = []);
    public function getReportDataSubscriptionWithRebills(mixed $start, mixed $end, array $filters): array;
}
