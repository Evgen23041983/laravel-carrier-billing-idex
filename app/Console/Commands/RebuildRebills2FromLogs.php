<?php

namespace App\Console\Commands;

use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\MessageStatusRepositoryInterface;
use App\Repositories\Interfaces\OperatorRepositoryInterface;
use App\Repositories\Interfaces\Rebill2RepositoryInterface;
use App\Repositories\Interfaces\RebillRepositoryInterface;
use App\Services\sub\IdexNotificationLogParser;
use App\Support\Idex\RebillGapCalculator;
use App\Support\Idex\RebillLogStreakBuilder;
use App\Traits\LogsTrait;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class RebuildRebills2FromLogs extends Command
{
    use LogsTrait;

    protected $signature = 'idex:rebuild-rebills2
        {--since=2026-05-01 : First calendar date (Y-m-d) of notification.log files to scan}
        {--log-dir= : Base directory holding Y/m/notification.log files; defaults to storage/logs/custom/sub}
        {--ignore-rebills-check : Do not skip days already present in the rebills table; dedup only against rebills2. Ignored when --target=rebills, which always dedups against rebills itself}
        {--include-stc : Include STC (operator code 42001) in synthesis; excluded by default because STC\'s own reported renewal counts don\'t match their admin panel}
        {--target=rebills2 : Where to write reconstructed rows — rebills2 (default, safe — never touches the live table) or rebills (writes real continuation rows into the live table, tagged message_id logfill:<date>)}';

    protected $description = 'Rebuild continuation rows from notification.log alone, time-correctly '
        . '(no live subscribe/query call): reconstruct daily RSC-BL/RFL-BL continuation rows for '
        . 'every subscription (active or churned), for every day IDEX did not repeat a webhook '
        . 'because the status had not changed. Writes to rebills2 by default, or directly to '
        . 'rebills with --target=rebills. Safe to re-run — skips anything already present for that '
        . 'session/date in the target table (and in rebills too, unless --ignore-rebills-check).';

    public function __construct(
        private readonly IdexNotificationLogParser $logParser,
        private readonly DeliveryChargeSMSRepositoryInterface $deliveryChargeSMSRepository,
        private readonly OperatorRepositoryInterface $operatorRepository,
        private readonly MessageStatusRepositoryInterface $messageStatusRepository,
        private readonly RebillRepositoryInterface $rebillRepository,
        private readonly Rebill2RepositoryInterface $rebill2Repository,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $target = $this->option('target');
        if (!in_array($target, ['rebills', 'rebills2'], true)) {
            $this->error("Invalid --target={$target}; must be 'rebills' or 'rebills2'.");

            return self::FAILURE;
        }

        $since = CarbonImmutable::parse($this->option('since'));
        $today = CarbonImmutable::now();

        $rscBlStatusId = $this->messageStatusRepository->getOrCreateMessageStatus('RSC-BL');
        $rflBlStatusId = $this->messageStatusRepository->getOrCreateMessageStatus('RFL-BL');

        $events = $this->logParser->parseFiles($this->logFilePaths($since, $today));
        $this->info(sprintf('Parsed %d log events.', count($events)));

        $segments = RebillLogStreakBuilder::buildSegments($events, (bool) $this->option('include-stc'));
        $this->info(sprintf('Built %d outcome segments.', count($segments)));

        $sessionsByKey = $this->loadSessionMap($since);
        $operatorIdCache = [];

        $written = 0;
        $skippedNoSession = 0;
        $skippedDuplicate = 0;

        $ignoreRebillsCheck = (bool) $this->option('ignore-rebills-check');

        foreach ($segments as $segment) {
            $result = $this->processSegment(
                $segment,
                $sessionsByKey,
                $operatorIdCache,
                $rscBlStatusId,
                $rflBlStatusId,
                $today,
                $ignoreRebillsCheck,
                $target,
            );
            $written += $result['written'];
            $skippedNoSession += $result['no_session'] ? 1 : 0;
            $skippedDuplicate += $result['duplicates'];
        }

        $this->info(sprintf(
            'Done. Wrote %d rows, %d segments had no resolvable session, %d rows already present.',
            $written,
            $skippedNoSession,
            $skippedDuplicate,
        ));
        $this->saveLog('summary', 'idexRebuildRebills2', [
            'written'    => $written,
            'no_session' => $skippedNoSession,
            'duplicates' => $skippedDuplicate,
        ]);

        return self::SUCCESS;
    }

    /**
     * @return array{written: int, no_session: bool, duplicates: int}
     */
    private function processSegment(
        array $segment,
        array $sessionsByKey,
        array &$operatorIdCache,
        int $rscBlStatusId,
        int $rflBlStatusId,
        CarbonImmutable $today,
        bool $ignoreRebillsCheck,
        string $target,
    ): array {
        $rawOperatorCode = $segment['operatorId'];

        if (!array_key_exists($rawOperatorCode, $operatorIdCache)) {
            $operatorData = $this->operatorRepository->getOperatorIdByCode($rawOperatorCode);
            $operatorIdCache[$rawOperatorCode] = $operatorData ? (int) $operatorData['id'] : null;
        }
        $internalOperatorId = $operatorIdCache[$rawOperatorCode];

        if ($internalOperatorId === null) {
            $this->saveLog(
                "unknown operator code {$rawOperatorCode}",
                'idexRebuildRebills2',
                $segment,
            );

            return ['written' => 0, 'no_session' => true, 'duplicates' => 0];
        }

        $sessionId = $this->deliveryChargeSMSRepository->findSessionIdForOperatorAtTime(
            $segment['msisdn'],
            $internalOperatorId,
            $segment['eventTime']->toDateTimeString(),
        );

        if ($sessionId === null) {
            $this->saveLog(
                "no session found for {$segment['msisdn']} at {$segment['eventTime']->toDateTimeString()}",
                'idexRebuildRebills2',
                $segment,
            );

            return ['written' => 0, 'no_session' => true, 'duplicates' => 0];
        }

        $session = $sessionsByKey[$sessionId] ?? null;
        $unsubscribedDate = ($session && $session['unsubscription_time'])
            ? CarbonImmutable::parse($session['unsubscription_time'])
            : null;

        $lastKnownDate = $segment['eventTime'];
        $lastRenewalDate = $segment['boundDate'] !== null
            ? CarbonImmutable::parse($segment['boundDate'])->subDay()
            : $today;

        $missingDates = RebillGapCalculator::missingDates($lastKnownDate, $lastRenewalDate, $unsubscribedDate, $today);

        $statusId = $segment['outcome'] === 'success' ? $rscBlStatusId : $rflBlStatusId;
        $written = 0;
        $duplicates = 0;

        $operatorIdForWrite = $session['id_operator_code'] ?? $internalOperatorId;
        $clickIdForWrite = $session['id_click_id'] ?? null;

        foreach ($missingDates as $date) {
            $dateString = $date->toDateString();

            if ($target === 'rebills') {
                // Writing directly into the live table — dedup against rebills itself is
                // mandatory here (not optional via --ignore-rebills-check, which only makes sense
                // when the write target is the separate rebills2 table).
                if ($this->rebillRepository->existsForSessionDateAndStatus($sessionId, $dateString, $statusId)) {
                    $duplicates++;

                    continue;
                }
            } else {
                // Skip a day the live rebills table already has for this exact session/status —
                // either a real webhook, or a prior ad-hoc backfill (production-tagged
                // message_id LIKE 'logfill:%') — so this reconstruction doesn't duplicate it.
                // --ignore-rebills-check bypasses this for a one-off full reconstruction from logs
                // alone.
                if (!$ignoreRebillsCheck
                    && $this->rebillRepository->existsForSessionDateAndStatus($sessionId, $dateString, $statusId)) {
                    $duplicates++;

                    continue;
                }
                if ($this->rebill2Repository->existsForSessionAndDate($sessionId, $dateString)) {
                    $duplicates++;

                    continue;
                }
            }

            $rebillTime = $date->setTimeFromTimeString($segment['eventTime']->toTimeString());

            if ($target === 'rebills') {
                $this->rebillRepository->createHistoricalRebill(
                    $segment['msisdn'],
                    'logfill:' . $dateString,
                    $sessionId,
                    $statusId,
                    $segment['amount'],
                    $rebillTime->toDateTimeString(),
                    $operatorIdForWrite,
                    $clickIdForWrite,
                    false,
                );
            } else {
                $this->rebill2Repository->createRebill(
                    $segment['msisdn'],
                    $sessionId,
                    $statusId,
                    $segment['amount'],
                    $rebillTime->toDateTimeString(),
                    $operatorIdForWrite,
                    $clickIdForWrite,
                    false,
                    'log-rebuild:' . $dateString,
                );
            }

            $written++;
        }

        return ['written' => $written, 'no_session' => false, 'duplicates' => $duplicates];
    }

    /**
     * @return array<string, array{id_operator_code:int, id_click_id:?int, unsubscription_time:?string}>
     */
    private function loadSessionMap(CarbonImmutable $since): array
    {
        $rows = $this->deliveryChargeSMSRepository->getSubscribedSinceWithServiceData($since->toDateString());
        $map = [];
        foreach ($rows as $row) {
            $map[$row['session_id']] = $row;
        }

        return $map;
    }

    /**
     * @return string[]
     */
    private function logFilePaths(CarbonImmutable $since, CarbonImmutable $today): array
    {
        $base = $this->option('log-dir') ?: storage_path('logs/custom/sub');
        $paths = [];
        $cursor = $since->startOfMonth();
        $end = $today->startOfMonth();

        while ($cursor->lessThanOrEqualTo($end)) {
            $paths[] = "{$base}/{$cursor->format('Y')}/{$cursor->format('m')}/notification.log";
            $cursor = $cursor->addMonth();
        }

        return $paths;
    }
}
