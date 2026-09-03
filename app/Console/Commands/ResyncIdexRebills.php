<?php

namespace App\Console\Commands;

use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\Rebill2RepositoryInterface;
use App\Repositories\Interfaces\RebillRepositoryInterface;
use App\Services\sub\IdexNotificationLogParser;
use App\Services\sub\PinSubscribeService;
use App\Support\Idex\RebillGapCalculator;
use App\Traits\LogsTrait;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Http\Request;

class ResyncIdexRebills extends Command
{
    use LogsTrait;

    protected $signature = 'idex:resync-rebills {--since=2026-08-01} {--delay-ms=250}';
    protected $description = 'Fill missing IDEX renewal (RSC-BL) rebills into rebills2 using the Query Subscription API';

    private const RSC_BL_STATUS_ID = 5;
    private const KNOWN_STATUSES = ['RSC-BL', 'RFL-BL', 'BLD-SB'];

    public function __construct(
        private readonly DeliveryChargeSMSRepositoryInterface $deliveryChargeSMSRepository,
        private readonly RebillRepositoryInterface $rebillRepository,
        private readonly Rebill2RepositoryInterface $rebill2Repository,
        private readonly PinSubscribeService $pinSubscribeService,
        private readonly IdexNotificationLogParser $logParser,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $since = $this->option('since');
        $delayMs = (int) $this->option('delay-ms');

        $rows = $this->deliveryChargeSMSRepository->getSubscribedSinceWithServiceData($since);
        $this->info(sprintf('Found %d subscriptions since %s', count($rows), $since));

        $logEvents = $this->logParser->parseFiles($this->logFilePaths($since));
        $medianPrices = $this->logParser->medianPriceByChannel($logEvents);

        $today = CarbonImmutable::now();
        $totalInserted = 0;
        $totalSkipped = 0;

        foreach ($rows as $row) {
            $result = $this->processRow($row, $logEvents, $medianPrices, $today);
            $totalInserted += $result['inserted'];
            $totalSkipped += $result['skipped'] ? 1 : 0;

            if ($delayMs > 0) {
                usleep($delayMs * 1000);
            }
        }

        $this->info(sprintf('Done. Inserted %d rebills2 rows, skipped %d subscriptions.', $totalInserted, $totalSkipped));
        $this->saveLog('summary', 'idexResync', ['inserted' => $totalInserted, 'skipped' => $totalSkipped]);

        return self::SUCCESS;
    }

    /**
     * @return array{inserted: int, skipped: bool}
     */
    private function processRow(array $row, array $logEvents, array $medianPrices, CarbonImmutable $today): array
    {
        $msisdn = $row['msisdn'];

        $request = Request::create('/', 'GET', [
            'service' => $row['service_name'],
            'msisdn'  => $msisdn,
        ]);

        $response = $this->pinSubscribeService->querySubscription($request);
        $data = $response->getData(true);
        $subscriptions = $data['subscriptions'] ?? [];

        if (empty($subscriptions)) {
            $this->saveLog("no subscription data for {$msisdn}", 'idexResync', $data);
            return ['inserted' => 0, 'skipped' => true];
        }

        $current = $subscriptions[0];
        if (($current['state'] ?? null) !== 'ACTIVE' || empty($current['lastRenewalDate'])) {
            $this->saveLog("not active or no lastRenewalDate for {$msisdn}", 'idexResync', $current);
            return ['inserted' => 0, 'skipped' => true];
        }

        $lastRenewalDate = CarbonImmutable::parse($current['lastRenewalDate']);
        $lastKnownDate = $this->resolveLastKnownDate($row, $logEvents);
        $unsubscribedDate = $row['unsubscription_time']
            ? CarbonImmutable::parse($row['unsubscription_time'])
            : null;

        $missingDates = RebillGapCalculator::missingDates($lastKnownDate, $lastRenewalDate, $unsubscribedDate, $today);
        $amount = $medianPrices[$row['channel_id']] ?? 0.0;
        $inserted = 0;

        foreach ($missingDates as $date) {
            $rebillDateString = $date->toDateString();
            if ($this->rebill2Repository->existsForSessionAndDate($row['session_id'], $rebillDateString)) {
                continue;
            }

            $rebillTime = $date->setTimeFromTimeString($lastRenewalDate->toTimeString());

            $this->rebill2Repository->createRebill(
                $msisdn,
                $row['session_id'],
                self::RSC_BL_STATUS_ID,
                $amount,
                $rebillTime->toDateTimeString(),
                $row['id_operator_code'],
                $row['id_click_id'],
                false,
            );

            $inserted++;
        }

        $this->saveLog("processed {$msisdn}", 'idexResync', [
            'lastKnownDate'   => $lastKnownDate->toDateTimeString(),
            'lastRenewalDate' => $lastRenewalDate->toDateTimeString(),
            'inserted'        => $inserted,
        ]);

        return ['inserted' => $inserted, 'skipped' => false];
    }

    private function resolveLastKnownDate(array $row, array $logEvents): CarbonImmutable
    {
        $latest = CarbonImmutable::parse($row['subscription_time']);

        $lastRebillTime = $this->rebillRepository->getLastRebillTime($row['session_id']);
        if ($lastRebillTime !== null) {
            $candidate = CarbonImmutable::parse($lastRebillTime);
            $latest = $candidate->greaterThan($latest) ? $candidate : $latest;
        }

        $lastLogEvent = $this->logParser->latestEventTime($logEvents, $row['msisdn'], self::KNOWN_STATUSES);
        if ($lastLogEvent !== null) {
            $candidate = CarbonImmutable::instance($lastLogEvent);
            $latest = $candidate->greaterThan($latest) ? $candidate : $latest;
        }

        return $latest;
    }

    /**
     * @return string[]
     */
    private function logFilePaths(string $since): array
    {
        $start = CarbonImmutable::parse($since)->startOfMonth();
        $end = CarbonImmutable::now()->startOfMonth();
        $base = storage_path('logs/custom/sub');

        $paths = [];
        $cursor = $start;
        while ($cursor->lessThanOrEqualTo($end)) {
            $paths[] = "{$base}/{$cursor->format('Y')}/{$cursor->format('m')}/notification.log";
            $cursor = $cursor->addMonth();
        }

        return $paths;
    }
}
