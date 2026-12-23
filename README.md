# KemyPay for WHMCS

**Get paid in crypto by customers anywhere in the world, and by mobile money where that is how they pay.**

The official KemyPay payment gateway module for WHMCS. Your client clicks **Pay Now** on an invoice, pays on a secure,
mobile-first KemyPay page in their own language, and comes back to the invoice. The invoice is marked paid only when
KemyPay confirms it with a signed webhook.

## What you can collect

| | |
|---|---|
| **Crypto, worldwide** | USDT, USDC, BTC, ETH, SOL, TRX, TON, BNB, POL, LTC, DOGE on Bitcoin, Tron, Ethereum, Base, Solana, Polygon, BNB Chain, Arbitrum, Optimism, TON, Litecoin, Dogecoin. Invoice in USD, EUR or your own currency; the client sees the exact crypto amount, an address and a QR code. Amounts of at least 1 USD. |
| **Mobile money** | 12 countries, 24 operators: Benin (MTN, Moov), Cameroon (MTN, Orange), Congo-Brazzaville (MTN, Airtel), Côte d'Ivoire (MTN, Orange), DR Congo (Vodacom M-Pesa, Airtel, Orange), Gabon (Airtel, Moov), Kenya (M-Pesa), Rwanda (MTN, Airtel), Senegal (Orange, Free), Sierra Leone (Orange), Uganda (MTN, Airtel), Zambia (MTN, Airtel, Zamtel). Offered when an operator takes the invoice currency. |

WHMCS 8 with PHP 7.4 or newer, `curl` and `json` extensions. No Composer needed on your server.

## Install

Copy the `modules` folder of this repository into the root of your WHMCS installation.

## Quick start

1. **Setup → Payments → Payment Gateways → All Payment Gateways** → **Crypto or mobile money (KemyPay)**.
2. Keep **Test mode** ticked, paste your test secret key `sk_test_…` (KemyPay space, **Developers → API keys**).
3. In KemyPay, **Developers → Webhooks**: add `https://your-whmcs.example/modules/gateways/callback/kemypay.php`,
   tick the `payment_session.*` events, and paste the signing secret `whsec_…` in **Test webhook signing secret**.
4. Open an unpaid invoice of `49.00` USD in the client area and click **Pay Now**.

What the module sends to KemyPay when the client clicks **Pay Now** (`POST /v1/payment-sessions`):

```json
{
  "amount": "49.00",
  "currency": "USD",
  "reference": "whmcs-3f9a1c-1042-1",
  "description": "Invoice #1042",
  "return_url": "https://billing.acmeshop.example/viewinvoice.php?id=1042&paymentsuccess=true",
  "cancel_url": "https://billing.acmeshop.example/viewinvoice.php?id=1042",
  "customer_email": "customer@example.com",
  "metadata": { "invoice_id": "1042", "source": "whmcs" }
}
```

The amount is the invoice balance, always sent as a string (never a float). The client is redirected to the session
`url`.

## The example, step by step

[`examples/README.md`](examples/README.md) walks through a test payment on your own WHMCS, and signs a test webhook
when KemyPay cannot reach it.

**How it works** (a diagram, not a screenshot):

![How the KemyPay module for WHMCS works](docs/screenshots/how-it-works-diagram.png)

**The hosted payment page.** The client chooses crypto or mobile money, in their language (38 languages).

![Hosted page: crypto or mobile money](docs/screenshots/hosted-page-choice.png)

**Crypto.** Network and coin, exact amount, address and QR code, live status.

![Hosted page: crypto](docs/screenshots/hosted-page-crypto.png)

**Mobile money.** Country, operator, phone number; the client approves on their phone.

![Hosted page: mobile money](docs/screenshots/hosted-page-mobile-money.png)

### Why a "Pay Now" link instead of a session on every invoice view

WHMCS calls the gateway `_link` function each time an invoice is displayed, and also when it builds invoice emails.
Creating a payment session there would call the API for every view and put 15-minute links in emails. So
`kemypay_link()` only renders a **Pay Now** button to `modules/gateways/kemypay/pay.php`, signed for the invoice
(HMAC). The session is created when the client clicks, an open session is reused, and the client is redirected to
the hosted page.

## Webhooks

`modules/gateways/callback/kemypay.php` receives the events. For each delivery it:

1. verifies the `X-KemyPay-Signature` header (`t=…,v1=…`, HMAC-SHA256 of `"<t>.<raw body>"`, constant-time compare,
   refused beyond 5 minutes). Test events need the test secret, live events the live secret;
