# Example: pay a WHMCS invoice in test mode

WHMCS is commercial software: use your own test or development installation. No real money moves in test mode.

## 1. Install the module

Copy the `modules` folder of this repository into the root of your WHMCS (it merges with the existing `modules`):

```
modules/gateways/kemypay.php
modules/gateways/kemypay/          (library and pay.php)
modules/gateways/callback/kemypay.php
```

## 2. Activate and set up

In **Setup → Payments → Payment Gateways → All Payment Gateways**, click **Crypto or mobile money (KemyPay)**, then:

1. Keep **Test mode** ticked and paste your test secret key `sk_test_…` (KemyPay space, **Developers → API keys**).
2. In KemyPay, **Developers → Webhooks**: add `https://<your WHMCS>/modules/gateways/callback/kemypay.php`, tick the
   `payment_session.*` events, and paste the signing secret `whsec_…` in **Test webhook signing secret**.
3. Leave **Convert To For Processing** empty: KemyPay takes the invoice currency (USD, EUR…) and converts crypto
   itself.

## 3. Pay an invoice

Create an invoice of `49.00` USD for a test client, open it in the client area and click **Pay Now**. The KemyPay
page opens:

- **crypto**: choose for example USDT on Tron; in test mode it runs on the Nile test network with free test coins;
- **mobile money**: on an invoice in a mobile money currency (for example XAF), type a test number ending in `789`
  (paid at once), `129` (paid after about 60 seconds) or `049` (failed).

You come back to the invoice. As soon as the signed webhook arrives, the invoice is **Paid**, with the session id as
transaction id, and **Billing → Gateway Log** shows `Success`.

## 4. Without a public URL

If KemyPay cannot reach your test WHMCS, sign a sample event yourself with the same algorithm. Take the session id
from the `mod_kemypay_sessions` table, then:

```bash
php examples/send-test-webhook.php \
  --url="https://billing.acmeshop.example/modules/gateways/callback/kemypay.php" \
  --secret="whsec_fake_your_test_secret" \
  --invoice=1042 --session=6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10 --amount=49.00 --currency=USD
```

Run it again: the answer is `Already processed`, and the invoice is paid only once.
