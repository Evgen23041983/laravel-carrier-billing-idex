<?php

namespace App\Services\sub;

use App\Enums\PinStatusEnum;
use App\Enums\ResponseStatus;
use App\Enums\StatusEnum;
use App\Repositories\Interfaces\BlackListRepositoryInterface;
use App\Repositories\Interfaces\ClickIdRepositoryInterface;
use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\DeliveryMessageSMSRepositoryInterface;
use App\Repositories\Interfaces\ServiceRepositoryInterface;
use App\Repositories\Interfaces\SessionClickIdRepositoryInterface;
use App\Repositories\Interfaces\TestNumbersRepositoryInterface;
use App\Services\Interfaces\sub_interfaces\PinSubscribeServiceInterface;
use App\Services\MainService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Request;

class PinSubscribeService extends MainService implements PinSubscribeServiceInterface
{
    public function __construct(
        private readonly ServiceRepositoryInterface            $serviceRepository,
        private readonly DeliveryChargeSMSRepositoryInterface  $deliveryChargeSMSRepository,
        private readonly SessionClickIdRepositoryInterface     $sessionClickIdRepository,
        private readonly ClickIdRepositoryInterface            $clickIdRepository,
        private readonly TestNumbersRepositoryInterface        $testNumbersRepository,
        private readonly DeliveryMessageSMSRepositoryInterface $deliveryMessageSMSRepository,
        private readonly BlackListRepositoryInterface          $blackListRepository,
    ) {
        parent::__construct();
    }

