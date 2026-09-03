<?php

namespace App\Console\Commands;

use App\Repositories\Interfaces\DeliveryChargeSMSRepositoryInterface;
use App\Repositories\Interfaces\MessageStatusRepositoryInterface;
use App\Repositories\Interfaces\RebillRepositoryInterface;
use App\Services\sub\PinSubscribeService;
use App\Traits\LogsTrait;
use Illuminate\Console\Command;
use Illuminate\Http\Request;

class ContinueIdexRebills extends Command
{
    use LogsTrait;

    protected $signature = 'idex:continue-rebills
        {--delay-ms=250}
        {--date= : Calendar date (Y-m-d) to write the continuation for; defaults to today. Use to retroactively fill a day the cron missed}
        {--operator-code= : Limit to one IDEX OperatorID (e.g. 42005 = Virgin); defaults to all operators}';
    protected $description = 'Write a synthetic rebill for a given day (today by default) for every subscription whose last known status (a successful renewal, a failed renewal, or a first bill with no renewal webhook yet) is still unchanged, per IDEX not repeating a webhook for an unchanged status';

    private const OUTCOME_WRITTEN = 'written';
    private const OUTCOME_NOT_ACTIVE = 'not_active';

    // Virgin (Evina channel 200002) — IDEX's subscribe/query returns an empty {} for every
    // Virgin subscriber regardless of real, confirmed-active subscriptions (verified against
    // Mobily's channel with the same credentials, which returns real data). The liveness gate
    // is unusable for this operator until IDEX fixes it on their side, so we skip it here and
    // trust the last known webhook status instead, per IDEX only sending a webhook on an actual
    // status change.
    private const OPERATOR_CODE_VIRGIN = 42005;

    public function __construct(
        private readonly DeliveryChargeSMSRepositoryInterface $deliveryChargeSMSRepository,
        private readonly RebillRepositoryInterface $rebillRepository,
        private readonly PinSubscribeService $pinSubscribeService,
        private readonly MessageStatusRepositoryInterface $messageStatusRepository,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $delayMs = (int) $this->option('delay-ms');
        $operatorCode = $this->option('operator-code') !== null ? (int) $this->option('operator-code') : null;

        // Resolve the per-database ids the same way ReportService does, instead of hardcoding
        // them, since these ids can differ across databases.
        $rscBlStatusId = $this->messageStatusRepository->getOrCreateMessageStatus('RSC-BL');
        $rflBlStatusId = $this->messageStatusRepository->getOrCreateMessageStatus('RFL-BL');
        $firstBillStatusIds = [
            $this->messageStatusRepository->getOrCreateMessageStatus('FSC-BL'),
            $this->messageStatusRepository->getOrCreateMessageStatus('FSC-SB'),
        ];

        // Freeze "today"/"now" once per run so a run that crosses midnight doesn't hand out
        // tomorrow's date to later rows while the selection query already fixed "today" once.
        // --date lets this be re-run for a past calendar day the cron missed (e.g. an outage) —
        // the streak query below is date-aware so it reconstructs the state as of that day, not
        // today's.
        $today = $this->option('date') ?: now()->toDateString();
        $writeTime = $this->option('date') ? "{$today} 23:59:00" : now()->toDateTimeString();

        $rows = $this->deliveryChargeSMSRepository->getRenewalStreakSubscriptionsWithServiceData(
            $rscBlStatusId,
            $rflBlStatusId,
            $firstBillStatusIds,
            $today,
            $operatorCode,
        );
        $this->info(sprintf('Found %d renewal streak subscriptions to check', count($rows)));

        $written = 0;
        $notActive = 0;
        $noApiAnswer = 0;

        foreach ($rows as $row) {
            $outcome = $this->processRow($row, $today, $writeTime, $noApiAnswer);

            match ($outcome) {
                self::OUTCOME_WRITTEN => $written++,
                default => $notActive++,
            };

            if ($delayMs > 0) {
                usleep($delayMs * 1000);
            }
        }

        $this->info(sprintf(
            'Done. Wrote %d rebills (%d without a confirmed liveness check), %d not active/skipped.',
            $written,
            $noApiAnswer,
            $notActive,
        ));
        $this->saveLog('summary', 'idexContinueRebills', [
            'written'       => $written,
            'not_active'    => $notActive,
            'no_api_answer' => $noApiAnswer,
        ]);

        return self::SUCCESS;
    }

    private function processRow(array $row, string $today, string $writeTime, int &$noApiAnswer): string
    {
        $msisdn = $row['msisdn'];
        $targetStatusId = (int) $row['target_status_id'];
        $isVirgin = (int) $row['operator_code'] === self::OPERATOR_CODE_VIRGIN;

        if (!$isVirgin) {
            $request = Request::create('/', 'GET', [
                'service' => $row['service_name'],
                'msisdn'  => $msisdn,
            ]);

            $response = $this->pinSubscribeService->querySubscription($request);
            $data = $response->getData(true);
            $subscriptions = $response->getStatusCode() === 200 ? ($data['subscriptions'] ?? []) : [];

            // No definitive answer — either a hard API error (non-200) or a 200 with an empty
            // `subscriptions` list (IDEX's known empty-response bug, see OPERATOR_CODE_VIRGIN
            // above). Either way we have no confirmed liveness signal, so fall back to the last
            // known webhook status instead of silently killing a real subscriber's continuation
            // streak over a bad API response.
            if ($response->getStatusCode() !== 200 || empty($subscriptions)) {
                $noApiAnswer++;
                $this->saveLog(
                    "query subscription gave no definitive answer for {$msisdn} (status {$response->getStatusCode()}), trusting last known status",
                    'idexContinueRebills',
                    $data,
                );
            } elseif (($subscriptions[0]['state'] ?? null) !== 'ACTIVE') {
                // "Still active per IDEX" is only a liveness check (the subscription hasn't
                // silently churned without a BLD-SB webhook) — it does not override which status
                // to continue with. That's decided purely by the last known webhook (or
                // first-bill) status, mirroring IDEX only sending a webhook on an actual status
                // change.
                $this->saveLog("not active, skipping continuation for {$msisdn}", 'idexContinueRebills', $data);

                return self::OUTCOME_NOT_ACTIVE;
            }
        }

        if ($this->rebillRepository->existsForSessionDateAndStatus($row['session_id'], $today, $targetStatusId)) {
            return self::OUTCOME_NOT_ACTIVE;
        }

        if (empty($row['last_amount'])) {
            $this->saveLog(
                "last_amount is zero/missing for {$msisdn}, writing anyway but flagging",
                'idexContinueRebills',
                ['session_id' => $row['session_id'], 'last_amount' => $row['last_amount']],
            );
        }

        $this->rebillRepository->createRebill(
            $msisdn,
            'auto:' . $today,
            $row['session_id'],
            $targetStatusId,
            $row['last_amount'],
            $writeTime,
            isset($row['id_operator_code']) ? (int) $row['id_operator_code'] : null,
        );

        $this->saveLog("wrote continuation rebill for {$msisdn}", 'idexContinueRebills', [
            'session_id' => $row['session_id'],
            'amount'     => $row['last_amount'],
            'status_id'  => $targetStatusId,
        ]);

        return self::OUTCOME_WRITTEN;
    }
}
