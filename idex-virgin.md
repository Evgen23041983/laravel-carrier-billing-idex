# IDEX API — Virgin Integration

> Virgin channels use the Evina variant of the API.
> Read [idex-api.md](./idex-api.md) and [idex-evina.md](./idex-evina.md) alongside this doc.

---

## Overview

Virgin channels integrate with IDEX using the **Evina fraud protection** layer.
The key differences from standard Mobily/Zain channels:

- Send OTP requires `buttonId`
- Send OTP response includes `script` (inject into OTP page) and `advertId`
- Subscribe requires `advertId`
- Additional error code: `FRAUD_DETECTED`

---

## Credentials & Config

| Item | Value |
|---|---|
| Base URL | `https://idex.smsksa.co` |
| Auth | HTTP Basic Auth |
| Channel ID | Provided by IDEX (Virgin-specific) |

---

## POST Send OTP

**`POST /rest/s1/gateway/subscribe/otp`**

### Request Body

```json
{
  "channelId": "200003",
  "mobileNumber": "1122334455",
  "buttonId": "#sub_btn"
}
```

### Response — 200 OK

```json
{
  "trxId": "string",
  "script": "String",
  "advertId": "String"
}
```

> Place `script` in `<head>` of the OTP confirmation page as early as possible.
> Store `trxId` and `advertId` — both required for the Subscribe call.

### Response — 400 Error

```json
{
  "errorCode": 400,
  "errors": "String"
}
```

---

## POST Subscribe

**`POST /rest/s1/gateway/subscribe`**

### Request Body

```json
{
  "channelId": "200003",
  "authCode": "010101",
  "mobileNumber": "1122334455",
  "trxId": "81b404de-5e14-4432-b3d5-5cb23d0a8b51",
  "advertId": ""
}
```

### Response — 200 OK

```json
{
  "trxId": "string"
}
```

---

## POST Unsubscribe

**`POST /rest/s1/gateway/unsubscribe`**

### Request Body

```json
{
  "channelId": "200004",
  "mobileNumber": "1122334455"
}
```

### Response — 200 OK

```json
{
  "trxId": "string"
}
```

---

## Virgin-specific Notes

- `advertId` in Subscribe can be an empty string `""` if not available, but should always be passed from the OTP response
- `FRAUD_DETECTED` in Subscribe means either actual fraud or that `advertId` is missing/invalid
- The Evina script **must** run before the user submits the OTP form — timing is critical