    public function addNumber($request, $TMTAPI): JsonResponse
    {
        $userip   = $request->input('userip');
        $msisdn   = $request->input('msisdn');
        $service  = $request->input('service');
        $buttonId = $request->input('buttonId');
        $clickid  = $request->input('clickid') ?: rand(1000, 9999);
        $advertId = $request->input('advertId') ?? '';

        $defaultOperatorResult = [
            'status'       => StatusEnum::ERROR->value,
            'statusText'   => StatusEnum::ERROR->text(),
            'nwc'          => 'Invalid nwc',
            'operatorName' => 'Invalid operator',
        ];
        $defaultServiceConfig = [
            'status'     => StatusEnum::SERVICE_NOT_FOUND->value,
            'statusText' => StatusEnum::SERVICE_NOT_FOUND->text(),
        ];
        $defaultSendResult = [
            'status'     => StatusEnum::ERROR->value,
            'statusText' => StatusEnum::ERROR->text(),
        ];

        if ($this->blackListRepository->getBlockNumber($msisdn, 'subscription') === 0) {
            $this->saveLog('SUBSCRIBE', 'blocked', [$msisdn]);
            return response()->json([
                'status'               => StatusEnum::ERROR->value,
                'operatorResult'       => $defaultOperatorResult,
                'sendDataResult'       => $defaultSendResult,
                'serviceConfiguration' => $defaultServiceConfig,
            ]);
        }

        $operatorCode = $TMTAPI->getOperatorTMT($msisdn, $clickid);
        $this->saveLog('checkNumberTMT', 'smsAuthorize', json_encode($operatorCode));

        if ($operatorCode['status'] != 0) {
            $defaultOperatorResult['statusText'] = $operatorCode['status_message'];
            $payload = ['status' => StatusEnum::ERROR->value, 'operatorResult' => $defaultOperatorResult, 'sendDataResult' => $defaultSendResult, 'serviceConfiguration' => $defaultServiceConfig];
            $this->saveLog('response', 'smsAuthorize', json_encode($payload));
            return response()->json($payload);
        }

        $nwc = trim($operatorCode['current_carrier']['mcc'] . $operatorCode['current_carrier']['mnc']);
        $operatorResult = [
            'status'       => StatusEnum::SUCCESS->value,
            'statusText'   => $operatorCode['status_message'],
            'nwc'          => $nwc,
            'operatorName' => trim($operatorCode['current_carrier']['name']),
        ];

        $serviceData = $this->serviceRepository->getServiceDataByNameLP($service, $nwc);
        if (!$serviceData) {
            $payload = ['status' => StatusEnum::ERROR->value, 'operatorResult' => $operatorResult, 'sendDataResult' => $defaultSendResult, 'serviceConfiguration' => $defaultServiceConfig];
            $this->saveLog('response', 'smsAuthorize', json_encode($payload));
            return response()->json($payload);
        }

        $serviceConfiguration = [
            'status'     => StatusEnum::SUCCESS->value,
            'statusText' => 'service name ' . $service,
        ];

        if ($capaResponse = $this->getCapaPin($clickid, $nwc, $serviceData['businessNumber'], $serviceData['serviceName'])) {
            return $capaResponse;
        }

        // подписка RedBull через 3Anet (таска https://app.clickup.com/t/20457263/869dnprbv)
//--------------------------------------------
//        if ($nwc == 42002) {
//            $vassUrl  = 'https://billing-sa.novacore.example/api/confirm-pin-generation';
//            $vassBody = [
//                'clickid' => $clickid,
//                'number'  => $msisdn,
//                'userip'  => $userip,
//            ];
//
//            $this->saveLog('send vasscore OTP', 'smsAuthorize', json_encode(['url' => $vassUrl, 'body' => $vassBody]));
//
//            try {
//                $vassResponse = Http::post($vassUrl, $vassBody);
//                $this->saveLog('response vasscore OTP', 'smsAuthorize', $vassResponse->json());
//            } catch (\Exception $e) {
//                $this->saveLog('error vasscore OTP', 'smsAuthorize', $e->getMessage());
//                return response()->json(['status' => StatusEnum::ERROR->value, 'operatorResult' => $operatorResult, 'sendDataResult' => $defaultSendResult, 'serviceConfiguration' => $serviceConfiguration]);
//            }
//
//            $this->sessionClickIdRepository->createSessionClickId(
//                '3anet' . rand(0,9),
//                $vassResponse['sendDataResult']['statusText'],
//                $clickid,
//                $msisdn,
//                $userip,
//                $nwc,
//                1,
//                'wowtime',
//                1,
//            );
//
//            return response()->json($vassResponse);
//        }

        if($nwc != 42001) {
            $otpBody = [
                'channelId'    => $serviceData['channel_id'],
                'mobileNumber' => $msisdn,
                'buttonId'     => $buttonId ?: '#btnPin',
            ];
        } else {
            $dataRow = $this->clickIdRepository->getClickIdLog($clickid);
            if($dataRow && ($dataRow['pub_id'] == 1798 or $dataRow['pub_id'] == 1901)) {
                $serviceData['serviceLink'] = 'https://sa.w0wtime.com/test-result-page/';
            }
            $otpBody = [
                'channelId'    => $serviceData['channel_id'],
                'mobileNumber' => $msisdn,
                'partnerRedirectionURL'  => $serviceData['serviceLink'],
                'advertId' => $advertId ?? ''
            ];
        }

        if($nwc == 42004) {
            $defaultSendResult = [
                'statusText' => 'blocked',
            ];
            return response()->json(['status' => StatusEnum::ERROR->value, 'operatorResult' => $operatorResult, 'sendDataResult' => $defaultSendResult, 'serviceConfiguration' => $serviceConfiguration]);
        }




        $otpUrl = config('idex.base_url') . '/rest/s1/gateway/subscribe/otp';
        $this->saveLog('send OTP', 'smsAuthorize', json_encode([
            'url'      => $otpUrl,
            'username' => $serviceData['username'],
            'password' => $serviceData['password'],
            'body'     => $otpBody,
        ]));

        try {
            $otpResponse = Http::withBasicAuth($serviceData['username'], $serviceData['password'])
                ->post($otpUrl, $otpBody);
        } catch (\Exception $e) {
            $this->saveLog('error OTP', 'smsAuthorize', $e->getMessage());
            return response()->json(['status' => StatusEnum::ERROR->value, 'operatorResult' => $operatorResult, 'sendDataResult' => $defaultSendResult, 'serviceConfiguration' => $serviceConfiguration]);
        }

        $responseData = $otpResponse->json() ?? [];
        $this->saveLog('response OTP', 'smsAuthorize', array_diff_key($responseData, ['script' => null]));
        $trxId        = $responseData['trxId'] ?? null;
        $advertId     = $responseData['advertId'] ?? null;

        if ($otpResponse->successful() && $trxId !== null) {
            $code = StatusEnum::SUCCESS->value;
            $descriptionOtp = null;
            $sendDataResult = [
                'status'     => StatusEnum::SUCCESS->value,
                'statusText' => 'OTP sent',
                'script'     => $responseData['script'] ?? null,
                'redirectionURL' => $responseData['redirectionURL'] ?? null,
                'redirectUrl' => $responseData['redirectionURL'] ?? null,
            ];
        } else {
            $code = StatusEnum::ERROR->value;
            $errorText = $responseData['errors'] ?? ($responseData['errorCode'] ?? 'OTP request failed');
            $descriptionOtp = $this->pinStatus($errorText)->value;
            $sendDataResult = [
                'status'     => StatusEnum::UNKNOWN->value,
                'statusText' => $errorText,
                'script'     => null,
            ];
        }

        $this->sessionClickIdRepository->createSessionClickId(
            $trxId,
            $descriptionOtp,
            $clickid,
            $msisdn,
            $userip,
            $nwc,
            1,
            $service,
            $advertId,
        );

        $responsePayload = [
            'status'               => $code,
            'operatorResult'       => $operatorResult,
            'sendDataResult'       => $sendDataResult,
            'serviceConfiguration' => $serviceConfiguration,
        ];

        $this->saveLog('response', 'smsAuthorize', json_encode($responsePayload));
        return response()->json($responsePayload);
    }

