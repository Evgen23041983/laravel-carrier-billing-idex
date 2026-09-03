<?php

namespace App\Console\Commands;

use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\MessageStatusRepositoryInterface;
use App\Repositories\Interfaces\OperatorRepositoryInterface;
use App\Repositories\Interfaces\RebillRepositoryInterface;
use App\Services\sub\IdexNotificationLogParser;
use App\Traits\LogsTrait;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class BackfillMissedRebills extends Command
{
    use LogsTrait;

    protected $signature = 'idex:backfill-rebills
        {--operator-code=42001 : IDEX OperatorID to backfill (STC = 42001)}
        {--status=RSC-BL : IDEX Status value to backfill}
        {--since=2026-08-01 : First calendar date (Y-m-d) to scan notification.log for}
        {--until= : Last calendar date (Y-m-d) to scan, inclusive; defaults to today}
        {--log-dir= : Base directory holding Y/m/notification.log files; defaults to storage/logs/custom/sub}
        {--dry-run : Report what would be inserted without writing anything}';

    protected $description = 'Replay notification.log to insert rebills for real IDEX webhooks that were '
        . 'received but never persisted (e.g. STC RSC-BL, 2026-08-01 to 2026-08-25) — safe to re-run, '
        . 'skips anything already recorded for that session/date/status';

    public function __construct(
        private readonly DeliveryChargeSMSRepositoryInterface $deliveryChargeSMSRepository,
        private readonly RebillRepositoryInterface $rebillRepository,
        private readonly OperatorRepositoryInterface $operatorRepository,
        private readonly MessageStatusRepositoryInterface $messageStatusRepository,
        private readonly IdexNotificationLogParser $logParser,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $operatorCode = (int) $this->option('operator-code');
        $statusName = $this->option('status');
        $since = CarbonImmutable::parse($this->option('since'))->startOfDay();
        $until = $this->option('until')
            ? CarbonImmutable::parse($this->option('until'))->endOfDay()
            : CarbonImmutable::now();
        $dryRun = (bool) $this->option('dry-run');

        $operatorData = $this->operatorRepository->getOperatorIdByCode($operatorCode);
        if (!$operatorData) {
            $this->error("Unknown operator code {$operatorCode}");

            return self::FAILURE;
        }
        $operatorId = (int) $operatorData['id'];
        $statusId = $this->messageStatusRepository->getOrCreateMessageStatus($statusName);

        // Virgin channels send RCS-BL instead of the documented RSC-BL for a successful
        // renewal (see ReportService::idexCallback) — match that raw log spelling too when
        // backfilling Virgin's RSC-BL history, but still record it under the canonical
        // RSC-BL status id so it's queried/reported the same as every other operator.
        $logStatusNames = [$statusName];
        if ($operatorCode === 42005 && $statusName === 'RSC-BL') {
            $logStatusNames[] = 'RCS-BL';
        }

        $logFiles = $this->logFilePaths($since, $until);
        $events = $this->logParser->parseFiles($logFiles);
        $this->info(sprintf(
            'Parsed %d log entries from %d file(s) (%s .. %s).',
            count($events), count($logFiles), $since->toDateString(), $until->toDateString(),
        ));

        $matched = 0;
        $inserted = 0;
        $duplicates = 0;
        $orphans = 0;

        foreach ($events as $event) {
            if ((int) $event['operatorId'] !== $operatorCode || !in_array($event['status'], $logStatusNames, true)) {
                continue;
            }
            if ($event['time']->lessThan($since) || $event['time']->greaterThan($until)) {
                continue;
            }
            $matched++;

            $eventTime = $event['time']->toDateTimeString();
            $sessionId = $this->deliveryChargeSMSRepository->findSessionIdForOperatorAtTime(
                $event['msisdn'],
                $operatorId,
                $eventTime,
            );

            if ($sessionId === null) {
                $orphans++;
                $this->saveLog(
                    "no {$statusName} session found for {$event['msisdn']} at {$eventTime}",
                    'idexBackfillRebills',
                    $event,
                );

                continue;
            }

            if ($this->rebillRepository->existsForSessionDateAndStatus($sessionId, $event['time']->toDateString(), $statusId)) {
                $duplicates++;

                continue;
            }

            if (!$dryRun) {
                $this->rebillRepository->createHistoricalRebill(
                    $event['msisdn'],
                    $event['requestId'],
                    $sessionId,
                    $statusId,
                    $event['price'],
                    $eventTime,
                    $operatorId,
                );
            }
            $inserted++;
        }

        $this->info(sprintf(
            '%d entries matched operator %d / %s. %d already recorded, %d had no matching session, %s %d rebill(s).',
            $matched,
            $operatorCode,
            $statusName,
            $duplicates,
            $orphans,
            $dryRun ? 'would insert' : 'inserted',
            $inserted,
        ));
        $this->saveLog('summary', 'idexBackfillRebills', [
            'operator_code' => $operatorCode,
            'status'        => $statusName,
            'since'         => $since->toDateString(),
            'until'         => $until->toDateString(),
            'dry_run'       => $dryRun,
            'matched'       => $matched,
            'duplicates'    => $duplicates,
            'orphans'       => $orphans,
            'inserted'      => $inserted,
        ]);

        return self::SUCCESS;
    }

    /**
     * @return string[]
     */
    private function logFilePaths(CarbonImmutable $since, CarbonImmutable $until): array
    {
        $base = $this->option('log-dir') ?: storage_path('logs/custom/sub');
        $paths = [];
        $cursor = $since->startOfMonth();
        $end = $until->startOfMonth();

        while ($cursor->lessThanOrEqualTo($end)) {
            $paths[] = "{$base}/{$cursor->format('Y')}/{$cursor->format('m')}/notification.log";
            $cursor = $cursor->addMonth();
        }

        return $paths;
    }
}
