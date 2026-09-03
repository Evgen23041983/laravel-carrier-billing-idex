# CLAUDE.md

Guidance for AI coding assistants working in this repository.

## API documentation

| File | Description |
|---|---|
| `idex-api.md` | IDEX SDP endpoints, request/response schemas, error codes, callback format |
| `idex-evina.md` | Evina anti-fraud integration: script injection, advertId, FRAUD_DETECTED |
| `idex-virgin.md` | Virgin channel specifics |

## Core services

| File | Responsibility |
|---|---|
| `app/Services/sub/PinSubscribeService.php` | MSISDN input and OTP flow (Send OTP → Subscribe) |
| `app/Services/sub/ReportService.php` | IDEX callback handling (FSC-BL, RSC-BL, unsubscribe) |
| `app/Services/sub/IdexNotificationLogParser.php` | Parses raw callback logs for reconciliation |
| `app/Console/Commands/*` | Rebill resync / continue / backfill / rebuild-from-logs |
| `app/Support/Idex/*` | Pure calculators: rebill gaps and streaks |

## Commands

```bash
php artisan test
php artisan test --filter=RebillGapCalculatorTest
./vendor/bin/pint
```

## Conventions

- Callback inserts must be idempotent (unique on aggregator transaction id).
- Never hardcode channel ids or credentials — everything comes from `config/idex.php` / `.env`.
- Keep reconciliation logic in `app/Support/Idex` as pure functions so it stays unit-testable.