    public function checkPin($request): string
    {
        $msisdn = $request->input('msisdn');
        $pin    = $request->input('pin');

        $sessionData = $this->sessionClickIdRepository->getSessionIdByMsisdn($msisdn);
        if (!$sessionData) {
            $return = [
                'status'               => ResponseStatus::ERROR->value,
                'sendDataResult'       => ['status' => ResponseStatus::ERROR->value],
                'serviceConfiguration' => ['status' => ResponseStatus::ERROR->value],
            ];
            $this->saveLog('response pin', 'smsAuthorize', json_encode($return));
            return json_encode($return);
        }

        $serviceData = $this->serviceRepository->getServiceDataByNameLP($sessionData['service'], $sessionData['operator'] ?? null);
        if (!$serviceData) {
            $return = [
                'status'               => ResponseStatus::ERROR->value,
                'sendDataResult'       => ['status' => ResponseStatus::ERROR->value],
                'serviceConfiguration' => ['status' => ResponseStatus::ERROR->value],
            ];
            $this->saveLog('response pin', 'smsAuthorize', json_encode($return));
            return json_encode($return);
        }

        // подписка RedBull через 3Anet (таска https://app.clickup.com/t/20457263/869dnprbv)
//--------------------------------------------
//        if ($sessionData['operator'] == 42002) {
//            $vassUrl  = 'https://billing-sa.novacore.example/api/confirm-pin-verification';
//            $vassBody = [
//                'pin' => $pin,
//                'number'  => $msisdn
//            ];
//
//            $this->saveLog('send Subscribe', 'smsAuthorize', json_encode(['url' => $vassUrl, 'body' => $vassBody]));
//
//            try {
//                $vassResponse = Http::post($vassUrl, $vassBody);
//                $this->saveLog('response pin', 'smsAuthorize', $vassResponse->json());
//            } catch (\Exception $e) {
//                $this->saveLog('error Subscribe', 'smsAuthorize', $e->getMessage());
//                $return = [
//                    'status'               => ResponseStatus::ERROR->value,
//                    'sendDataResult'       => ['status' => ResponseStatus::ERROR->value, 'statusText' => 'Request failed'],
//                    'serviceConfiguration' => ['status' => ResponseStatus::ERROR->value],
//                ];
//                $this->saveLog('response pin', 'smsAuthorize', json_encode($return));
//                return json_encode($return);
//            }
//
//            return response()->json($vassResponse);
//        }


        $trxId    = $sessionData['session_id'];
        $advertId = $sessionData['advert_id'] ?? null;

        $subscribeBody = [
            'channelId'    => $serviceData['channel_id'],
            'authCode'     => $pin,
            'mobileNumber' => $msisdn,
            'trxId'        => $trxId,
        ];

        if (!empty($advertId)) {
            $subscribeBody['advertId'] = $advertId;
        }

        $this->saveLog('send Subscribe', 'smsAuthorize', json_encode($subscribeBody));

        try {
            $response = Http::withBasicAuth($serviceData['username'], $serviceData['password'])
                ->post(config('idex.base_url') . '/rest/s1/gateway/subscribe', $subscribeBody);
        } catch (\Exception $e) {
            $this->saveLog('error Subscribe', 'smsAuthorize', $e->getMessage());
            $this->sessionClickIdRepository->updatePin($pin, $msisdn, PinStatusEnum::NETWORK_ERROR->value, 0);
            $return = [
                'status'               => ResponseStatus::ERROR->value,
                'sendDataResult'       => ['status' => ResponseStatus::ERROR->value, 'statusText' => 'Request failed'],
                'serviceConfiguration' => ['status' => ResponseStatus::ERROR->value],
            ];
            $this->saveLog('response pin', 'smsAuthorize', json_encode($return));
            return json_encode($return);
        }

        $responseData    = $response->json();
        $disable_postback = 0;
        $this->saveLog('output Subscribe', 'smsAuthorize', $responseData);

        if ($response->successful() && isset($responseData['trxId'])) {
            $shavingPercent = $this->shavingPercent($sessionData['click_id'], $sessionData['operator'], $serviceData['businessNumber'], $serviceData['serviceName']);
            $rand = mt_rand(1, 100);
            $this->saveLog('output shaving', 'shaving', $shavingPercent);
            $this->saveLog('output rand', 'shaving', $rand);

            if (isset($shavingPercent['scrubbing_percent']) && $rand <= $shavingPercent['scrubbing_percent']) {
                $disable_postback = 1;
                $this->saveLog('disable_postback', 'shaving', $disable_postback);
                $this->saveLog('msisdn', 'shaving', $msisdn);
                $return = [
                    'status'               => ResponseStatus::ERROR->value,
                    'sendDataResult'       => ['status' => ResponseStatus::ERROR->value, 'statusText' => 'Error'],
                    'serviceConfiguration' => ['status' => ResponseStatus::ERROR->value],
                ];
            } else {
                $return = [
                    'status'               => ResponseStatus::SUCCESS->value,
                    'sendDataResult'       => ['status' => ResponseStatus::SUCCESS->value, 'statusText' => 'OK'],
                    'serviceConfiguration' => ['status' => ResponseStatus::SUCCESS->value],
                ];
            }

            $descriptionPin = $disable_postback
                ? PinStatusEnum::SHAVED->value
                : PinStatusEnum::SUBSCRIBED->value;
        } else {
            $errorText = $responseData['errors'] ?? ($responseData['errorCode'] ?? 'Verification failed');
            $return = [
                'status'               => ResponseStatus::ERROR->value,
                'sendDataResult'       => ['status' => ResponseStatus::ERROR->value, 'statusText' => $errorText],
                'serviceConfiguration' => ['status' => ResponseStatus::ERROR->value],
            ];
            $descriptionPin = $this->pinStatus($errorText)->value;
        }

        $this->sessionClickIdRepository->updatePin($pin, $msisdn, $descriptionPin, $disable_postback);

        $this->saveLog('response pin', 'smsAuthorize', json_encode($return));
        return json_encode($return);
    }

