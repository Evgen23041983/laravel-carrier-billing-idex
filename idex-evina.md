# IDEX API — Evina Integration

> Extension to the base IDEX API doc for channels using Evina fraud protection (e.g. Virgin).
> Read [idex-api.md](./idex-api.md) first — this doc covers only the differences.

---

## What changes with Evina

Evina adds fraud protection via a JavaScript script injected on the OTP page.
Three things differ from the standard flow:

1. **Send OTP** — requires extra `buttonId` field; response includes `script` and `advertId`
2. **Subscribe** — requires extra `advertId` field
3. **Subscribe errors** — adds `FRAUD_DETECTED` error code

---

## POST Send OTP (Evina)

**`POST /rest/s1/gateway/subscribe/otp`**

### Request Body

```json
{
  "channelId": "200003",
  "mobileNumber": "1122334455",
  "buttonId": "#sub_btn"
}
```

| Field | Type | Required | Description |
|---|---|---|---|
| `channelId` | string | ✅ | Provided by IDEX |
| `mobileNumber` | string | ✅ | Subscriber's mobile number |
| `buttonId` | string | ✅ | CSS selector of the submit button on the landing page, e.g. `#sub_btn` |

### Response — 200 OK

```json
{
  "trxId": "string",
  "script": "JsString",
  "advertId": "string"
}
```

| Field | Description |
|---|---|
| `trxId` | Transaction ID — pass to Subscribe |
| `advertId` | Evina transaction UUID — pass to Subscribe |
| `script` | Evina JS string — must be injected into the OTP page |

### Error Codes (same as standard, plus)

| Code | Description |
|---|---|
| `CURRENT_OTP_NOT_EXPIRED` | OTP expires in 30 sec |
| `INVALID_REQUEST` | Missing parameters |
| `CHANNEL_NOT_FOUND` | Invalid channel ID |
| `REQUEST_ERROR` | Something went wrong |
| `REQUEST_FAILED` | Operator returned unexpected data |
| `OPERATOR_NOT_SUPPORTED` | Operator not supported |
| `OTP_ATTEMPT_LIMIT_REACHED` | Wrong OTP entered 3 times |

---

## Script Injection

The `script` field from the Send OTP response must be placed on the **OTP confirmation page**.

### Server-side rendering (recommended)

```html
<head>
  <script>
    // paste the JS string here
    !function(e){…}
  </script>
</head>
```

Place it **as early as possible** in `<head>` to give the script maximum time to run before the user submits.

### Client-side / SPA

```javascript
var s = document.createElement("script");
s.type = "text/javascript";
s.text = dcbprotect; // dcbprotect = string from the `script` field
document.body.appendChild(s);

// Manually trigger DCBProtect after appending
document.dispatchEvent(new Event('DCBProtectRun'));
```

---

## POST Subscribe (Evina)

**`POST /rest/s1/gateway/subscribe`**

### Request Body

```json
{
  "channelId": "200003",
  "authCode": "010101",
  "mobileNumber": "1122334455",
  "trxId": "string",
  "advertId": "string"
}
```

| Field | Type | Required | Description |
|---|---|---|---|
| `channelId` | string | ✅ | Provided by IDEX |
| `authCode` | string | ✅ | OTP entered by user |
| `mobileNumber` | string | ✅ | Subscriber's mobile number |
| `trxId` | string | ✅ | From Send OTP response |
| `advertId` | string | ✅ | UUID from Send OTP response |

### Response — 200 OK

```json
{
  "trxId": "string"
}
```

### Error Codes (same as standard, plus)

| Code | Description |
|---|---|
| `FRAUD_DETECTED` | Actual fraud detected, or `advertId` is invalid |
| `INVALID_REQUEST` | Missing parameters |
| `CHANNEL_NOT_FOUND` | Invalid channel ID |
| `REQUEST_ERROR` | Something went wrong |
| `REQUEST_FAILED` | Operator returned unexpected response |
| `OPERATOR_NOT_SUPPORTED` | Operator not supported |
| `OTP_ATTEMPT_LIMIT_REACHED` | Wrong OTP entered 3 times |
| `8001022` | OTP mismatch or user already subscribed |
| `8001023` | OTP expired |
| `8001006` | Invalid access |
| `8001099` | General server error |
| `5201004` | User already subscribed |
| `5202037` | Insufficient credit balance |

---

## Full Evina Flow

```
1. User lands on subscription page
        ↓
2. POST /rest/s1/gateway/subscribe/otp
   { channelId, mobileNumber, buttonId: "#sub_btn" }
   ← { trxId, advertId, script }
        ↓
3. Inject `script` into <head> of OTP page ASAP
   (or dispatch DCBProtectRun if client-side)
        ↓
4. User enters OTP and clicks submit
        ↓
5. POST /rest/s1/gateway/subscribe
   { channelId, mobileNumber, authCode, trxId, advertId }
   ← { trxId }  ✅
        ↓
6. IDEX → GET <callback>?Status=FSC-BL&MSISDN=...
   ← 200 OK
        ↓
7. GET /rest/s1/gateway/subscribe/query
   ← { state: "ACTIVE" } → serve content
```
