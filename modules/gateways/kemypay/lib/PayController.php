<?php

namespace KemyPayWhmcs;

use KemyPayWhmcs\Exception\ApiException;

/**
 * "Pay now": creates (or reuses) the payment session of an invoice and gives the hosted page URL.
 *
 * Called by modules/gateways/kemypay/pay.php from the button of the invoice. The link carries an HMAC of the invoice
 * id, so nobody can open a payment page for an invoice they did not receive.
 */
final class PayController
{
    /** An open session is reused only if it stays payable at least this many seconds. */
    const REUSE_MARGIN = 120;

    /** @var Config */
    private $config;
    /** @var Whmcs */
    private $whmcs;
    /** @var SessionStore */
    private $store;
    /** @var callable function (string $secretKey): ApiClient */
    private $clientFactory;
    /** @var int|null */
    private $now;

    public function __construct(Config $config, Whmcs $whmcs, SessionStore $store, $clientFactory = null, $now = null)
    {
        $this->config = $config;
        $this->whmcs = $whmcs;
        $this->store = $store;
        $this->clientFactory = $clientFactory !== null ? $clientFactory : static function ($key) {
            return new ApiClient($key);
        };
        $this->now = $now;
    }

    /** Token of the "Pay now" link of an invoice. */
    public static function token($invoiceId, $secretKey)
    {
        return hash_hmac('sha256', 'kemypay-pay|' . (int) $invoiceId, (string) $secretKey);
    }

    /** URL of the "Pay now" link. */
    public static function payUrl(Config $config, $invoiceId)
    {
        return $config->systemUrl() . 'modules/gateways/kemypay/pay.php?invoice=' . (int) $invoiceId . '&token=' . self::token($invoiceId, $config->secretKey());
    }

    /**
     * @return array{status: int, redirect?: string, error?: string}
     */
    public function handle($invoiceId, $token)
    {
        $secretKey = $this->config->secretKey();
        if ($secretKey === '') {
            return $this->error(503, 'KemyPay is not set up yet.');
        }
        $invoiceId = (int) $invoiceId;
        if ($invoiceId <= 0 || !is_string($token) || !hash_equals(self::token($invoiceId, $secretKey), $token)) {
            return $this->error(403, 'This payment link is not valid. Open the invoice in your client area and try again.');
        }
        $invoice = $this->whmcs->getInvoice($invoiceId);
        if ($invoice === []) {
            return $this->error(404, 'Invoice not found.');
        }
        $invoiceUrl = $this->config->systemUrl() . 'viewinvoice.php?id=' . $invoiceId;
        $status = isset($invoice['status']) ? (string) $invoice['status'] : '';
        if ($status === 'Paid') {
            return ['status' => 303, 'redirect' => $invoiceUrl];
        }
        if ($status !== 'Unpaid') {
            return $this->error(409, 'This invoice cannot be paid online.');
        }
        $client = $this->whmcs->getClient(isset($invoice['userid']) ? $invoice['userid'] : 0);
        $currency = strtoupper(isset($client['currency_code']) ? (string) $client['currency_code'] : '');
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            return $this->error(500, 'The currency of this invoice is unknown.');
        }

        try {
            $amount = Amount::fromBalance(isset($invoice['balance']) ? (string) $invoice['balance'] : '', $currency);
            $client = is_array($client) ? $client : [];
            $url = $this->sessionUrl($invoiceId, $amount, $currency, $client, ($this->clientFactory)($secretKey));
        } catch (ApiException $e) {
            $this->whmcs->logTransaction('kemypay', [
                'action' => 'create payment session',
                'invoice_id' => $invoiceId,
                'error_code' => $e->getErrorCode(),
                'message' => $e->getMessage(),
                'details' => json_encode($e->getDetails()),
                'request_id' => $e->getRequestId(),
            ], 'Error');

            return $this->error(502, 'This payment method is not available for this invoice right now. Please try again in a moment or choose another payment method.');
        } catch (\InvalidArgumentException $e) {
            $this->whmcs->logTransaction('kemypay', ['action' => 'create payment session', 'invoice_id' => $invoiceId, 'message' => Redactor::clean($e->getMessage())], 'Error');

            return $this->error(500, 'This payment method is not available for this invoice.');
        }

        $language = $this->config->language() === 'client' ? Language::code(isset($client['language']) ? $client['language'] : '') : null;

        return ['status' => 303, 'redirect' => Language::apply($url, $language)];
    }

    private function sessionUrl($invoiceId, $amount, $currency, array $client, ApiClient $api)
    {
        $now = $this->now !== null ? $this->now : time();
        $last = $this->store->latestForInvoice($invoiceId);
        if ($last !== null && $last['status'] === 'open' && $last['currency'] === $currency && Amount::equals($last['amount'], $amount)
            && $last['mode'] === $api->getMode() && strtotime((string) $last['expires_at']) > $now + self::REUSE_MARGIN && $last['url'] !== '') {
            return (string) $last['url'];
        }

        $reference = substr($this->config->referencePrefix() . $invoiceId . '-' . ($this->store->countForInvoice($invoiceId) + 1), 0, 100);
        $base = $this->config->systemUrl() . 'viewinvoice.php?id=' . $invoiceId;
        $params = [
            'amount' => $amount,
            'currency' => $currency,
            'reference' => $reference,
            'description' => mb_substr('Invoice #' . $invoiceId, 0, 200),
            'return_url' => $base . '&paymentsuccess=true',
            'cancel_url' => $base,
            'metadata' => ['invoice_id' => (string) $invoiceId, 'source' => 'whmcs'],
        ];
        if ($this->config->methods() !== []) {
            $params['methods'] = $this->config->methods();
        }
        $email = isset($client['email']) ? (string) $client['email'] : '';
        if ($this->config->sendEmail() && $email !== '' && strlen($email) <= 180) {
            $params['customer_email'] = $email;
        }

        $session = $api->createPaymentSession($params);
        $this->store->add([
            'session_id' => (string) $session['id'],
            'invoice_id' => $invoiceId,
            'reference' => $reference,
            'amount' => (string) $session['amount'],
            'currency' => strtoupper((string) $session['currency']),
            'mode' => isset($session['mode']) ? (string) $session['mode'] : $api->getMode(),
            'url' => isset($session['url']) ? (string) $session['url'] : '',
            'expires_at' => isset($session['expires_at']) ? (string) $session['expires_at'] : '',
            'status' => 'open',
        ]);

        return (string) $session['url'];
    }

    private function error($status, $message)
    {
        return ['status' => $status, 'error' => $message];
    }
}