    public function sendCloseSubscriptionRequest($request): JsonResponse
    {
        $msisdn             = $request->input('msisdn');
        $service            = $request->input('service');
        $inactivationReason = $request->input('inactivationReason');

        $sessionData = $this->sessionClickIdRepository->getSessionIdByMsisdn($msisdn);
        $serviceData = $this->serviceRepository->getServiceDataByNameLP($service, $sessionData['operator'] ?? null);

        if (!$serviceData) {
            return response()->json(['status' => StatusEnum::SERVICE_NOT_FOUND->value, 'statusText' => StatusEnum::SERVICE_NOT_FOUND->text()]);
        }

        $body = [
            'channelId'    => $serviceData['channel_id'],
            'mobileNumber' => $msisdn,
        ];

        if (!empty($inactivationReason)) {
            $body['inactivationReason'] = $inactivationReason;
        }

        $this->saveLog('send unsubscribe', 'unsubscribe', json_encode($body));

        try {
            $response = Http::withBasicAuth($serviceData['username'], $serviceData['password'])
                ->post(config('idex.base_url') . '/rest/s1/gateway/unsubscribe', $body);
        } catch (\Exception $e) {
            $this->saveLog('error unsubscribe', 'unsubscribe', $e->getMessage());
            return response()->json(['status' => StatusEnum::ERROR->value, 'statusText' => StatusEnum::ERROR->text()]);
        }

        $responseData = $response->json();
        $this->saveLog('output unsubscribe', 'unsubscribe', $responseData);

        if ($response->successful() && isset($responseData['trxId'])) {
            return response()->json(['status' => StatusEnum::SUCCESS->value, 'statusText' => 'Unsubscribed', 'trxId' => $responseData['trxId']]);
        }

        $errorText = $responseData['errors'] ?? ($responseData['errorCode'] ?? 'Unsubscribe failed');
        return response()->json(['status' => StatusEnum::ERROR->value, 'statusText' => $errorText]);
    }

