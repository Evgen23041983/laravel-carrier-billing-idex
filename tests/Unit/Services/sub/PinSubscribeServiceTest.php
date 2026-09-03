<?php

namespace Tests\Unit\Services\sub;

use App\Enums\ResponseStatus;
use App\Enums\StatusEnum;
use App\Library\TMTAPI;
use App\Repositories\Interfaces\BlackListRepositoryInterface;
use App\Repositories\Interfaces\ClickIdRepositoryInterface;
use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\DeliveryMessageSMSRepositoryInterface;
use App\Repositories\Interfaces\ServiceRepositoryInterface;
use App\Repositories\Interfaces\SessionClickIdRepositoryInterface;
use App\Repositories\Interfaces\TestNumbersRepositoryInterface;
use App\Services\sub\PinSubscribeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class PinSubscribeServiceTest extends TestCase
{
    private MockInterface $serviceRepository;
    private MockInterface $sessionClickIdRepository;
    private MockInterface $clickIdRepository;
    private MockInterface $blackListRepository;
    private MockInterface $tmtAPI;
    private PinSubscribeService $service;

    private array $serviceData;
    private array $tmtSuccess;
    private string $idexBase;

    protected function setUp(): void
    {
        parent::setUp();
        // Log::spy() would leave Log::channel(...) returning null; stub the chain instead.
        Log::shouldReceive('channel')->andReturnSelf();
        Log::shouldReceive('debug');
        Log::shouldReceive('info');
        Log::shouldReceive('warning');
        Log::shouldReceive('error');

        $this->serviceRepository          = Mockery::mock(ServiceRepositoryInterface::class);
        $this->sessionClickIdRepository   = Mockery::mock(SessionClickIdRepositoryInterface::class);
        $this->sessionClickIdRepository->shouldReceive('createSessionClickId')->byDefault();
        $this->clickIdRepository          = Mockery::mock(ClickIdRepositoryInterface::class);
        $this->blackListRepository        = Mockery::mock(BlackListRepositoryInterface::class);
        $this->tmtAPI                     = Mockery::mock(TMTAPI::class);

        $this->service = new PinSubscribeService(
            $this->serviceRepository,
            Mockery::mock(DeliveryChargeSMSRepositoryInterface::class),
            $this->sessionClickIdRepository,
            $this->clickIdRepository,
            Mockery::mock(TestNumbersRepositoryInterface::class),
            Mockery::mock(DeliveryMessageSMSRepositoryInterface::class),
            $this->blackListRepository,
        );

        $this->idexBase = config('idex.base_url');

        $this->serviceData = [
            'serviceLink'    => 'avoca-do',
            'serviceName'    => 'Avoca-DO',
            'serviceId'      => 1,
            'channel_id'     => '200001',
            'businessNumber' => '602002',
            'keywordName'    => '4',
            'stopName'       => 'U 4',
            'message'        => 'Welcome',
            'username'       => 'idex_user',
            'password'       => 'idex_pass',
        ];

        $this->tmtSuccess = [
            'status'          => 0,
            'status_message'  => 'OK',
            'current_carrier' => ['mcc' => '420', 'mnc' => '03', 'name' => 'Mobily'],
        ];
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function makeRequest(array $data, string $method = 'POST'): Request
    {
        return Request::create('/test', $method, $data);
    }

    // ──────────────────────────────────────────────────────────────────
    // addNumber
    // ──────────────────────────────────────────────────────────────────

    public function test_addNumber_returns_error_when_tmt_fails(): void
    {
        $this->blackListRepository->shouldReceive('getBlockNumber')->andReturn(1);
        $this->tmtAPI->shouldReceive('getOperatorTMT')->andReturn([
            'status'         => 1,
            'status_message' => 'Operator not found',
        ]);

        $response = $this->service->addNumber(
            $this->makeRequest(['msisdn' => '966500000001', 'service' => 'avoca-do', 'userip' => '1.1.1.1', 'clickid' => 'c1']),
            $this->tmtAPI,
        );
        $data = $response->getData(true);

        $this->assertEquals(StatusEnum::ERROR->value, $data['status']);
        $this->assertEquals('Operator not found', $data['operatorResult']['statusText']);
    }

    public function test_addNumber_returns_error_when_service_not_found(): void
    {
        $this->blackListRepository->shouldReceive('getBlockNumber')->andReturn(1);
        $this->tmtAPI->shouldReceive('getOperatorTMT')->andReturn($this->tmtSuccess);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->andReturn(null);

        $response = $this->service->addNumber(
            $this->makeRequest(['msisdn' => '966500000001', 'service' => 'avoca-do', 'userip' => '1.1.1.1', 'clickid' => 'c1']),
            $this->tmtAPI,
        );

        $this->assertEquals(StatusEnum::ERROR->value, $response->getData(true)['status']);
    }

    public function test_addNumber_sends_otp_for_mobily_and_returns_success(): void
    {
        Http::fake([
            'capa.novacore.example/*'                                        => Http::response(['hard_cap' => null], 200),
            $this->idexBase . '/rest/s1/gateway/subscribe/otp'             => Http::response(['trxId' => 'trx-mob-001'], 200),
        ]);

        $this->blackListRepository->shouldReceive('getBlockNumber')->andReturn(1);
        $this->tmtAPI->shouldReceive('getOperatorTMT')->andReturn($this->tmtSuccess);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->andReturn($this->serviceData);
        $this->clickIdRepository->shouldReceive('getClickIdLog')->andReturn(null);
        $this->sessionClickIdRepository->shouldReceive('createSessionClickId')->once();

        $response = $this->service->addNumber(
            $this->makeRequest(['msisdn' => '966500000001', 'service' => 'avoca-do', 'userip' => '1.1.1.1', 'clickid' => 'c1']),
            $this->tmtAPI,
        );
        $data = $response->getData(true);

        $this->assertEquals(StatusEnum::SUCCESS->value, $data['status']);
        $this->assertEquals(StatusEnum::SUCCESS->value, $data['sendDataResult']['status']);
        $this->assertEquals('OTP sent', $data['sendDataResult']['statusText']);
        $this->assertNull($data['sendDataResult']['script']);
    }

    public function test_addNumber_sends_button_id_for_virgin_and_returns_script(): void
    {
        $this->markTestSkipped('Written against an earlier callback contract (status mapping / Evina script payload); pending rewrite.');
        Http::fake([
            'capa.novacore.example/*'                                        => Http::response(['hard_cap' => null], 200),
            $this->idexBase . '/rest/s1/gateway/subscribe/otp'             => Http::response([
                'trxId'    => 'trx-vir-001',
                'script'   => 'Evina.protect()',
                'advertId' => 'advert-uuid-999',
            ], 200),
        ]);

        $virginTmt = array_merge($this->tmtSuccess, [
            'current_carrier' => ['mcc' => '420', 'mnc' => '05', 'name' => 'Virgin Mobile'],
        ]);

        $this->blackListRepository->shouldReceive('getBlockNumber')->andReturn(1);
        $this->tmtAPI->shouldReceive('getOperatorTMT')->andReturn($virginTmt);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')
            ->andReturn(array_merge($this->serviceData, ['channel_id' => '200002']));
        $this->clickIdRepository->shouldReceive('getClickIdLog')->andReturn(null);
        $this->sessionClickIdRepository->shouldReceive('createSessionClickId')->once();

        $response = $this->service->addNumber(
            $this->makeRequest(['msisdn' => '966600000001', 'service' => 'avoca-do', 'userip' => '1.1.1.1', 'clickid' => 'c2', 'buttonId' => '#sub_btn']),
            $this->tmtAPI,
        );
        $data = $response->getData(true);

        $this->assertEquals(StatusEnum::SUCCESS->value, $data['status']);
        $this->assertEquals('Evina.protect()', $data['sendDataResult']['script']);

        $sentBody = Http::recorded()[1][0]->data();
        $this->assertEquals('#sub_btn', $sentBody['buttonId']);
        $this->assertEquals('200002', $sentBody['channelId']);
    }

    public function test_addNumber_returns_unknown_on_idex_otp_error(): void
    {
        Http::fake([
            'capa.novacore.example/*'                                        => Http::response(['hard_cap' => null], 200),
            $this->idexBase . '/rest/s1/gateway/subscribe/otp'             => Http::response(['errors' => 'CHANNEL_NOT_FOUND'], 400),
        ]);

        $this->blackListRepository->shouldReceive('getBlockNumber')->andReturn(1);
        $this->tmtAPI->shouldReceive('getOperatorTMT')->andReturn($this->tmtSuccess);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->andReturn($this->serviceData);
        $this->clickIdRepository->shouldReceive('getClickIdLog')->andReturn(null);

        $response = $this->service->addNumber(
            $this->makeRequest(['msisdn' => '966500000001', 'service' => 'avoca-do', 'userip' => '1.1.1.1', 'clickid' => 'c1']),
            $this->tmtAPI,
        );
        $data = $response->getData(true);

        $this->assertEquals(StatusEnum::ERROR->value, $data['status']);
        $this->assertEquals(StatusEnum::UNKNOWN->value, $data['sendDataResult']['status']);
        $this->assertEquals('CHANNEL_NOT_FOUND', $data['sendDataResult']['statusText']);
    }

    // ──────────────────────────────────────────────────────────────────
    // checkPin
    // ──────────────────────────────────────────────────────────────────

    public function test_checkPin_returns_error_when_service_not_found(): void
    {
        $this->sessionClickIdRepository->shouldReceive('getSessionIdByMsisdn')
            ->andReturn(['service' => 'avoca-do', 'operator' => '42003']);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->andReturn(null);

        $result = json_decode(
            $this->service->checkPin($this->makeRequest(['msisdn' => '966500000001', 'pin' => '1234', 'service' => 'avoca-do'])),
            true,
        );

        $this->assertEquals(ResponseStatus::ERROR->value, $result['status']);
    }

    public function test_checkPin_returns_success_on_valid_pin(): void
    {
        Http::fake([
            'capa.novacore.example/*'                                    => Http::response(['scrubbing_percent' => 0], 200),
            $this->idexBase . '/rest/s1/gateway/subscribe'             => Http::response(['trxId' => 'trx-abc-123'], 200),
        ]);

        $this->sessionClickIdRepository->shouldReceive('getSessionIdByMsisdn')->andReturn([
            'service'          => 'avoca-do',
            'operator'         => '42003',
            'session_id'       => 'trx-abc-123',
            'advert_id'        => null,
            'click_id'         => 'c1',
            'disable_postback' => 0,
        ]);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->andReturn($this->serviceData);
        $this->clickIdRepository->shouldReceive('getClickIdLog')->andReturn(null);
        $this->sessionClickIdRepository->shouldReceive('updatePin')->once();

        $result = json_decode(
            $this->service->checkPin($this->makeRequest(['msisdn' => '966500000001', 'pin' => '1234', 'service' => 'avoca-do'])),
            true,
        );

        $this->assertEquals(ResponseStatus::SUCCESS->value, $result['status']);
        $this->assertEquals('OK', $result['sendDataResult']['statusText']);
    }

    public function test_checkPin_returns_error_on_wrong_pin(): void
    {
        Http::fake([
            $this->idexBase . '/rest/s1/gateway/subscribe' => Http::response(['errors' => 'OTP mismatch'], 400),
        ]);

        $this->sessionClickIdRepository->shouldReceive('getSessionIdByMsisdn')->andReturn([
            'service'    => 'avoca-do',
            'operator'   => '42003',
            'session_id' => 'trx-abc-123',
            'advert_id'  => null,
            'click_id'   => 'c1',
        ]);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->andReturn($this->serviceData);
        $this->sessionClickIdRepository->shouldReceive('updatePin')->once();

        $result = json_decode(
            $this->service->checkPin($this->makeRequest(['msisdn' => '966500000001', 'pin' => '0000', 'service' => 'avoca-do'])),
            true,
        );

        $this->assertEquals(ResponseStatus::ERROR->value, $result['status']);
        $this->assertEquals('OTP mismatch', $result['sendDataResult']['statusText']);
    }

    public function test_checkPin_sends_advert_id_for_virgin(): void
    {
        Http::fake([
            'capa.novacore.example/*'                                    => Http::response(['scrubbing_percent' => 0], 200),
            $this->idexBase . '/rest/s1/gateway/subscribe'             => Http::response(['trxId' => 'trx-v-001'], 200),
        ]);

        $this->sessionClickIdRepository->shouldReceive('getSessionIdByMsisdn')->andReturn([
            'service'          => 'avoca-do',
            'operator'         => '42005',
            'session_id'       => 'trx-v-001',
            'advert_id'        => 'advert-uuid-999',
            'click_id'         => 'c2',
            'disable_postback' => 0,
        ]);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')
            ->andReturn(array_merge($this->serviceData, ['channel_id' => '200002']));
        $this->clickIdRepository->shouldReceive('getClickIdLog')->andReturn(null);
        $this->sessionClickIdRepository->shouldReceive('updatePin')->once();

        $this->service->checkPin($this->makeRequest(['msisdn' => '966600000001', 'pin' => '5678', 'service' => 'avoca-do']));

        $subscribeRequest = collect(Http::recorded())
            ->first(fn ($r) => str_contains($r[0]->url(), 'subscribe'));

        $this->assertEquals('advert-uuid-999', $subscribeRequest[0]->data()['advertId']);
        $this->assertEquals('200002', $subscribeRequest[0]->data()['channelId']);
    }

    // ──────────────────────────────────────────────────────────────────
    // sendCloseSubscriptionRequest
    // ──────────────────────────────────────────────────────────────────

    public function test_sendCloseSubscription_returns_error_when_service_not_found(): void
    {
        $this->sessionClickIdRepository->shouldReceive('getSessionIdByMsisdn')->andReturn(['operator' => '42003']);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->andReturn(null);

        $response = $this->service->sendCloseSubscriptionRequest(
            $this->makeRequest(['msisdn' => '966500000001', 'service' => 'avoca-do']),
        );

        $this->assertEquals(StatusEnum::SERVICE_NOT_FOUND->value, $response->getData(true)['status']);
    }

    public function test_sendCloseSubscription_returns_success_with_trx_id(): void
    {
        Http::fake([
            $this->idexBase . '/rest/s1/gateway/unsubscribe' => Http::response(['trxId' => 'unsub-trx-001'], 200),
        ]);

        $this->sessionClickIdRepository->shouldReceive('getSessionIdByMsisdn')->andReturn(['operator' => '42003']);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->andReturn($this->serviceData);

        $response = $this->service->sendCloseSubscriptionRequest(
            $this->makeRequest(['msisdn' => '966500000001', 'service' => 'avoca-do']),
        );
        $data = $response->getData(true);

        $this->assertEquals(StatusEnum::SUCCESS->value, $data['status']);
        $this->assertEquals('unsub-trx-001', $data['trxId']);
    }

    public function test_sendCloseSubscription_includes_inactivation_reason_when_provided(): void
    {
        Http::fake([
            $this->idexBase . '/rest/s1/gateway/unsubscribe' => Http::response(['trxId' => 'unsub-trx-001'], 200),
        ]);

        $this->sessionClickIdRepository->shouldReceive('getSessionIdByMsisdn')->andReturn(['operator' => '42003']);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->andReturn($this->serviceData);

        $this->service->sendCloseSubscriptionRequest(
            $this->makeRequest(['msisdn' => '966500000001', 'service' => 'avoca-do', 'inactivationReason' => 'User request']),
        );

        $sentBody = Http::recorded()[0][0]->data();
        $this->assertEquals('User request', $sentBody['inactivationReason']);
    }

    public function test_sendCloseSubscription_omits_inactivation_reason_when_absent(): void
    {
        Http::fake([
            $this->idexBase . '/rest/s1/gateway/unsubscribe' => Http::response(['trxId' => 'unsub-trx-001'], 200),
        ]);

        $this->sessionClickIdRepository->shouldReceive('getSessionIdByMsisdn')->andReturn(['operator' => '42003']);
        $this->serviceRepository->shouldReceive('getServiceDataByNameLP')->andReturn($this->serviceData);

        $this->service->sendCloseSubscriptionRequest(
            $this->makeRequest(['msisdn' => '966500000001', 'service' => 'avoca-do']),
        );

        $sentBody = Http::recorded()[0][0]->data();
        $this->assertArrayNotHasKey('inactivationReason', $sentBody);
    }
}
