<?php

namespace App\Services\sub;

use App\Repositories\Interfaces\{
    ClickIdRepositoryInterface,
    DeliveryChargeSMSRepositoryInterface,
    DeliveryMessageSMSRepositoryInterface,
    MessageStatusRepositoryInterface,
    OperatorRepositoryInterface,
    RebillRepositoryInterface,
    ServiceRepositoryInterface,
    SessionClickIdRepositoryInterface,
    UserFlagRepositoryInterface
};
use App\Services\Interfaces\sub_interfaces\ReportServiceInterface;
use App\Services\MainService;
use Illuminate\Support\Facades\Http;

class ReportService extends MainService implements ReportServiceInterface
{
    /**
     * Статусы нотификаций IDEX, которые мы обрабатываем.
     * FSC-SB в документации не описан, но приходит по факту — первое списание при подписке.
     */
    private const IDEX_STATUSES = ['ACT-SB', 'BLD-SB', 'FFL-BL', 'FSC-BL', 'FSC-SB', 'RFL-BL', 'RSC-BL'];

    public function __construct(
        private ServiceRepositoryInterface $serviceRepository,
        private DeliveryChargeSMSRepositoryInterface $deliveryChargeSMSRepository,
        private SessionClickIdRepositoryInterface $sessionClickIdRepository,
        private MessageStatusRepositoryInterface $messageStatusRepository,
        private OperatorRepositoryInterface $operatorRepository,
        private DeliveryMessageSMSRepositoryInterface $deliveryMessageSMSRepository,
        private RebillRepositoryInterface $rebillRepository,
        private ClickIdRepositoryInterface $clickIdRepository,
        private UserFlagRepositoryInterface $userFlagRepository,
    ) {
        parent::__construct();
    }

    public function idexCallback($request): string
    {
        $this->saveLog('input', 'notification', $request->all());

        $msisdn     = $request->input('MSISDN');
        $msisdnAlias= $request->input('MSISDNAlias');
        $status     = $request->input('Status');
        // Virgin channels send RCS-BL instead of the documented RSC-BL for a successful
        // renewal — normalize so it gets the same message_status id and handling as RSC-BL
        // (was previously silently dropped as an unknown status, since 2026-08-06).
        if ($status === 'RCS-BL') {
            $status = 'RSC-BL';
        }
        $channelId  = $request->input('ChannelID');
        $operatorId = $request->input('OperatorID');
        $requestId  = $request->input('RequestID');
        $price      = (float) $request->input('Price', 0);
        $isTry      = filter_var($request->input('isTry', false), FILTER_VALIDATE_BOOLEAN);

        if (!$msisdn || !$status) {
            return 'OK';
        }

        if (!in_array($status, self::IDEX_STATUSES, true)) {
            $this->saveLog('Unknown IDEX status: ' . $status, 'notification', json_encode($request->all()));

            return 'OK';
        }

        // IDEX reports the aggregator channel; services are keyed by short code
        // (config/idex.php → channel_to_sc). Unknown channels are acknowledged and skipped.
        $serviceCode = config('idex.channel_to_sc.' . $channelId);
        if (!$serviceCode) {
            $this->saveLog('Unmapped IDEX channel: ' . $channelId, 'notification', json_encode($request->all()));

            return 'OK';
        }

        $coreClickId = $this->sessionClickIdRepository->getCorClickIdData($msisdn);
        $serviceData =  $this->serviceRepository->getServiceDataByServiceCode($serviceCode);
        $operatorData = $this->operatorRepository->getOperatorIdByCode($operatorId);
        $statusId = $this->messageStatusRepository->getOrCreateMessageStatus($status);

        switch ($status) {
            case 'ACT-SB':
//                if ($this->isAlreadySubscribed($msisdn, $channelId, $serviceData)) {
//                    $this->saveLog('ACT-SB skipped — already subscribed', 'notification', ['msisdn' => $msisdn, 'channelId' => $channelId]);
//                    break;
//                }
                $this->handleIdexActivate($msisdn, $msisdnAlias, $operatorData, $serviceData, $price, $requestId, $coreClickId, $statusId);
                break;
            case 'BLD-SB':
                $this->handleDeactivate($price, $requestId, $coreClickId, $statusId);
                break;
            case 'FFL-BL':
            case 'FSC-BL':
            case 'FSC-SB':
                $this->handleIdexBilling($price, $requestId, $coreClickId, $statusId, $status);
                break;
            case 'RFL-BL':
            case 'RSC-BL':
                $this->handleRebill($msisdn, $price, $requestId, $coreClickId, $statusId, $operatorData['id'] ?? null);
                break;
        }

        return 'OK';
    }

