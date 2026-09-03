<?php

namespace Tests\Feature\Console;

use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\Rebill2RepositoryInterface;
use App\Repositories\Interfaces\RebillRepositoryInterface;
use App\Services\sub\PinSubscribeService;
use Illuminate\Http\JsonResponse;
use Mockery;
use Tests\TestCase;

class ResyncIdexRebillsCommandTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function subscribedRow(array $overrides = []): array
    {
        return array_merge([
            'id'                   => 1,
            'msisdn'               => '966500000001',
            'session_id'           => 'sess-1',
            'id_operator_code'     => 3,
            'id_click_id'          => 10,
            'subscription_time'    => '2026-08-01 00:00:00',
            'unsubscription_time'  => null,
            'channel_id'           => '200001',
            'username'             => 'idex_user',
            'password'             => 'idex_pass',
            'service_name'         => 'avocado',
        ], $overrides);
    }

    public function test_inserts_one_row_per_missed_day(): void
    {
        $deliveryChargeRepo = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryChargeRepo->shouldReceive('getSubscribedSinceWithServiceData')
            ->with('2026-08-01')
            ->andReturn([$this->subscribedRow()]);

        $rebillRepo = Mockery::mock(RebillRepositoryInterface::class);
        $rebillRepo->shouldReceive('getLastRebillTime')->with('sess-1')->andReturn('2026-08-01 02:00:00');

        $rebill2Repo = Mockery::mock(Rebill2RepositoryInterface::class);
        $rebill2Repo->shouldReceive('existsForSessionAndDate')->andReturn(false);
        $rebill2Repo->shouldReceive('createRebill')
            ->with('966500000001', 'sess-1', 5, Mockery::type('float'), Mockery::type('string'), 3, 10, false)
            ->twice()
            ->andReturn(1);

        $pinSubscribeService = Mockery::mock(PinSubscribeService::class);
        $pinSubscribeService->shouldReceive('querySubscription')
            ->once()
            ->andReturn(new JsonResponse([
                'subscriptions' => [
                    ['state' => 'ACTIVE', 'lastRenewalDate' => '2026-08-03T10:00:00'],
                ],
            ]));

        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryChargeRepo);
        $this->app->instance(RebillRepositoryInterface::class, $rebillRepo);
        $this->app->instance(Rebill2RepositoryInterface::class, $rebill2Repo);
        $this->app->instance(PinSubscribeService::class, $pinSubscribeService);

        $this->artisan('idex:resync-rebills', ['--since' => '2026-08-01', '--delay-ms' => 0])
            ->assertExitCode(0);
    }

    public function test_skips_when_subscription_state_is_not_active(): void
    {
        $deliveryChargeRepo = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryChargeRepo->shouldReceive('getSubscribedSinceWithServiceData')
            ->andReturn([$this->subscribedRow()]);

        $rebillRepo = Mockery::mock(RebillRepositoryInterface::class);
        $rebillRepo->shouldReceive('getLastRebillTime')->andReturn(null);

        $rebill2Repo = Mockery::mock(Rebill2RepositoryInterface::class);
        $rebill2Repo->shouldNotReceive('createRebill');

        $pinSubscribeService = Mockery::mock(PinSubscribeService::class);
        $pinSubscribeService->shouldReceive('querySubscription')
            ->once()
            ->andReturn(new JsonResponse([
                'subscriptions' => [
                    ['state' => 'SUSPENDED', 'lastRenewalDate' => '2026-08-03T10:00:00'],
                ],
            ]));

        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryChargeRepo);
        $this->app->instance(RebillRepositoryInterface::class, $rebillRepo);
        $this->app->instance(Rebill2RepositoryInterface::class, $rebill2Repo);
        $this->app->instance(PinSubscribeService::class, $pinSubscribeService);

        $this->artisan('idex:resync-rebills', ['--since' => '2026-08-01', '--delay-ms' => 0])
            ->assertExitCode(0);
    }

    public function test_skips_dates_that_already_exist_in_rebills2(): void
    {
        $deliveryChargeRepo = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryChargeRepo->shouldReceive('getSubscribedSinceWithServiceData')
            ->andReturn([$this->subscribedRow()]);

        $rebillRepo = Mockery::mock(RebillRepositoryInterface::class);
        $rebillRepo->shouldReceive('getLastRebillTime')->andReturn('2026-08-01 02:00:00');

        $rebill2Repo = Mockery::mock(Rebill2RepositoryInterface::class);
        $rebill2Repo->shouldReceive('existsForSessionAndDate')->andReturn(true);
        $rebill2Repo->shouldNotReceive('createRebill');

        $pinSubscribeService = Mockery::mock(PinSubscribeService::class);
        $pinSubscribeService->shouldReceive('querySubscription')
            ->once()
            ->andReturn(new JsonResponse([
                'subscriptions' => [
                    ['state' => 'ACTIVE', 'lastRenewalDate' => '2026-08-03T10:00:00'],
                ],
            ]));

        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryChargeRepo);
        $this->app->instance(RebillRepositoryInterface::class, $rebillRepo);
        $this->app->instance(Rebill2RepositoryInterface::class, $rebill2Repo);
        $this->app->instance(PinSubscribeService::class, $pinSubscribeService);

        $this->artisan('idex:resync-rebills', ['--since' => '2026-08-01', '--delay-ms' => 0])
            ->assertExitCode(0);
    }
}
