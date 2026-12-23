# Changelog

## 0.1.0 — 2026-12-23

- First release of the KemyPay payment gateway module for WHMCS.
- "Pay now" on the invoice opens the KemyPay hosted page: crypto first, then mobile money, in 38 languages.
- Invoices paid only from a verified `payment_session.completed` webhook (signature, 5-minute window, session, amount
  and currency checked), once: `addInvoicePayment` with the session id as transaction id, deduplicated by
  `checkCbTransID`.
- Underpaid crypto, mismatched amounts and second payments are logged for review, never recorded blindly.
- Every event in Billing → Gateway Log; keys and secrets never logged.
