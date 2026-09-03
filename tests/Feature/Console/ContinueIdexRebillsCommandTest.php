<?php

namespace Tests\Feature\Console;

use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\MessageStatusRepositoryInterface;
use App\Repositories\Interfaces\RebillRepositoryInterface;
use App\Services\sub\PinSubscribeService;
use Illuminate\Http\JsonResponse;
use Mockery;
use Tests\TestCase;

class ContinueIdexRebillsCommandTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function streakRow(array $overrides = []): array
    {
        return array_merge([
            'msisdn'           => '966500000001',
            'session_id'       => 'sess-1',
            'service_name'     => 'avocado',
            'last_amount'      => '2.00',
            'target_status_id' => 5,
            'operator_code'    => 42003,
        ], $overrides);
    }

    private function mockMessageStatusRepository(): MessageStatusRepositoryInterface
    {
        $messageStatusRepo = Mockery::mock(MessageStatusRepositoryInterface::class);
        $messageStatusRepo->shouldReceive('getOrCreateMessageStatus')->with('RSC-BL')->andReturn(5);
        $messageStatusRepo->shouldReceive('getOrCreateMessageStatus')->with('RFL-BL')->andReturn(6);
        $messageStatusRepo->shouldReceive('getOrCreateMessageStatus')->with('FSC-BL')->andReturn(3);
        $messageStatusRepo->shouldReceive('getOrCreateMessageStatus')->with('FSC-SB')->andReturn(7);

        return $messageStatusRepo;
    }

    public function test_writes_todays_rebill_when_still_active_and_not_yet_recorded(): void
    {
        $deliveryChargeRepo = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryChargeRepo->shouldReceive('getRenewalStreakSubscriptionsWithServiceData')
            ->with(5, 6, [3, 7], Mockery::type('string'), null)
            ->andReturn([$this->streakRow()]);

        $rebillRepo = Mockery::mock(RebillRepositoryInterface::class);
        $rebillRepo->shouldReceive('existsForSessionDateAndStatus')
            ->with('sess-1', Mockery::type('string'), 5)->andReturn(false);
        $rebillRepo->shouldReceive('createRebill')
            ->with('966500000001', Mockery::type('string'), 'sess-1', 5, '2.00', Mockery::type('string'), null)
            ->once()
            ->andReturn(1);

        $pinSubscribeService = Mockery::mock(PinSubscribeService::class);
        $pinSubscribeService->shouldReceive('querySubscription')
            ->once()
            ->andReturn(new JsonResponse([
                'subscriptions' => [
                    ['state' => 'ACTIVE'],
                ],
            ]));

        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryChargeRepo);
        $this->app->instance(RebillRepositoryInterface::class, $rebillRepo);
        $this->app->instance(PinSubscribeService::class, $pinSubscribeService);
        $this->app->instance(MessageStatusRepositoryInterface::class, $this->mockMessageStatusRepository());

        $this->artisan('idex:continue-rebills', ['--delay-ms' => 0])
            ->assertExitCode(0);
    }

    public function test_writes_todays_rebill_with_rfl_bl_status_when_last_known_status_is_a_failure(): void
    {
        $deliveryChargeRepo = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryChargeRepo->shouldReceive('getRenewalStreakSubscriptionsWithServiceData')
            ->with(5, 6, [3, 7], Mockery::type('string'), null)
            ->andReturn([$this->streakRow(['target_status_id' => 6])]);

        $rebillRepo = Mockery::mock(RebillRepositoryInterface::class);
        $rebillRepo->shouldReceive('existsForSessionDateAndStatus')
            ->with('sess-1', Mockery::type('string'), 6)->andReturn(false);
        $rebillRepo->shouldReceive('createRebill')
            ->with('966500000001', Mockery::type('string'), 'sess-1', 6, '2.00', Mockery::type('string'), null)
            ->once()
            ->andReturn(1);

        $pinSubscribeService = Mockery::mock(PinSubscribeService::class);
        $pinSubscribeService->shouldReceive('querySubscription')
            ->once()
            ->andReturn(new JsonResponse([
                'subscriptions' => [
                    ['state' => 'ACTIVE'],
                ],
            ]));

        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryChargeRepo);
        $this->app->instance(RebillRepositoryInterface::class, $rebillRepo);
        $this->app->instance(PinSubscribeService::class, $pinSubscribeService);
        $this->app->instance(MessageStatusRepositoryInterface::class, $this->mockMessageStatusRepository());

        $this->artisan('idex:continue-rebills', ['--delay-ms' => 0])
            ->assertExitCode(0);
    }

    public function test_writes_todays_rebill_as_rsc_bl_for_a_first_bill_only_subscription(): void
    {
        // No RSC-BL/RFL-BL webhook ever arrived, only a confirmed first bill (FSC-BL/FSC-SB) —
        // the repository seeds this as a target_status_id of RSC-BL(5).
        $deliveryChargeRepo = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryChargeRepo->shouldReceive('getRenewalStreakSubscriptionsWithServiceData')
            ->with(5, 6, [3, 7], Mockery::type('string'), null)
            ->andReturn([$this->streakRow(['last_amount' => '3.00', 'target_status_id' => 5])]);

        $rebillRepo = Mockery::mock(RebillRepositoryInterface::class);
        $rebillRepo->shouldReceive('existsForSessionDateAndStatus')
            ->with('sess-1', Mockery::type('string'), 5)->andReturn(false);
        $rebillRepo->shouldReceive('createRebill')
            ->with('966500000001', Mockery::type('string'), 'sess-1', 5, '3.00', Mockery::type('string'), null)
            ->once()
            ->andReturn(1);

        $pinSubscribeService = Mockery::mock(PinSubscribeService::class);
        $pinSubscribeService->shouldReceive('querySubscription')
            ->once()
            ->andReturn(new JsonResponse([
                'subscriptions' => [
                    ['state' => 'ACTIVE'],
                ],
            ]));

        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryChargeRepo);
        $this->app->instance(RebillRepositoryInterface::class, $rebillRepo);
        $this->app->instance(PinSubscribeService::class, $pinSubscribeService);
        $this->app->instance(MessageStatusRepositoryInterface::class, $this->mockMessageStatusRepository());

        $this->artisan('idex:continue-rebills', ['--delay-ms' => 0])
            ->assertExitCode(0);
    }

    public function test_skips_when_no_longer_active(): void
    {
        $deliveryChargeRepo = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryChargeRepo->shouldReceive('getRenewalStreakSubscriptionsWithServiceData')
            ->with(5, 6, [3, 7], Mockery::type('string'), null)
            ->andReturn([$this->streakRow()]);

        $rebillRepo = Mockery::mock(RebillRepositoryInterface::class);
        $rebillRepo->shouldNotReceive('existsForSessionDateAndStatus');
        $rebillRepo->shouldNotReceive('createRebill');

        $pinSubscribeService = Mockery::mock(PinSubscribeService::class);
        $pinSubscribeService->shouldReceive('querySubscription')
            ->once()
            ->andReturn(new JsonResponse([
                'subscriptions' => [
                    ['state' => 'SUSPENDED'],
                ],
            ]));

        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryChargeRepo);
        $this->app->instance(RebillRepositoryInterface::class, $rebillRepo);
        $this->app->instance(PinSubscribeService::class, $pinSubscribeService);
        $this->app->instance(MessageStatusRepositoryInterface::class, $this->mockMessageStatusRepository());

        $this->artisan('idex:continue-rebills', ['--delay-ms' => 0])
            ->assertExitCode(0);
    }

    public function test_falls_back_to_last_known_status_when_subscriptions_list_is_empty(): void
    {
        // subscribe/query returning HTTP 200 with an empty `subscriptions` list is IDEX telling
        // us nothing, not confirming the subscription is inactive — the same broken-response
        // signature already known for Virgin's channel. With no confirmed liveness signal either
        // way, this must still write using the last known webhook status, not get silently and
        // permanently skipped over a bad API response.
        $deliveryChargeRepo = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryChargeRepo->shouldReceive('getRenewalStreakSubscriptionsWithServiceData')
            ->with(5, 6, [3, 7], Mockery::type('string'), null)
            ->andReturn([$this->streakRow()]);

        $rebillRepo = Mockery::mock(RebillRepositoryInterface::class);
        $rebillRepo->shouldReceive('existsForSessionDateAndStatus')
            ->with('sess-1', Mockery::type('string'), 5)->andReturn(false);
        $rebillRepo->shouldReceive('createRebill')
            ->with('966500000001', Mockery::type('string'), 'sess-1', 5, '2.00', Mockery::type('string'), null)
            ->once()
            ->andReturn(1);

        $pinSubscribeService = Mockery::mock(PinSubscribeService::class);
        $pinSubscribeService->shouldReceive('querySubscription')
            ->once()
            ->andReturn(new JsonResponse(['subscriptions' => []]));

        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryChargeRepo);
        $this->app->instance(RebillRepositoryInterface::class, $rebillRepo);
        $this->app->instance(PinSubscribeService::class, $pinSubscribeService);
        $this->app->instance(MessageStatusRepositoryInterface::class, $this->mockMessageStatusRepository());

        $this->artisan('idex:continue-rebills', ['--delay-ms' => 0])
            ->assertExitCode(0);
    }

    public function test_falls_back_to_last_known_status_when_subscribe_query_errors(): void
    {
        // A hard API error (non-200) is the same "no definitive answer" case as an empty
        // subscriptions list — fall back to the last known status and write rather than skip.
        $deliveryChargeRepo = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryChargeRepo->shouldReceive('getRenewalStreakSubscriptionsWithServiceData')
            ->with(5, 6, [3, 7], Mockery::type('string'), null)
            ->andReturn([$this->streakRow()]);

        $rebillRepo = Mockery::mock(RebillRepositoryInterface::class);
        $rebillRepo->shouldReceive('existsForSessionDateAndStatus')
            ->with('sess-1', Mockery::type('string'), 5)->andReturn(false);
        $rebillRepo->shouldReceive('createRebill')
            ->with('966500000001', Mockery::type('string'), 'sess-1', 5, '2.00', Mockery::type('string'), null)
            ->once()
            ->andReturn(1);

        $pinSubscribeService = Mockery::mock(PinSubscribeService::class);
        $pinSubscribeService->shouldReceive('querySubscription')
            ->once()
            ->andReturn(new JsonResponse(['status' => 'error', 'statusText' => 'Internal error'], 500));

        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryChargeRepo);
        $this->app->instance(RebillRepositoryInterface::class, $rebillRepo);
        $this->app->instance(PinSubscribeService::class, $pinSubscribeService);
        $this->app->instance(MessageStatusRepositoryInterface::class, $this->mockMessageStatusRepository());

        $this->artisan('idex:continue-rebills', ['--delay-ms' => 0])
            ->assertExitCode(0);
    }

    public function test_skips_when_already_recorded_today(): void
    {
        $deliveryChargeRepo = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryChargeRepo->shouldReceive('getRenewalStreakSubscriptionsWithServiceData')
            ->with(5, 6, [3, 7], Mockery::type('string'), null)
            ->andReturn([$this->streakRow()]);

        $rebillRepo = Mockery::mock(RebillRepositoryInterface::class);
        $rebillRepo->shouldReceive('existsForSessionDateAndStatus')
            ->with('sess-1', Mockery::type('string'), 5)->andReturn(true);
        $rebillRepo->shouldNotReceive('createRebill');

        $pinSubscribeService = Mockery::mock(PinSubscribeService::class);
        $pinSubscribeService->shouldReceive('querySubscription')
            ->once()
            ->andReturn(new JsonResponse([
                'subscriptions' => [
                    ['state' => 'ACTIVE'],
                ],
            ]));

        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryChargeRepo);
        $this->app->instance(RebillRepositoryInterface::class, $rebillRepo);
        $this->app->instance(PinSubscribeService::class, $pinSubscribeService);
        $this->app->instance(MessageStatusRepositoryInterface::class, $this->mockMessageStatusRepository());

        $this->artisan('idex:continue-rebills', ['--delay-ms' => 0])
            ->assertExitCode(0);
    }

    public function test_writes_and_flags_zero_last_amount(): void
    {
        $deliveryChargeRepo = Mockery::mock(DeliveryChargeSMSRepositoryInterface::class);
        $deliveryChargeRepo->shouldReceive('getRenewalStreakSubscriptionsWithServiceData')
            ->with(5, 6, [3, 7], Mockery::type('string'), null)
            ->andReturn([$this->streakRow(['last_amount' => 0])]);

        $rebillRepo = Mockery::mock(RebillRepositoryInterface::class);
        $rebillRepo->shouldReceive('existsForSessionDateAndStatus')
            ->with('sess-1', Mockery::type('string'), 5)->andReturn(false);
        $rebillRepo->shouldReceive('createRebill')
            ->with('966500000001', Mockery::type('string'), 'sess-1', 5, 0, Mockery::type('string'), null)
            ->once()
            ->andReturn(1);

        $pinSubscribeService = Mockery::mock(PinSubscribeService::class);
        $pinSubscribeService->shouldReceive('querySubscription')
            ->once()
            ->andReturn(new JsonResponse([
                'subscriptions' => [
                    ['state' => 'ACTIVE'],
                ],
            ]));

        $this->app->instance(DeliveryChargeSMSRepositoryInterface::class, $deliveryChargeRepo);
        $this->app->instance(RebillRepositoryInterface::class, $rebillRepo);
        $this->app->instance(PinSubscribeService::class, $pinSubscribeService);
        $this->app->instance(MessageStatusRepositoryInterface::class, $this->mockMessageStatusRepository());

        $this->artisan('idex:continue-rebills', ['--delay-ms' => 0])
            ->assertExitCode(0);
    }
}