2. finds the session in the `mod_kemypay_sessions` table (created on first use) and checks the invoice id of the
   metadata: sessions of other sites sharing your KemyPay account are acknowledged and ignored;
3. on `payment_session.completed`, checks the **amount and currency** against the session created for the invoice,
   then `checkCbInvoiceID` → `checkCbTransID` (the session id is the transaction id) → `addInvoicePayment` →
   `logTransaction`.

| Event | What happens | Gateway Log |
|---|---|---|
| `payment_session.completed` | Payment added to the invoice, once | `Success` |
| `payment_session.completed`, crypto **underpaid** (`wrong_amount`), or amount / currency **not matching** | Nothing recorded | `Needs Review` |
| `payment_session.completed` on an invoice **already paid** | Nothing recorded: settle it with the client | `Needs Review` |
| `payment_session.payment_failed` | The client can try again on the same page | `Payment Attempt Failed` |
| `payment_session.expired`, `payment_session.cancelled` | Session closed; **money received later still counts** | `Session Expired` / `Session Cancelled` |

The callback answers `200` once an event is handled (or not for this site), `400` to a bad signature and `500` when
the payment could not be recorded (KemyPay retries).

## Errors

If KemyPay refuses to open the payment page, the client sees a short message and can choose another method. The
details (KemyPay error code, message, request id) go to **Billing → Gateway Log** with the status `Error`. Keys and
secrets are never logged.

| Code | Usual cause | What to do |
|---|---|---|
| `AUTHENTICATION_FAILED` | Wrong or revoked key | Copy the key again from **Developers → API keys**. |
| `IP_NOT_ALLOWED` (403) | Live key, IP allowlist on, and this server is not in it | Add the IP address of your WHMCS server in **Developers → API keys → IP allowlist**. |
| `BUSINESS_NOT_VERIFIED` (403) | Live key, business not verified yet | Use test mode meanwhile. |
| `VALIDATION_ERROR` (422) | For example crypto under 1 USD, or no mobile money for this currency | `details` in the Gateway Log says why. |

Quote the request id to [hi@kemypay.com](mailto:hi@kemypay.com).

## Test mode

With **Test mode** ticked, the module uses your `sk_test_…` key: no real money moves, and the payment page shows a
"Test mode" banner. Crypto runs on public test networks (for example USDT on Tron Nile) with free test coins. Mobile
money is simulated by the last digits of the phone number: `789` paid, `129` paid after about 60 seconds, `049`
failed. A test event sent from KemyPay with `POST /v1/webhooks/{code}/test-event` is acknowledged without changing any
invoice (its session is not one of your invoices); use [`examples/send-test-webhook.php`](examples/send-test-webhook.php)
to mark a test invoice paid without paying.

## Going live

1. Your business is verified by the KemyPay team.
2. If you turned on the IP allowlist of your live key, add the IP address of your WHMCS server to it.
3. Add the same webhook URL in live mode, tick `payment_session.*`, and paste the **live** signing secret.
4. Paste the live secret key `sk_live_…`, untick **Test mode**, and pay a small real invoice.

## Good to know

- **Refunds are not supported** by this module: settle a refund directly with your client.
- Leave **Convert To For Processing** empty: the session is created in the invoice currency.
- A session can be paid for 15 minutes. If the client comes back later, or the balance changed, the module opens a
  new session with a new reference; the old one stays known, so a late payment still counts.
- No third-party library is bundled: the module talks to the API with cURL, with the behaviour of the official SDKs
  (User-Agent `KemyPay-SDK/php/…`, `X-KemyPay-Client`, a new `X-Request-ID` per attempt, retries on reads only, never
  on a payment creation). Its classes live in their own namespace, `KemyPayWhmcs\`, so they never clash with other
  modules.

## Development

```bash
composer install
vendor/bin/phpunit      # no WHMCS needed (it is commercial): WHMCS functions are faked, no network, no real key
bin/build-zip.sh        # build/kemypay-whmcs.zip, the modules folder to upload
```

## Links

- KemyPay: https://kemypay.com
- Documentation: https://docs.kemypay.com
- Payment sessions: https://docs.kemypay.com/guides/payment-sessions
- Webhooks: https://docs.kemypay.com/guides/webhooks
- Support: [hi@kemypay.com](mailto:hi@kemypay.com)

MIT License © Kemite Group, LLC.
