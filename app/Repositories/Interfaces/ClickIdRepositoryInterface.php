<?php

namespace App\Repositories\Interfaces;

interface ClickIdRepositoryInterface
{
    /**
     * @param $core_click_id
     * @param $binom_click_id
     * @param $aff_click_id
     * @param $affiliate_id
     * @param $pid
     * @param $source_id
     * @param $company_id
     * @param $sub1
     * @param $sub2
     * @param $sub3
     * @param $sub4
     * @param $sub5
     * @param null $os
     * @param null $idUserAgent
     * @return mixed
     */
    public function createClickIdLog($core_click_id, $binom_click_id, $aff_click_id, $affiliate_id, $pid, $source_id, $company_id, $sub1, $sub2, $sub3, $sub4, $sub5, $os = null, $idUserAgent=null): mixed;

    public function getClickIdLog($coreClickId);

    /**
     * @param $rate
     * @param $lidId
     * @param $disablePostback
     * @return int
     */
    public function updateClickIdsRate($rate, $lidId, $disablePostback): int;

    /**
     * @param $coreClickId
     * @return mixed
     */
    public function getClickIdFromLog($coreClickId): mixed;

    /**
     * @param $coreClickId
     * @return mixed
     */
    public function getClickData($coreClickId): mixed;

    /**
     * @param $pubId
     * @return array|null
     */
    public function getFakeClickId($pubId, $serviceName): ?array;

    /**
     * @param $pubId
     * @return array|null
     */
    public function getFakeClickIdPartner($pubId): ?array;

    /**
     * @param $countDays
     * @return void
     */
    public function insertClickLogTemp($countDays): void;

    /**
     * @param $countDays
     * @return void
     */
    public function deleteClickLog($countDays): void;

    public function updateClickButton($clickid):void;

    public function updateClickButtonApi($clickid):void;

    public function checkPostBackByClickId($coreClickId):string;

    public function loadResClickIdLog($dateStart, $dateEnd);

    public function updateOsClickId($clickIdId, $os): int;

    /**
     * @param string $coreClickId
     * @param string $binomClickId
     * @param string $partnerClickId
     * @return bool
     */
    public function getDoubleConversion(string $coreClickId, string $binomClickId, string $partnerClickId): bool;
    public function createClickIdLogTemp($core_click_id, $binom_click_id, $aff_click_id, $affiliate_id, $pid, $source_id, $company_id, $sub1, $sub2, $sub3, $sub4, $sub5, $os = null, $idUserAgent=null): int;
    public function createClickIdAPI($data): int;
    public function createClickIdAPITemp($data): int;
    public function createClickId($core_click_id, $binom_click_id, $partner_click_id, $partner_id, $pub_id, $source_id, $company_id, $come_in_time, $registerTime, $sub1, $sub2, $sub3, $sub4, $sub5, $sub6, $isApi, string $os, $idUserAgent=null): int;
    public function createClickIdSub($core_click_id, $binom_click_id, $partner_click_id, $partner_id, $pub_id, $source_id, $company_id, $come_in_time, $registerTime, $sub1, $sub2, $sub3, $sub4, $sub5, $sub6, $isApi, $os, $idUserAgent=null): int;
    public function updateClickIdsRateSub($rate, $lidId, $disablePostback): int;
    public function loadResClickIdLogNew($dateStart, $dateEnd);
    public function loadResClickIdLogOld($dateStart, $dateEnd);
    public function getCountInputMsisdn($hoursAgo, $msisdn);
    public function createHlrTable($data): int;
    public function loadHLRData($data);
}
