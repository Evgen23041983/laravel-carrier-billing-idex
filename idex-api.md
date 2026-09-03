# IDEX API Integration

> Base URL: `https://idex.smsksa.co`
> Auth: **HTTP Basic Auth** (username + password provided by IDEX)

---

## Prerequisites

- SDP API credentials (username + password) — provided by IDEX
- Channel ID for each active service — provided by IDEX
- Base API URL — provided by IDEX

---

## POST Send OTP

**`POST /rest/s1/gateway/subscribe/otp`**

Generates and sends a one-time password to the subscriber's mobile number.

### Request Body

```json
{
  "channelId": "200003",
  "mobileNumber": "1122334455"
}
```

| Field | Type | Required | Description |
|---|---|---|---|
| `channelId` | string | ✅ | Provided by IDEX |
| `mobileNumber` | string | ✅ | Subscriber's mobile number |

### Response — 200 OK

```json
{
  "trxId": "string"
}
```

### Response — 400 Error

```json
{
  "errorCode": 400,
  "errors": "String"
}
```

### Error Codes

| Code | Description |
|---|---|
| `CURRENT_OTP_NOT_EXPIRED` | OTP expires in 30 sec |
| `INVALID_REQUEST` | Missing parameters |
| `CHANNEL_NOT_FOUND` | Invalid channel ID |
| `REQUEST_ERROR` | Something went wrong |
| `REQUEST_FAILED` | Operator request succeeded but returned unexpected data |
| `OPERATOR_NOT_SUPPORTED` | Operator not supported for this channel |
| `OTP_ATTEMPT_LIMIT_REACHED` | Wrong OTP entered 3 times |

---

## POST Subscribe

**`POST /rest/s1/gateway/subscribe`**

### Request Body

```json
{
  "channelId": "200003",
  "authCode": "010101",
  "mobileNumber": "1122334455",
  "trxId": "81b404de-5e14-4432-b3d5-5cb23d0a8b51"
}
```

| Field | Type | Required | Description |
|---|---|---|---|
| `channelId` | string | ✅ | Provided by IDEX |
| `authCode` | string | ✅ | OTP entered by user |
| `mobileNumber` | string | ✅ | Subscriber's mobile number |
| `trxId` | string | ✅ | From Send OTP response |

### Response — 200 OK

```json
{
  "trxId": "string"
}
```

On success, the same `trxId` from the request is returned.

### Error Codes

| Code | Description |
|---|---|
| `INVALID_REQUEST` | Missing parameters |
| `CHANNEL_NOT_FOUND` | Invalid channel ID |
| `REQUEST_ERROR` | Something went wrong |
| `REQUEST_FAILED` | Operator returned unexpected response |
| `OPERATOR_NOT_SUPPORTED` | Operator not supported |
| `OTP_ATTEMPT_LIMIT_REACHED` | Wrong OTP entered 3 times |
| `8001022` | OTP mismatch or user already subscribed |
| `8001023` | OTP expired |
| `8001006` | Invalid access / auth failure |
| `8001099` | General server error |
| `8001004` | API communication issues |
| `8001009` | Rate limit exceeded |
| `8001017` | Response timeout |
| `8001007` | Authorization failed |
| `8001001` | Missing/wrong service configuration |
| `5201008` | Subscriber not found |
| `5200000` | General system error |
| `5201004` | User already subscribed |
| `5202036` | Error checking customer balance |
| `5202037` | Insufficient credit balance |

---

## POST Unsubscribe

**`POST /rest/s1/gateway/unsubscribe`**

### Request Body

```json
{
  "channelId": "200004",
  "mobileNumber": "1122334455",
  "inactivationReason": "String"
}
```

| Field | Type | Required | Description |
|---|---|---|---|
| `channelId` | string | ✅ | Provided by IDEX |
| `mobileNumber` | string | ✅ | Number to unsubscribe |
| `inactivationReason` | string | — | Reason for unsubscription |

### Response — 200 OK

```json
{
  "trxId": "string"
}
```

### Error Codes

