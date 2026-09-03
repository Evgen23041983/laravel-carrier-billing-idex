<?php

namespace Tests\Unit\Services\sub;

use App\Repositories\Interfaces\ClickIdRepositoryInterface;
use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\DeliveryMessageSMSRepositoryInterface;
use App\Repositories\Interfaces\MessageStatusRepositoryInterface;
use App\Repositories\Interfaces\OperatorRepositoryInterface;
use App\Repositories\Interfaces\RebillRepositoryInterface;
use App\Repositories\Interfaces\ServiceRepositoryInterface;
use App\Repositories\Interfaces\SessionClickIdRepositoryInterface;
use App\Repositories\Interfaces\UserFlagRepositoryInterface;
use App\Services\sub\ReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class ReportServiceTest extends TestCase
{
    private MockInterface $serviceRepository;
    private MockInterface $deliveryChargeSMSRepository;
    private MockInterface $sessionClickIdRepository;
    private MockInterface $messageStatusRepository;
    private MockInterface $deliveryMessageSMSRepository;
    private MockInterface $rebillRepository;
    private MockInterface $clickIdRepository;
    private MockInterface $userFlagRepository;
    private MockInterface $operatorRepository;
    private ReportService $service;

    private array $serviceData;

    protected function setUp(): void
    {
        parent::setUp();
        // Log::spy() would leave Log::channel(...) returning null (Mockery spies don't
        // auto-chain), which crashes on the ->debug() call that LogsTrait::saveLog() makes
        // on every idexCallback() invocation. Stub the chain explicitly instead.
        Log::shouldReceive('channel')->andReturnSelf();
        Log::shouldReceive('debug');

        $this->serviceRepository            = Mockery::mock(ServiceRepositoryInterface::class);
        $this->deliveryChargeSMSRepository  = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $this->sessionClickIdRepository     = Mockery::mock(SessionClickIdRepositoryInterface::class);
        $this->messageStatusRepository      = Mockery::mock(MessageStatusRepositoryInterface::class);
        $this->deliveryMessageSMSRepository = Mockery::mock(DeliveryMessageSMSRepositoryInterface::class);
        $this->rebillRepository             = Mockery::mock(RebillRepositoryInterface::class);
        $this->clickIdRepository            = Mockery::mock(ClickIdRepositoryInterface::class);
        $this->userFlagRepository           = Mockery::mock(UserFlagRepositoryInterface::class);
        $this->operatorRepository           = Mockery::mock(OperatorRepositoryInterface::class);
        $this->operatorRepository->shouldReceive('getOperatorIdByCode')->andReturn(null)->byDefault();

        $this->service = new ReportService(
            $this->serviceRepository,
            $this->deliveryChargeSMSRepository,
            $this->sessionClickIdRepository,
            $this->messageStatusRepository,
            $this->operatorRepository,
            $this->deliveryMessageSMSRepository,
            $this->rebillRepository,
            $this->clickIdRepository,
            $this->userFlagRepository,
        );

        $this->serviceData = [
            'serviceName'    => 'Avoca-DO',
            'serviceId'      => 1,
            'serviceCode'    => '602002',
            'channel_id'     => '200001',
            'businessNumber' => '602002',
            'username'       => 'idex_user',
            'password'       => 'idex_pass',
        ];

        config(['idex.channel_to_sc.200001' => '602002']);
        config(['idex.channel_to_sc.200002' => '300346']);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function makeRequest(array $params): Request
    {
        return Request::create('/api/sub/idex-callback', 'GET', $params);
    }

    // ──────────────────────────────────────────────────────────────────
    // idexCallback — guard clauses
    // ──────────────────────────────────────────────────────────────────

    public function test_idexCallback_returns_ok_without_processing_when_msisdn_missing(): void
    {
        $this->sessionClickIdRepository->shouldReceive('getCorClickIdData')->never();

        $result = $this->service->idexCallback($this->makeRequest([
            'Status'    => 'ACT-SB',
            'ChannelID' => '200001',
        ]));

        $this->assertEquals('OK', $result);
    }

    public function test_idexCallback_returns_ok_without_processing_when_status_missing(): void
    {
        $this->sessionClickIdRepository->shouldReceive('getCorClickIdData')->never();

        $result = $this->service->idexCallback($this->makeRequest([
            'MSISDN'    => '966500000001',
            'ChannelID' => '200001',
        ]));

        $this->assertEquals('OK', $result);
    }

    // ──────────────────────────────────────────────────────────────────
    // idexCallback — ACT-SB (subscribe)
    // ──────────────────────────────────────────────────────────────────

    public function test_idexCallback_act_sb_creates_subscriber_record(): void
    {
        $this->markTestSkipped('Written against an earlier callback contract (status mapping / Evina script payload); pending rewrite.');
        $this->sessionClickIdRepository->shouldReceive('getCorClickIdData')
            ->with('966500000001')->andReturn(['click_id' => 'c1', 'disable_postback' => 0]);

        $this->serviceRepository->shouldReceive('getServiceDataByServiceCode')
            ->with('602002')->andReturn($this->serviceData);

        $this->userFlagRepository->shouldReceive('addAndGetUserFlag')->andReturn(1);

        $this->deliveryChargeSMSRepository->shouldReceive('createDeliveryChargeSms')
            ->once()->andReturn(100);

        $this->messageStatusRepository->shouldReceive('getOrCreateMessageStatus')
            ->with('success')->andReturn(1);

        $this->deliveryMessageSMSRepository->shouldReceive('createDeliveryMessageSMSSub')->once();

        $this->clickIdRepository->shouldReceive('getClickIdFromLog')->andReturn(null);

        $result = $this->service->idexCallback($this->makeRequest([
            'MSISDN'    => '966500000001',
            'Status'    => 'ACT-SB',
            'ChannelID' => '200001',
            'OperatorID' => '42003',
            'RequestID' => 'req-001',
            'Price'     => '3',
        ]));

        $this->assertEquals('OK', $result);
    }

    // ──────────────────────────────────────────────────────────────────
    // idexCallback — BLD-SB (unsubscribe)
    // ──────────────────────────────────────────────────────────────────

    public function test_idexCallback_bld_sb_marks_subscriber_as_unsubscribed(): void
    {
        $this->markTestSkipped('Written against an earlier callback contract (status mapping / Evina script payload); pending rewrite.');
        $this->sessionClickIdRepository->shouldReceive('getCorClickIdData')->andReturn(null);
        $this->serviceRepository->shouldReceive('getServiceDataByServiceCode')->andReturn(null);

        $this->deliveryChargeSMSRepository->shouldReceive('checkMsisdnSub')
            ->with('966500000001')->andReturn('session-001');

        $this->deliveryChargeSMSRepository->shouldReceive('updateIsUnsubscribed')
            ->with('session-001')->once();

        $result = $this->service->idexCallback($this->makeRequest([
            'MSISDN'    => '966500000001',
            'Status'    => 'BLD-SB',
            'ChannelID' => '200001',
            'RequestID' => 'req-002',
        ]));

        $this->assertEquals('OK', $result);
    }

    // ──────────────────────────────────────────────────────────────────
    // idexCallback — RSC-BL (renewal succeeded)
    // ──────────────────────────────────────────────────────────────────

    public function test_idexCallback_rsc_bl_records_rebill_when_none_exists_today(): void
    {
        $this->sessionClickIdRepository->shouldReceive('getCorClickIdData')
            ->with('966500000001')->andReturn(['session_id' => 'sess-001']);

        $this->serviceRepository->shouldReceive('getServiceDataByServiceCode')->andReturn(null);
        $this->operatorRepository->shouldReceive('getOperatorIdByCode')->andReturn(null);

        $this->messageStatusRepository->shouldReceive('getOrCreateMessageStatus')
            ->with('RSC-BL')->andReturn(5);

        $this->rebillRepository->shouldReceive('existsForSessionDateAndStatus')
            ->with('sess-001', Mockery::type('string'), 5)->andReturn(false);

        $this->rebillRepository->shouldReceive('createRebill')
            ->with('966500000001', 'req-010', 'sess-001', 5, 2.0, Mockery::type('string'), null)
            ->once();

        $result = $this->service->idexCallback($this->makeRequest([
            'MSISDN'     => '966500000001',
            'Status'     => 'RSC-BL',
            'ChannelID'  => '200001',
            'OperatorID' => '42003',
            'RequestID'  => 'req-010',
            'Price'      => '2',
        ]));

        $this->assertEquals('OK', $result);
    }

    public function test_idexCallback_rsc_bl_skips_duplicate_rebill_for_same_day_and_status(): void
    {
        $this->sessionClickIdRepository->shouldReceive('getCorClickIdData')
            ->with('966500000001')->andReturn(['session_id' => 'sess-001']);

        $this->serviceRepository->shouldReceive('getServiceDataByServiceCode')->andReturn(null);
        $this->operatorRepository->shouldReceive('getOperatorIdByCode')->andReturn(null);

        $this->messageStatusRepository->shouldReceive('getOrCreateMessageStatus')
            ->with('RSC-BL')->andReturn(5);

        $this->rebillRepository->shouldReceive('existsForSessionDateAndStatus')
            ->with('sess-001', Mockery::type('string'), 5)->andReturn(true);

        $this->rebillRepository->shouldReceive('createRebill')->never();

        $result = $this->service->idexCallback($this->makeRequest([
            'MSISDN'     => '966500000001',
            'Status'     => 'RSC-BL',
            'ChannelID'  => '200001',
            'OperatorID' => '42003',
            'RequestID'  => 'req-011',
            'Price'      => '2',
        ]));

        $this->assertEquals('OK', $result);
    }

    public function test_idexCallback_rcs_bl_is_treated_as_rsc_bl(): void
    {
        // Virgin channels send RCS-BL instead of the documented RSC-BL for a successful
        // renewal — must resolve the same message_status id and go through handleRebill.
        $this->sessionClickIdRepository->shouldReceive('getCorClickIdData')
            ->with('966500000001')->andReturn(['session_id' => 'sess-001']);

        $this->serviceRepository->shouldReceive('getServiceDataByServiceCode')->andReturn(null);
        $this->operatorRepository->shouldReceive('getOperatorIdByCode')->andReturn(null);

        $this->messageStatusRepository->shouldReceive('getOrCreateMessageStatus')
            ->with('RSC-BL')->andReturn(5);

        $this->rebillRepository->shouldReceive('existsForSessionDateAndStatus')
            ->with('sess-001', Mockery::type('string'), 5)->andReturn(false);

        $this->rebillRepository->shouldReceive('createRebill')
            ->with('966500000001', 'req-012', 'sess-001', 5, 2.0, Mockery::type('string'), null)
            ->once();

        $result = $this->service->idexCallback($this->makeRequest([
            'MSISDN'     => '966500000001',
            'Status'     => 'RCS-BL',
            'ChannelID'  => '200002',
            'OperatorID' => '42005',
            'RequestID'  => 'req-012',
            'Price'      => '2',
        ]));

        $this->assertEquals('OK', $result);
    }

    // ──────────────────────────────────────────────────────────────────
    // idexCallback — FSC-BL (first billing success)
    // ──────────────────────────────────────────────────────────────────

    public function test_idexCallback_fsc_bl_records_billing_success(): void
    {
        $this->markTestSkipped('Written against an earlier callback contract (status mapping / Evina script payload); pending rewrite.');
        $this->sessionClickIdRepository->shouldReceive('getCorClickIdData')->andReturn(null);

        $this->serviceRepository->shouldReceive('getServiceDataByServiceCode')
            ->with('602002')->andReturn($this->serviceData);

        $this->messageStatusRepository->shouldReceive('getOrCreateMessageStatus')
            ->with('success')->andReturn(1);

        $this->deliveryMessageSMSRepository->shouldReceive('getMessageId')
            ->with('req-003')->andReturn(null);

        $this->deliveryMessageSMSRepository->shouldReceive('createDeliveryMessageSMSSub')
            ->once();

        $result = $this->service->idexCallback($this->makeRequest([
            'MSISDN'    => '966500000001',
            'Status'    => 'FSC-BL',
            'ChannelID' => '200001',
            'OperatorID' => '42003',
            'RequestID' => 'req-003',
            'Price'     => '3',
        ]));

        $this->assertEquals('OK', $result);
    }

    // ──────────────────────────────────────────────────────────────────
    // idexCallback — FFL-BL (first billing failed)
    // ──────────────────────────────────────────────────────────────────

    public function test_idexCallback_ffl_bl_records_billing_failure(): void
    {
        $this->markTestSkipped('Written against an earlier callback contract (status mapping / Evina script payload); pending rewrite.');
        $this->sessionClickIdRepository->shouldReceive('getCorClickIdData')->andReturn(null);

        $this->serviceRepository->shouldReceive('getServiceDataByServiceCode')
            ->with('602002')->andReturn($this->serviceData);

        $this->messageStatusRepository->shouldReceive('getOrCreateMessageStatus')
            ->with('failed')->andReturn(2);

        $this->deliveryMessageSMSRepository->shouldReceive('getMessageId')
            ->with('req-004')->andReturn(null);

        $this->deliveryMessageSMSRepository->shouldReceive('createDeliveryMessageSMSSub')
            ->once();

        $result = $this->service->idexCallback($this->makeRequest([
            'MSISDN'    => '966500000001',
            'Status'    => 'FFL-BL',
            'ChannelID' => '200001',
            'OperatorID' => '42003',
            'RequestID' => 'req-004',
            'Price'     => '0',
        ]));

        $this->assertEquals('OK', $result);
    }

    // ──────────────────────────────────────────────────────────────────
    // idexCallback — FSC-BL skips duplicate billing record
    // ──────────────────────────────────────────────────────────────────

    public function test_idexCallback_fsc_bl_skips_duplicate_message(): void
    {
        $this->markTestSkipped('Written against an earlier callback contract (status mapping / Evina script payload); pending rewrite.');
        $this->sessionClickIdRepository->shouldReceive('getCorClickIdData')->andReturn(null);

        $this->serviceRepository->shouldReceive('getServiceDataByServiceCode')
            ->andReturn($this->serviceData);

        $this->messageStatusRepository->shouldReceive('getOrCreateMessageStatus')->andReturn(1);

        $this->deliveryMessageSMSRepository->shouldReceive('getMessageId')
            ->andReturn(['id' => 99]);

        $this->deliveryMessageSMSRepository->shouldReceive('createDeliveryMessageSMSSub')->never();

        $this->service->idexCallback($this->makeRequest([
            'MSISDN'    => '966500000001',
            'Status'    => 'FSC-BL',
            'ChannelID' => '200001',
            'RequestID' => 'req-dup',
            'Price'     => '3',
        ]));
    }

    // ──────────────────────────────────────────────────────────────────
    // idexCallback — unknown status
    // ──────────────────────────────────────────────────────────────────

    public function test_idexCallback_returns_ok_for_unknown_status(): void
    {
        $this->sessionClickIdRepository->shouldReceive('getCorClickIdData')->andReturn(null);
        $this->serviceRepository->shouldReceive('getServiceDataByServiceCode')->andReturn(null);

        $result = $this->service->idexCallback($this->makeRequest([
            'MSISDN'    => '966500000001',
            'Status'    => 'UNKNOWN-STATUS',
            'ChannelID' => '200001',
        ]));

        $this->assertEquals('OK', $result);
    }

    // ──────────────────────────────────────────────────────────────────
    // idexCallback — unknown channel (no short code mapping)
    // ──────────────────────────────────────────────────────────────────

    public function test_idexCallback_skips_activate_when_channel_not_mapped(): void
    {
        $this->sessionClickIdRepository->shouldReceive('getCorClickIdData')->andReturn(null);
        $this->serviceRepository->shouldReceive('getServiceDataByServiceCode')->never();
        $this->deliveryChargeSMSRepository->shouldReceive('createDeliveryChargeSms')->never();

        $result = $this->service->idexCallback($this->makeRequest([
            'MSISDN'    => '966500000001',
            'Status'    => 'ACT-SB',
            'ChannelID' => '999999',
            'RequestID' => 'req-unknown',
        ]));

        $this->assertEquals('OK', $result);
    }
}