    private function handleIdexActivate($msisdn, $msisdnAlias, $operatorData, $serviceData, $price, $requestId, $coreClickId, $statusId): void
    {
        $userFlagId = $this->userFlagRepository->addAndGetUserFlag(self::getRandomString(6));
        $lidId = $this->deliveryChargeSMSRepository->createDeliveryChargeSms(
            $serviceData['serviceId'],
            1,
            $requestId,
            $coreClickId['session_id'],
            $msisdn,
            $msisdnAlias,
            $serviceData['keyword'],
            'U ' . $serviceData['keyword'],
            $operatorData['id'],
            $userFlagId,
            now(),
        );

        $this->deliveryMessageSMSRepository->createDeliveryMessageSMSSub(
            $requestId,
            $coreClickId['session_id'],
            $statusId,
            1,
            now(),
            $price,
            0,
        );

        $clickIdLog = $this->clickIdRepository->getClickIdFromLog($coreClickId['click_id'] ?? null);
        if (isset($clickIdLog)) {
            $clickIdId = $this->clickIdRepository->createClickId(
                $clickIdLog['core_click_id'],
                $clickIdLog['binom_click_id'],
                $clickIdLog['partner_click_id'],
                $clickIdLog['partner_id'],
                $clickIdLog['pub_id'],
                $clickIdLog['source_id'],
                $clickIdLog['company_id'],
                $clickIdLog['come_in_time'],
                now()->toDateTimeString(),
                $clickIdLog['sub_1'],
                $clickIdLog['sub_2'],
                $clickIdLog['sub_3'],
                $clickIdLog['sub_4'],
                $clickIdLog['sub_5'],
                $clickIdLog['sub_6'],
                $clickIdLog['is_api'],
                $clickIdLog['os'],
            );

            $this->deliveryChargeSMSRepository->updateIdClickId($coreClickId['session_id'], $clickIdId);
            $this->sendPostBack($clickIdLog, $serviceData, $operatorData, $lidId, $coreClickId['disable_postback'] ?? 0);
        }
    }

    private function handleDeactivate($price, $requestId, $coreClickId, $statusId): void
    {
        $this->deliveryChargeSMSRepository->updateIsUnsubscribed($coreClickId['session_id'] ?? null);
        if (!$coreClickId) {
            return;
        }

        $this->deliveryMessageSMSRepository->createDeliveryMessageSMSSub(
            $requestId,
            $coreClickId['session_id'],
            $statusId,
            4,
            now(),
            $price,
            0,
        );


    }

    private function handleRebill($msisdn, $price, $requestId, $coreClickId, $statusId, ?int $operatorId = null): void {
        $sessionId = $coreClickId['session_id'] ?? $msisdn;

        if ($this->rebillRepository->existsForSessionDateAndStatus($sessionId, now()->toDateString(), (int) $statusId)) {
            return;
        }

        $this->rebillRepository->createRebill(
            $msisdn,
            $requestId,
            $sessionId,
            $statusId,
            $price,
            now()->toDateTimeString(),
            $operatorId,
        );
    }

    private function handleIdexBilling($price, $requestId, $coreClickId, $statusId, $status): void
    {
        $this->deliveryMessageSMSRepository->createDeliveryMessageSMSSub(
            $requestId,
            $coreClickId['session_id'] ?? null,
            $statusId,
            2,
            now(),
            $price,
            0,
        );

        if ($status === 'FSC-BL' && !empty($coreClickId['session_id'])) {
            $this->deliveryChargeSMSRepository->updateCharge($coreClickId['session_id']);
        }
    }

    private function isAlreadySubscribed(string $msisdn, string $channelId, ?array $serviceData): bool
    {
        if (empty($serviceData['username']) || empty($serviceData['password'])) {
            return false;
        }

        $url = config('idex.base_url') . '/rest/s1/gateway/subscribe/query';

        try {
            $response = Http::withBasicAuth($serviceData['username'], $serviceData['password'])
                ->get($url, ['channelId' => $channelId, 'mobileNumber' => $msisdn]);
        } catch (\Exception $e) {
            $this->saveLog('subscribe/query error', 'notification', $e->getMessage());
            return false;
        }

        $this->saveLog('subscribe/query response', 'notification', $response->json());

        return collect($response->json('subscriptions') ?? [])->contains('state', 'ACTIVE');
    }

