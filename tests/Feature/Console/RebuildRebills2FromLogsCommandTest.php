<?php

namespace Tests\Feature\Console;

use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\MessageStatusRepositoryInterface;
use App\Repositories\Interfaces\OperatorRepositoryInterface;
use App\Repositories\Interfaces\Rebill2RepositoryInterface;
use App\Repositories\Interfaces\RebillRepositoryInterface;
use App\Services\sub\IdexNotificationLogParser;
use Carbon\Carbon;
use Mockery;
use Tests\TestCase;

class RebuildRebills2FromLogsCommandTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_writes_missing_days_for_an_open_ended_success_streak(): void
    {
        Carbon::setTestNow('2026-08-05 12:00:00');

        $logParser = Mockery::mock(IdexNotificationLogParser::class);
        $logParser->shouldReceive('parseFiles')->once()->andReturn([
            [
                'msisdn' => '966500000001', 'channelId' => '200001', 'operatorId' => '42003',
                'requestId' => 'req-1', 'status' => 'RSC-BL', 'price' => 2.0,
                'time' => Carbon::parse('2026-08-01 10:00:00'),
            ],
        ]);

        $deliveryChargeRepo = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryChargeRepo->shouldReceive('getSubscribedSinceWithServiceData')->once()->andReturn([
            [
                'id' => 1, 'msisdn' => '966500000001', 'session_id' => 'sess-1',
                'id_operator_code' => 1, 'id_click_id' => 10,
                'subscription_time' => '2026-07-01 00:00:00', 'unsubscription_time' => null,
                'channel_id' => '200001', 'username' => 'u', 'password' => 'p', 'service_name' => 'avocado',
            ],
        ]);
        $deliveryChargeRepo->shouldReceive('findSessionIdForOperatorAtTime')
            ->with('966500000001', 1, '2026-08-01 10:00:00')
            ->once()
            ->andReturn('sess-1');

        $operatorRepo = Mockery::mock(OperatorRepositoryInterface::class);
        $operatorRepo->shouldReceive('getOperatorIdByCode')->with(42003)->once()->andReturn(['id' => 1, 'code' => 42003]);

        $messageStatusRepo = Mockery::mock(MessageStatusRepositoryInterface::class);
        $messageStatusRepo->shouldReceive('getOrCreateMessageStatus')->with('RSC-BL')->once()->andReturn(5);
        $messageStatusRepo->shouldReceive('getOrCreateMessageStatus')->with('RFL-BL')->once()->andReturn(6);

        $rebillRepo = Mockery::mock(RebillRepositoryInterface::class);
        $rebillRepo->shouldReceive('existsForSessionDateAndStatus')->andReturn(false);

        $rebill2Repo = Mockery::mock(Rebill2RepositoryInterface::class);
        $rebill2Repo->shouldReceive('existsForSessionAndDate')->andReturn(false);
        // 2026-08-01 is the real event day (never synthesized); 02,03,04,05 are missing = 4 rows.
        $rebill2Repo->shouldReceive('createRebill')
            ->with('966500000001', 'sess-1', 5, 2.0, Mockery::type('string'), 1, 10, false, Mockery::type('string'))
            ->times(4)
            ->andReturn(1);

        $this->app->instance(IdexNotificationLogParser::class, $logParser);
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryChargeRepo);
        $this->app->instance(OperatorRepositoryInterface::class, $operatorRepo);
        $this->app->instance(MessageStatusRepositoryInterface::class, $messageStatusRepo);
        $this->app->instance(RebillRepositoryInterface::class, $rebillRepo);
        $this->app->instance(Rebill2RepositoryInterface::class, $rebill2Repo);

        $this->artisan('idex:rebuild-rebills2', ['--since' => '2026-05-01'])
            ->assertExitCode(0);

        Carbon::setTestNow();
    }

    public function test_target_rebills_writes_via_create_historical_rebill_and_dedups_against_rebills(): void
    {
        Carbon::setTestNow('2026-08-05 12:00:00');

        $logParser = Mockery::mock(IdexNotificationLogParser::class);
        $logParser->shouldReceive('parseFiles')->once()->andReturn([
            [
                'msisdn' => '966500000004', 'channelId' => '200001', 'operatorId' => '42003',
                'requestId' => 'req-4', 'status' => 'RSC-BL', 'price' => 2.0,
                'time' => Carbon::parse('2026-08-01 10:00:00'),
            ],
        ]);

        $deliveryChargeRepo = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryChargeRepo->shouldReceive('getSubscribedSinceWithServiceData')->once()->andReturn([
            [
                'id' => 1, 'msisdn' => '966500000004', 'session_id' => 'sess-4',
                'id_operator_code' => 1, 'id_click_id' => 10,
                'subscription_time' => '2026-07-01 00:00:00', 'unsubscription_time' => null,
                'channel_id' => '200001', 'username' => 'u', 'password' => 'p', 'service_name' => 'avocado',
            ],
        ]);
        $deliveryChargeRepo->shouldReceive('findSessionIdForOperatorAtTime')
            ->with('966500000004', 1, '2026-08-01 10:00:00')
            ->once()
            ->andReturn('sess-4');

        $operatorRepo = Mockery::mock(OperatorRepositoryInterface::class);
        $operatorRepo->shouldReceive('getOperatorIdByCode')->with(42003)->once()->andReturn(['id' => 1, 'code' => 42003]);

        $messageStatusRepo = Mockery::mock(MessageStatusRepositoryInterface::class);
        $messageStatusRepo->shouldReceive('getOrCreateMessageStatus')->with('RSC-BL')->once()->andReturn(5);
        $messageStatusRepo->shouldReceive('getOrCreateMessageStatus')->with('RFL-BL')->once()->andReturn(6);

        $rebillRepo = Mockery::mock(RebillRepositoryInterface::class);
        $rebillRepo->shouldReceive('existsForSessionDateAndStatus')->andReturn(false);
        // 2026-08-01 is the real event day (never synthesized); 02,03,04,05 are missing = 4 rows,
        // written straight into rebills (not rebills2) with the logfill: message_id tag.
        $rebillRepo->shouldReceive('createHistoricalRebill')
            ->with('966500000004', Mockery::pattern('/^logfill:2026-08-0[2-5]$/'), 'sess-4', 5, 2.0, Mockery::type('string'), 1, 10, false)
            ->times(4)
            ->andReturn(1);

        $rebill2Repo = Mockery::mock(Rebill2RepositoryInterface::class);
        $rebill2Repo->shouldNotReceive('existsForSessionAndDate');
        $rebill2Repo->shouldNotReceive('createRebill');

        $this->app->instance(IdexNotificationLogParser::class, $logParser);
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryChargeRepo);
        $this->app->instance(OperatorRepositoryInterface::class, $operatorRepo);
        $this->app->instance(MessageStatusRepositoryInterface::class, $messageStatusRepo);
        $this->app->instance(RebillRepositoryInterface::class, $rebillRepo);
        $this->app->instance(Rebill2RepositoryInterface::class, $rebill2Repo);

        $this->artisan('idex:rebuild-rebills2', ['--since' => '2026-05-01', '--target' => 'rebills'])
            ->assertExitCode(0);

        Carbon::setTestNow();
    }

    public function test_target_rebills_skips_a_day_already_covered_by_rebills(): void
    {
        Carbon::setTestNow('2026-08-05 12:00:00');

        $logParser = Mockery::mock(IdexNotificationLogParser::class);
        $logParser->shouldReceive('parseFiles')->once()->andReturn([
            [
                'msisdn' => '966500000005', 'channelId' => '200001', 'operatorId' => '42003',
                'requestId' => 'req-5', 'status' => 'RSC-BL', 'price' => 2.0,
                'time' => Carbon::parse('2026-08-01 10:00:00'),
            ],
        ]);

        $deliveryChargeRepo = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryChargeRepo->shouldReceive('getSubscribedSinceWithServiceData')->once()->andReturn([
            [
                'id' => 1, 'msisdn' => '966500000005', 'session_id' => 'sess-5',
                'id_operator_code' => 1, 'id_click_id' => 10,
                'subscription_time' => '2026-07-01 00:00:00', 'unsubscription_time' => null,
                'channel_id' => '200001', 'username' => 'u', 'password' => 'p', 'service_name' => 'avocado',
            ],
        ]);
        $deliveryChargeRepo->shouldReceive('findSessionIdForOperatorAtTime')
            ->with('966500000005', 1, '2026-08-01 10:00:00')
            ->once()
            ->andReturn('sess-5');

        $operatorRepo = Mockery::mock(OperatorRepositoryInterface::class);
        $operatorRepo->shouldReceive('getOperatorIdByCode')->with(42003)->once()->andReturn(['id' => 1, 'code' => 42003]);

        $messageStatusRepo = Mockery::mock(MessageStatusRepositoryInterface::class);
        $messageStatusRepo->shouldReceive('getOrCreateMessageStatus')->with('RSC-BL')->once()->andReturn(5);
        $messageStatusRepo->shouldReceive('getOrCreateMessageStatus')->with('RFL-BL')->once()->andReturn(6);

        // --target=rebills always dedups against rebills itself, regardless of --ignore-rebills-check.
        $rebillRepo = Mockery::mock(RebillRepositoryInterface::class);
        $rebillRepo->shouldReceive('existsForSessionDateAndStatus')->andReturn(true);
        $rebillRepo->shouldNotReceive('createHistoricalRebill');

        $rebill2Repo = Mockery::mock(Rebill2RepositoryInterface::class);
        $rebill2Repo->shouldNotReceive('existsForSessionAndDate');
        $rebill2Repo->shouldNotReceive('createRebill');

        $this->app->instance(IdexNotificationLogParser::class, $logParser);
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryChargeRepo);
        $this->app->instance(OperatorRepositoryInterface::class, $operatorRepo);
        $this->app->instance(MessageStatusRepositoryInterface::class, $messageStatusRepo);
        $this->app->instance(RebillRepositoryInterface::class, $rebillRepo);
        $this->app->instance(Rebill2RepositoryInterface::class, $rebill2Repo);

        $this->artisan('idex:rebuild-rebills2', [
            '--since' => '2026-05-01',
            '--target' => 'rebills',
            '--ignore-rebills-check' => true,
        ])
            ->assertExitCode(0);

        Carbon::setTestNow();
    }

    public function test_rejects_invalid_target(): void
    {
        $logParser = Mockery::mock(IdexNotificationLogParser::class);
        $logParser->shouldNotReceive('parseFiles');

        $this->app->instance(IdexNotificationLogParser::class, $logParser);

        $this->artisan('idex:rebuild-rebills2', ['--target' => 'bogus'])
            ->assertExitCode(1);
    }

    public function test_skips_a_day_already_covered_by_rebills(): void
    {
        Carbon::setTestNow('2026-08-05 12:00:00');

        $logParser = Mockery::mock(IdexNotificationLogParser::class);
        $logParser->shouldReceive('parseFiles')->once()->andReturn([
            [
                'msisdn' => '966500000003', 'channelId' => '200001', 'operatorId' => '42003',
                'requestId' => 'req-3', 'status' => 'RSC-BL', 'price' => 2.0,
                'time' => Carbon::parse('2026-08-01 10:00:00'),
            ],
        ]);

        $deliveryChargeRepo = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryChargeRepo->shouldReceive('getSubscribedSinceWithServiceData')->once()->andReturn([
            [
                'id' => 1, 'msisdn' => '966500000003', 'session_id' => 'sess-3',
                'id_operator_code' => 1, 'id_click_id' => 10,
                'subscription_time' => '2026-07-01 00:00:00', 'unsubscription_time' => null,
                'channel_id' => '200001', 'username' => 'u', 'password' => 'p', 'service_name' => 'avocado',
            ],
        ]);
        $deliveryChargeRepo->shouldReceive('findSessionIdForOperatorAtTime')
            ->with('966500000003', 1, '2026-08-01 10:00:00')
            ->once()
            ->andReturn('sess-3');

        $operatorRepo = Mockery::mock(OperatorRepositoryInterface::class);
        $operatorRepo->shouldReceive('getOperatorIdByCode')->with(42003)->once()->andReturn(['id' => 1, 'code' => 42003]);

        $messageStatusRepo = Mockery::mock(MessageStatusRepositoryInterface::class);
        $messageStatusRepo->shouldReceive('getOrCreateMessageStatus')->with('RSC-BL')->once()->andReturn(5);
        $messageStatusRepo->shouldReceive('getOrCreateMessageStatus')->with('RFL-BL')->once()->andReturn(6);

        // A prior ad-hoc backfill (or the live cron) already covers every missing day in `rebills`
        // for this session — rebuild must not duplicate it into rebills2.
        $rebillRepo = Mockery::mock(RebillRepositoryInterface::class);
        $rebillRepo->shouldReceive('existsForSessionDateAndStatus')->andReturn(true);

        $rebill2Repo = Mockery::mock(Rebill2RepositoryInterface::class);
        $rebill2Repo->shouldNotReceive('existsForSessionAndDate');
        $rebill2Repo->shouldNotReceive('createRebill');

        $this->app->instance(IdexNotificationLogParser::class, $logParser);
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryChargeRepo);
        $this->app->instance(OperatorRepositoryInterface::class, $operatorRepo);
        $this->app->instance(MessageStatusRepositoryInterface::class, $messageStatusRepo);
        $this->app->instance(RebillRepositoryInterface::class, $rebillRepo);
        $this->app->instance(Rebill2RepositoryInterface::class, $rebill2Repo);

        $this->artisan('idex:rebuild-rebills2', ['--since' => '2026-05-01'])
            ->assertExitCode(0);

        Carbon::setTestNow();
    }

    public function test_skips_segment_when_no_session_found(): void
    {
        Carbon::setTestNow('2026-08-05 12:00:00');

        $logParser = Mockery::mock(IdexNotificationLogParser::class);
        $logParser->shouldReceive('parseFiles')->once()->andReturn([
            [
                'msisdn' => '966500000002', 'channelId' => '200001', 'operatorId' => '42003',
                'requestId' => 'req-2', 'status' => 'RSC-BL', 'price' => 2.0,
                'time' => Carbon::parse('2026-08-01 10:00:00'),
            ],
        ]);

        $deliveryChargeRepo = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryChargeRepo->shouldReceive('getSubscribedSinceWithServiceData')->once()->andReturn([]);
        $deliveryChargeRepo->shouldReceive('findSessionIdForOperatorAtTime')->once()->andReturn(null);

        $operatorRepo = Mockery::mock(OperatorRepositoryInterface::class);
        $operatorRepo->shouldReceive('getOperatorIdByCode')->with(42003)->once()->andReturn(['id' => 1, 'code' => 42003]);

        $messageStatusRepo = Mockery::mock(MessageStatusRepositoryInterface::class);
        $messageStatusRepo->shouldReceive('getOrCreateMessageStatus')->with('RSC-BL')->once()->andReturn(5);
        $messageStatusRepo->shouldReceive('getOrCreateMessageStatus')->with('RFL-BL')->once()->andReturn(6);

        $rebillRepo = Mockery::mock(RebillRepositoryInterface::class);
        $rebillRepo->shouldNotReceive('existsForSessionDateAndStatus');

        $rebill2Repo = Mockery::mock(Rebill2RepositoryInterface::class);
        $rebill2Repo->shouldNotReceive('createRebill');

        $this->app->instance(IdexNotificationLogParser::class, $logParser);
        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryChargeRepo);
        $this->app->instance(OperatorRepositoryInterface::class, $operatorRepo);
        $this->app->instance(MessageStatusRepositoryInterface::class, $messageStatusRepo);
        $this->app->instance(RebillRepositoryInterface::class, $rebillRepo);
        $this->app->instance(Rebill2RepositoryInterface::class, $rebill2Repo);

        $this->artisan('idex:rebuild-rebills2', ['--since' => '2026-05-01'])
            ->assertExitCode(0);

        Carbon::setTestNow();
    }
}