    public function querySubscription($request): JsonResponse
    {
        $msisdn  = $request->input('msisdn');
        $service = $request->input('service');

        $sessionData = $this->sessionClickIdRepository->getSessionIdByMsisdn($msisdn);
        $serviceData = $this->serviceRepository->getServiceDataByNameLP($service, $sessionData['operator'] ?? null);

        if (!$serviceData) {
            return response()->json(['status' => StatusEnum::SERVICE_NOT_FOUND->value, 'statusText' => StatusEnum::SERVICE_NOT_FOUND->text()], 404);
        }

        $query = [
            'channelId'    => $serviceData['channel_id'],
            'mobileNumber' => $msisdn,
        ];

        $this->saveLog('send query subscription', 'querySubscription', json_encode($query));

        try {
            $response = Http::withBasicAuth($serviceData['username'], $serviceData['password'])
                ->get(config('idex.base_url') . '/rest/s1/gateway/subscribe/query', $query);
        } catch (\Exception $e) {
            $this->saveLog('error query subscription', 'querySubscription', $e->getMessage());
            return response()->json(['status' => StatusEnum::ERROR->value, 'statusText' => 'Request failed'], 500);
        }

        $responseData = $response->json();
        $this->saveLog('output query subscription', 'querySubscription', $responseData);

        return response()->json($responseData, $response->status());
    }

    private function getCapaPin($coreClickId, $operatorData, $businessNumber, $serviceName)
    {
        $data = $this->fetchCapaData($coreClickId, $operatorData, $businessNumber, $serviceName);
        if (!$data) {
            return null;
        }

        $result  = $data['result'];
        $payload = $data['payload'];

        if (!empty($result['hard_cap']) && $result['leads'] >= $result['hard_cap']) {
            $responsePayload = [
                'status'               => StatusEnum::ERROR->value,
                'operatorResult'       => ['status' => StatusEnum::ERROR->value, 'statusText' => StatusEnum::ERROR->text(), 'nwc' => 'Invalid nwc', 'operatorName' => 'Invalid operator'],
                'serviceConfiguration' => ['status' => StatusEnum::SERVICE_NOT_FOUND->value, 'statusText' => StatusEnum::SERVICE_NOT_FOUND->text()],
                'sendDataResult'       => ['status' => StatusEnum::ERROR->value, 'statusText' => 'CAPA HARD'],
            ];
            $this->saveLog('response', 'smsAuthorize', json_encode($responsePayload));
            return response()->json($responsePayload);
        }

        if (!empty($result['hard_cap']) && $result['hard_cap'] == 99999999999 && $result['soft_cap'] == 99999999999) {
            $mess = "<b>EMPTY CAPA</b>\n" .
                "Payload = $payload\n" .
                "Leads = <b>{$result['leads']}</b> // {$result['entity']} cap\n" .
                "softcapa = <b>{$result['soft_cap']}</b>\n" .
                "hardcap = <b>{$result['hard_cap']}</b>";
            if ($data['company_id'] != 478) {
                $this->sendTelegramMessage($mess, '-1001942733039');
            }
        }

        return null;
    }

