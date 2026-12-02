# Laravel Carrier Billing — IDEX SDP (Saudi Arabia)

Backend for a **mobile-operator subscription service** (direct carrier billing) integrated with the **IDEX SDP** aggregator for Mobily and Virgin Mobile KSA. Built on **Laravel 13 / PHP 8.3**.

Sanitized snapshot of a production system — platform brand, domains and channel identifiers are replaced with fictional values (`NovaCore`, `billing.novacore.example`, channel `20000x`). Business logic, reconciliation tooling and tests are real.

## Flow

```
Landing page → POST /api/confirm-pin-generation     MSISDN + click_id → IDEX "Send OTP"
             → POST /api/confirm-pin-verification   OTP → IDEX "Subscribe" → first charge
IDEX         → GET/POST /api/sub/notification       callbacks: FSC-BL (first billing), RSC-BL (renewal),
                                                    unsubscribe, delivery status
Scheduler    → GET /api/rebill                      daily renewal pass
Partner      → CPA postback with click_id on first successful billing
```

Virgin channels run the **Evina anti-fraud** variant: the Evina script is injected on the OTP page and the `advertId` is passed through to IDEX; `FRAUD_DETECTED` responses are handled explicitly.

## Highlights

- **Full OTP subscription flow** with per-operator channel routing, blacklist, duplicate-MSISDN protection and click-attribution.
- **Callback processing** for billing / renewal / unsubscribe events with idempotent inserts keyed by the aggregator transaction id.
- **Revenue reconciliation tooling** — four artisan commands (`ResyncIdexRebills`, `ContinueIdexRebills`, `BackfillMissedRebills`, `RebuildRebills2FromLogs`) that rebuild renewal history from raw callback logs, detect gaps in daily rebill streaks (`Support/Idex/RebillGapCalculator`, `RebillLogStreakBuilder`) and reconcile local counts against the aggregator's *Subscription By Date* report (`Revenue = (New + Renewals) × Price`).
- **Vendor contract documented in-repo** (`idex-api.md`, `idex-evina.md`, `idex-virgin.md`): endpoints, payloads, error codes, subscription states.
- **Reporting API** — daily funnel, rebill statistics, raw-data CSV export, HLR lookup, behind an `api.key` middleware.

## Architecture

```
routes/api.php → Controllers → Services (app/Services/sub) → Repositories → DB
Console/Commands   reconciliation & backfill jobs
Support/Idex       pure-PHP calculators (unit-tested)
Library            IDEX HTTP client, TMT operator lookup, Telegram notifier
```

## Running locally

```bash
composer install && cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan test
```

Required env: IDEX credentials (`IDEX_USER`, `IDEX_PASSWORD`, `IDEX_BASE_URL`), channel ids per operator, optional `TELEGRAM_BOT_TOKEN`.

## Tests

11 test files (`php artisan test` → 69 passing, 6 skipped pending rewrite against the current callback contract): unit tests for the OTP/callback services and the rebill gap/streak calculators; feature tests for every reconciliation command.

## Hire me

I take fixed-scope payment and billing work in Laravel and PHP on Fiverr: [Stripe webhook and payment fixes for Laravel](https://www.fiverr.com/evgen_2304/integrate-stripe-payments-subscriptions-and-webhooks-in-php-laravel)

## License

Published for portfolio review. All rights reserved — not licensed for reuse.