    private function sendPostBack(?array $clickIdLog, array $serviceData, ?array $operatorData, int|string $lidId, int|bool $hidden): void
    {
        $this->saveLog('postBackApi' . __CLASS__ . ', method: ' . __FUNCTION__, 'post_back', [
            'clickIdLog'   => $clickIdLog,
            'serviceData'  => $serviceData,
            'operatorData' => $operatorData,
            'lidId'        => $lidId,
        ]);

        $payload = implode('|', [
            env('AGGREGATOR_NAME', 'Idex'),
            env('COUNTRY_NAME', 'KSA'),
            $operatorData['code'] ?? '',
            $serviceData['businessNumber'],
            $serviceData['serviceName'],
            $clickIdLog['company_id'],
            $clickIdLog['partner_id'],
            $clickIdLog['pub_id'],
        ]);

        $this->saveLog('payload' . __CLASS__ . ', method: ' . __FUNCTION__, 'post_back', $payload);

        $disable_postback = 0;
        $event30          = 0;
        $result           = [];

        if ($hidden) {
            $disable_postback = 1;
            $event30          = 1;
        } else {
            $result = Http::asForm()->post('https://capa.novacore.example/api/pb/rate', [
                'key'     => config('capa.key'),
                'payload' => $payload,
            ])->json() ?? [];
        }

        $rate = $result['rate'] ?? 0;

        if (!empty($result['soft_cap']) && $result['leads'] == $result['soft_cap']) {

            $mess = "\nAggregator: Idex" .
                "\nCountry: KSA" .
                "\nPartner: " . $clickIdLog['partner_id'] .
                "\nAffiliate: " . $clickIdLog['pub_id'] .
                "\nService: "  . $serviceData['serviceName'] .
                "\nShort Code: " . $serviceData['businessNumber'] .
                "\n " .
                "\nMessage: softcap is reached = " . "<b>" . $result['soft_cap'] . "</b>" . " // " . "hardcap = " . "<b>" . $result['hard_cap'] . "</b>" .
                "\nLevel: " . "<b>" . $result['entity'] . "</b>";
            $this->sendTelegramMessage($mess, '-778842455');
            if ($clickIdLog['partner_id'] == 3) {
                $this->sendTelegramMessage($mess, '');
            }
        }

        if (!empty($result['hard_cap']) && ($result['leads'] > $result['hard_cap'])) {
            $disable_postback = 1;
            $event30          = 1;
            $rate             = 0;
        }

        $this->clickIdRepository->updateClickIdsRate($rate, $lidId, $disable_postback, 1);

//        $this->sendTelegramMessage('LEAD SA IDEX', '-1001942733039');

        if ($clickIdLog['is_api']) {
            $postBackLink = str_replace(
                ['{cnv_id}', '{payout}', '{disable_postback}', '{event30}'],
                [$clickIdLog['binom_click_id'], $rate, $disable_postback, $event30],
                'https://svc-b.example/c2bpl8k.php?cnv_id={cnv_id}&payout={payout}&disable_postback={disable_postback}&event30={event30}',
            );

            Http::get($postBackLink);
            $this->saveLog('postBackApi' . __CLASS__ . ', method: ' . __FUNCTION__, 'post_back', $postBackLink);

            if(!$disable_postback) {
                $dataPostback = [
                    'country'       => 'KSA',
                    'services'      => $serviceData['serviceName'],
                    'partner'       => $clickIdLog['partner_id'],
                    'pub'           => $clickIdLog['pub_id'],
                    'clickId'       => $clickIdLog['partner_click_id'],
                    'rate'          => $rate,
                    'operatorName'  => $operatorData['name'] ?? null,
                    'service_id'    => $serviceData['serviceName'],
                ];

                $json = Http::post('https://rates-admin.example/api/get_rate', $dataPostback)->json();
                $this->saveLog('postBackApi' . __CLASS__ . ', method: ' . __FUNCTION__, 'post_back', $json);
            }

        } else {
            $postBackLink = str_replace(
                ['{network_token}', '{payout}', '{disable_postback}', '{event30}'],
                [$clickIdLog['binom_click_id'], $rate, $disable_postback, $event30],
                'https://svc-w.example/click?cnv_id={network_token}&payout={payout}&disable_postback={disable_postback}&event30={event30}',
            );

            $this->saveLog('input', 'post_back', $postBackLink);
            $output = Http::get($postBackLink)->body();
            $this->saveLog('output' . __CLASS__ . ', method: ' . __FUNCTION__, 'post_back', json_encode($output));
        }
    }
}
