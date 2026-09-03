<?php

namespace Tests\Feature\Console;

use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\MessageStatusRepositoryInterface;
use App\Repositories\Interfaces\OperatorRepositoryInterface;
use App\Repositories\Interfaces\RebillRepositoryInterface;
use Illuminate\Support\Facades\File;
use Mockery;
use Tests\TestCase;

class BackfillMissedRebillsCommandTest extends TestCase
{
    private const SAMPLE_LOG = <<<'LOG'
[2026-08-01 02:39:14] local.DEBUG: input
Array
(
    [ChannelID] => 231062
    [OperatorID] => 42001
    [RequestID] => req-rsc-1
    [MSISDN] => 966500000006
    [Status] => RSC-BL
    [ServiceID] => 109437
    [Price] => 2
)

[2026-08-02 02:29:00] local.DEBUG: input
Array
(
    [ChannelID] => 231062
    [OperatorID] => 42001
    [RequestID] => req-rfl-1
    [MSISDN] => 966500000006
    [Status] => RFL-BL
    [ServiceID] => 109437
    [Price] => 2
)

[2026-08-03 03:00:00] local.DEBUG: input
Array
(
    [ChannelID] => 200001
    [OperatorID] => 42003
    [RequestID] => req-other-operator
    [MSISDN] => 966500000002
    [Status] => RSC-BL
    [ServiceID] => 9090
    [Price] => 3
)

LOG;

    private string $logDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logDir = sys_get_temp_dir() . '/backfill-rebills-test-' . uniqid();
        File::ensureDirectoryExists("{$this->logDir}/2026/08");
        File::put("{$this->logDir}/2026/08/notification.log", self::SAMPLE_LOG);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->logDir);
        Mockery::close();
        parent::tearDown();
    }

    private function mockOperatorRepository(): OperatorRepositoryInterface
    {
        $repo = Mockery::mock(OperatorRepositoryInterface::class);
        $repo->shouldReceive('getOperatorIdByCode')->with(42001)->andReturn(['id' => 4, 'code' => 42001]);

        return $repo;
    }

    private function mockMessageStatusRepository(): MessageStatusRepositoryInterface
    {
        $repo = Mockery::mock(MessageStatusRepositoryInterface::class);
        $repo->shouldReceive('getOrCreateMessageStatus')->with('RSC-BL')->andReturn(5);

        return $repo;
    }

    private function runCommand(array $extraOptions = []): \Illuminate\Testing\PendingCommand
    {
        return $this->artisan('idex:backfill-rebills', array_merge([
            '--since'   => '2026-08-01',
            '--until'   => '2026-08-31',
            '--log-dir' => $this->logDir,
        ], $extraOptions));
    }

    public function test_inserts_the_one_matching_untracked_rsc_bl_webhook(): void
    {
        $deliveryChargeRepo = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryChargeRepo->shouldReceive('findSessionIdForOperatorAtTime')
            ->with('966500000006', 4, '2026-08-01 02:39:14')
            ->andReturn('sess-1');

        $rebillRepo = Mockery::mock(RebillRepositoryInterface::class);
        $rebillRepo->shouldReceive('existsForSessionDateAndStatus')
            ->with('sess-1', '2026-08-01', 5)->andReturn(false);
        $rebillRepo->shouldReceive('createHistoricalRebill')
            ->with('966500000006', 'req-rsc-1', 'sess-1', 5, 2.0, '2026-08-01 02:39:14', 4)
            ->once()
            ->andReturn(1);

        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryChargeRepo);
        $this->app->instance(RebillRepositoryInterface::class, $rebillRepo);
        $this->app->instance(OperatorRepositoryInterface::class, $this->mockOperatorRepository());
        $this->app->instance(MessageStatusRepositoryInterface::class, $this->mockMessageStatusRepository());

        $this->runCommand()->assertExitCode(0);
    }

    public function test_skips_when_already_recorded(): void
    {
        $deliveryChargeRepo = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryChargeRepo->shouldReceive('findSessionIdForOperatorAtTime')->andReturn('sess-1');

        $rebillRepo = Mockery::mock(RebillRepositoryInterface::class);
        $rebillRepo->shouldReceive('existsForSessionDateAndStatus')->andReturn(true);
        $rebillRepo->shouldNotReceive('createHistoricalRebill');

        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryChargeRepo);
        $this->app->instance(RebillRepositoryInterface::class, $rebillRepo);
        $this->app->instance(OperatorRepositoryInterface::class, $this->mockOperatorRepository());
        $this->app->instance(MessageStatusRepositoryInterface::class, $this->mockMessageStatusRepository());

        $this->runCommand()->assertExitCode(0);
    }

    public function test_skips_when_no_matching_session_found(): void
    {
        $deliveryChargeRepo = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryChargeRepo->shouldReceive('findSessionIdForOperatorAtTime')->andReturn(null);

        $rebillRepo = Mockery::mock(RebillRepositoryInterface::class);
        $rebillRepo->shouldNotReceive('existsForSessionDateAndStatus');
        $rebillRepo->shouldNotReceive('createHistoricalRebill');

        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryChargeRepo);
        $this->app->instance(RebillRepositoryInterface::class, $rebillRepo);
        $this->app->instance(OperatorRepositoryInterface::class, $this->mockOperatorRepository());
        $this->app->instance(MessageStatusRepositoryInterface::class, $this->mockMessageStatusRepository());

        $this->runCommand()->assertExitCode(0);
    }

    public function test_dry_run_never_writes(): void
    {
        $deliveryChargeRepo = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryChargeRepo->shouldReceive('findSessionIdForOperatorAtTime')->andReturn('sess-1');

        $rebillRepo = Mockery::mock(RebillRepositoryInterface::class);
        $rebillRepo->shouldReceive('existsForSessionDateAndStatus')->andReturn(false);
        $rebillRepo->shouldNotReceive('createHistoricalRebill');

        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryChargeRepo);
        $this->app->instance(RebillRepositoryInterface::class, $rebillRepo);
        $this->app->instance(OperatorRepositoryInterface::class, $this->mockOperatorRepository());
        $this->app->instance(MessageStatusRepositoryInterface::class, $this->mockMessageStatusRepository());

        $this->runCommand(['--dry-run' => true])->assertExitCode(0);
    }

    public function test_fails_fast_for_an_unknown_operator_code(): void
    {
        $operatorRepo = Mockery::mock(OperatorRepositoryInterface::class);
        $operatorRepo->shouldReceive('getOperatorIdByCode')->with(99999)->andReturn(null);

        $rebillRepo = Mockery::mock(RebillRepositoryInterface::class);
        $rebillRepo->shouldNotReceive('createHistoricalRebill');

        $this->app->instance(OperatorRepositoryInterface::class, $operatorRepo);
        $this->app->instance(RebillRepositoryInterface::class, $rebillRepo);
        $this->app->instance(MessageStatusRepositoryInterface::class, $this->mockMessageStatusRepository());

        $this->runCommand(['--operator-code' => 99999])->assertExitCode(1);
    }
}