    /**
     * Сводит ответ IDEX к статусу из словаря. Неизвестные коды пишем как UNKNOWN,
     * а сырое значение оставляем в логах, чтобы добить словарь потом.
     */
    private function pinStatus(mixed $errorText): PinStatusEnum
    {
        $status = PinStatusEnum::fromError($errorText);

        if ($status === PinStatusEnum::UNKNOWN) {
            $this->saveLog('unmapped pin status', 'smsAuthorize', json_encode($errorText));
        }

        return $status;
    }

    private function shavingPercent($coreClickId, $operatorData, $businessNumber, $serviceName): ?array
    {
        $data = $this->fetchCapaData($coreClickId, $operatorData, $businessNumber, $serviceName);
        return $data ? $data['result'] : null;
    }

    private function fetchCapaData(string $coreClickId, string $operatorData, string $businessNumber, string $serviceName): ?array
    {
        $dataRow = $this->clickIdRepository->getClickIdLog($coreClickId);
        if (!$dataRow) {
            return null;
        }

        $payload = implode('|', [
            'Idex',
            'KSA',
            $operatorData,
            $businessNumber,
            $serviceName,
            $dataRow['company_id'],
            $dataRow['partner_id'],
            $dataRow['pub_id'],
        ]);
        $this->saveLog('payload', 'capa', json_encode($payload));

        $result = Http::post(config('capa.url', 'https://capa.novacore.example/api/pb/rate_before_mt'), [
            'key'     => config('capa.key'),
            'payload' => $payload,
        ])->json();
        $this->saveLog('result', 'capa', json_encode($result));

        return ['payload' => $payload, 'result' => $result, 'company_id' => $dataRow['company_id']];
    }

    public function antifraudGetJs($request) {

        $data = $request->only([
            'buttonId', 'service'
        ]);
        $this->saveLog('$data', 'smsAuthorize', $data);
        $serviceData = $this->serviceRepository->getServiceDataByNameLP($data['service'] ?? 'avocado', 42001);

        // ----------------------------------------
        // 2) Отправка antifraud
        // -----------------------------------------
        $antifraudPayload = [
            "buttonId" => $data['buttonId'] ?? '#btnPhone',
            "channelId" => $serviceData['channelId'] ?? 231062
        ];

        $antifraudUrl = config('idex.base_url') . '/rest/s1/gateway/subscribe/evina/script';

        try {
            $antifraudResponse = Http::withBasicAuth($serviceData['username'], $serviceData['password'])
                ->post($antifraudUrl, $antifraudPayload);

            $responseData = $antifraudResponse->json() ?? [];

            // script — огромный JS от Evina, в лог пишем только факт его наличия
            $this->saveLog('response antifraud', 'smsAuthorize', array_merge(
                array_diff_key($responseData, ['script' => null]),
                ['script' => isset($responseData['script']) ? 'length ' . strlen($responseData['script']) : null],
            ));

            return response()->json([
                'status' => ResponseStatus::SUCCESS->value,
                'sendDataResult' => [
                    'status' => $antifraudResponse->status()
                        ? ResponseStatus::SUCCESS->value
                        : ResponseStatus::ERROR->value,
                    'statusText' => $antifraudResponse->status() ? 'OK' : 'FAILED',
                    'advertId' => $antifraudResponse['advertId'] ?? null,
                    'script' => $antifraudResponse['script'] ?? null
                ]
            ]);
        } catch (\Exception $e) {
            $this->saveLog('error antifraud', 'smsAuthorize', $e->getMessage());
        }

    }
}