| Code | Description |
|---|---|
| `INVALID_REQUEST` | Missing parameters |
| `CHANNEL_NOT_FOUND` | Invalid channel ID |
| `REQUEST_ERROR` | Something went wrong |
| `REQUEST_FAILED` | Operator returned unexpected response |
| `OPERATOR_NOT_SUPPORTED` | Operator not supported |
| `8001022` | Subscription does not exist |

---

## GET Query Subscription

**`GET /rest/s1/gateway/subscribe/query?channelId=&mobileNumber=`**

### Query Parameters

| Parameter | Description |
|---|---|
| `channelId` | Channel ID |
| `mobileNumber` | Subscriber's mobile number |

### Response — 200 OK

```json
{
  "subscriptions": [
    {
      "offer": "Offer Name",
      "nextChargingDate": "",
      "startDate": "2025-03-06T13:04:51",
      "subscriptionEndDate": "2025-03-07T13:04:51",
      "subscriptionRequestDate": "2025-03-06T13:04:51",
      "state": "ACTIVE",
      "lastRenewalDate": "2025-03-06T13:04:51",
      "activationChannel": "WEB"
    }
  ]
}
```

### Subscription States

| State | Serve content? |
|---|---|
| `ACTIVE` | ✅ Yes |
| `SUSPENDED` | ❌ No |
| `INACTIVE` | ❌ No |
| `INPROGRESS` | ❌ No |
| `PENDING` | ❌ No |

> **Rule:** Only serve content when `state == "ACTIVE"`.

---

## POST SMS Gateway

**`POST /rest/s1/gateway/sms`**

### Request Body

```json
{
  "channelId": "200005",
  "mobileNumberList": ["1122334455"],
  "receiptRequest": {
    "notifyURL": "http://your-server/notify",
    "callbackData": "1234567"
  },
  "textMessage": "SMS Message"
}
```

| Field | Type | Description |
|---|---|---|
| `channelId` | string | Provided by IDEX |
| `mobileNumberList` | string[] | List of recipient numbers |
| `textMessage` | string | Message text |
| `receiptRequest.notifyURL` | string | Your callback URL for delivery receipts |
| `receiptRequest.callbackData` | string | Correlation ID for tracking |

### Response — 200 OK

```json
{
  "deliveryInfoList": {
    "deliveryInfo": [
      {
        "address": "",
        "deliveryStatus": "",
        "requestId": ""
      }
    ]
  }
}
```

### Delivery Status Values

| Status | Description |
|---|---|
| `DeliveredToTerminal` | Delivered to handset |
| `DeliveredToNetwork` | Delivered to network router |
| `DeliveryUncertain` | Status unknown |
| `DeliveryImpossible` | Delivery failed / expired |
| `MessageWaiting` | Queued, delivery pending |

---

## GET Callback (incoming from IDEX)

IDEX notifies your server via HTTP GET to your callback URL.

### Request Format

```
http://<partner-url>/?User=[1]&Password=[2]&ChannelID=[3]&OperatorID=[4]&RequestID=[5]&MSISDN=[6]&Status=[7]&Price=[8]&isTry=[9]
```

### Parameters

| Index | Name | Required | Description |
|---|---|---|---|
| 1 | `User` | ✅ | Partner username |
| 2 | `Password` | ✅ | Partner password |
| 3 | `ChannelID` | ✅ | Channel ID assigned by IDEX |
| 4 | `OperatorID` | ✅ | MCC+MNC of end-user's operator |
| 5 | `RequestID` | ✅ | Unique request identifier |
| 6 | `MSISDN` | ✅ | End-user's number with country code (e.g. `9661234567`) |
| 7 | `Status` | ✅ | Event code (see below) |
| 8 | `Price` | — | Price in SAR |
| 9 | `isTry` | — | Boolean (`true`/`false` or `1`/`0`) |

### Status Codes

| Code | Event |
|---|---|
| `ACT-SB` | User subscribed |
| `BLD-SB` | User unsubscribed |
| `FSC-BL` | First billing successful |
| `FFL-BL` | First billing failed |
| `RSC-BL` | Renewal billing successful |
| `RFL-BL` | Renewal billing failed |

### Expected Response

Your endpoint must return HTTP `200 OK`.
