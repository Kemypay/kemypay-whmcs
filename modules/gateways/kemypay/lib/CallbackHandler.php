<?php

namespace KemyPayWhmcs;

use KemyPayWhmcs\Exception\SignatureVerificationException;

/**
 * Turns verified KemyPay webhooks into invoice payments. An invoice is paid ONLY here: never from the browser,
 * never from the return URL.
 */
final class CallbackHandler
{
    const GATEWAY = 'kemypay';

    /** @var Config */
    private $config;
    /** @var Whmcs */
    private $whmcs;
    /** @var SessionStore */
    private $store;
    /** @var int|null */
    private $now;

    public function __construct(Config $config, Whmcs $whmcs, SessionStore $store, $now = null)
    {
        $this->config = $config;
        $this->whmcs = $whmcs;
        $this->store = $store;
        $this->now = $now;
    }

    /**
     * @param string      $payload raw body
     * @param string|null $signatureHeader X-KemyPay-Signature
     * @return array{status: int, message: string}
     */
    public function handle($payload, $signatureHeader)
    {
        $secrets = $this->config->webhookSecrets();
        if ($secrets === []) {
            $this->log(['error' => 'No webhook signing secret is set in the KemyPay gateway settings.'], 'Error');

            return $this->answer(500, 'Webhook secret not configured');
        }

        $event = null;
        $mode = null;
        foreach ($secrets as $secretMode => $secret) {
            try {
                $event = Webhook::constructEvent($payload, $signatureHeader, $secret, Webhook::DEFAULT_TOLERANCE, $this->now);
                $mode = $secretMode;
                break;
            } catch (SignatureVerificationException $e) {
                continue;
            } catch (\UnexpectedValueException $e) {
                return $this->answer(400, 'Not a KemyPay event');
            }
        }
        if ($event === null) {
            $this->log(['error' => 'Invalid, missing or expired signature.'], 'Invalid Signature');

            return $this->answer(400, 'Invalid signature');
        }
        if (isset($event['mode']) && $event['mode'] !== $mode) {
            $this->log(['event' => $event['id'], 'error' => sprintf('A %s event signed with the %s secret.', $event['mode'], $mode)], 'Invalid Signature');

            return $this->answer(400, 'Mode mismatch');
        }

        $type = $event['type'];
        if (strpos($type, 'payment_session.') !== 0) {
            return $this->answer(200, 'Ignored event type');
        }
        $session = isset($event['data']) && is_array($event['data']) ? $event['data'] : [];
        $sessionId = isset($session['id']) && is_string($session['id']) ? $session['id'] : '';
        $stored = $sessionId !== '' ? $this->store->find($sessionId) : null;
        $metadata = isset($session['metadata']) && is_array($session['metadata']) ? $session['metadata'] : [];
        if ($stored === null || !isset($metadata['invoice_id']) || (string) $metadata['invoice_id'] !== (string) $stored['invoice_id']) {
            return $this->answer(200, 'Not a session of this WHMCS');
        }
        $summary = $this->summary($event, $session, $stored);

        switch ($type) {
            case 'payment_session.completed':
                return $this->onCompleted($session, $stored, $summary);
            case 'payment_session.payment_failed':
                $summary['failure_code'] = isset($session['failure_code']) ? (string) $session['failure_code'] : 'unknown';
                $this->log($summary, 'Payment Attempt Failed');

                return $this->answer(200, 'OK');
            case 'payment_session.expired':
            case 'payment_session.cancelled':
                $status = $type === 'payment_session.expired' ? 'expired' : 'cancelled';
                $this->store->setStatus($sessionId, $status, ['open']);
                $this->log($summary, $type === 'payment_session.expired' ? 'Session Expired' : 'Session Cancelled');

                return $this->answer(200, 'OK');
        }

        return $this->answer(200, 'Ignored event type');
    }

    private function onCompleted(array $session, array $stored, array $summary)
    {
        $sessionId = (string) $stored['session_id'];
        if ($stored['status'] === 'paid' || $stored['status'] === 'review') {
            return $this->answer(200, 'Already processed');
        }
        $currency = isset($session['currency']) ? strtoupper((string) $session['currency']) : '';
        $amount = isset($session['amount']) ? (string) $session['amount'] : '';
        $payment = isset($session['payment']) && is_array($session['payment']) ? $session['payment'] : [];
        $cryptoStatus = isset($payment['crypto_status']) && is_string($payment['crypto_status']) ? $payment['crypto_status'] : '';

        $problem = '';
        if ($currency !== $stored['currency']) {
            $problem = sprintf('Currency %s, expected %s.', $currency, $stored['currency']);
        } elseif (!Amount::equals($amount, (string) $stored['amount'])) {
            $problem = sprintf('Amount %s, expected %s.', $amount, $stored['amount']);
        } elseif ($cryptoStatus === 'wrong_amount') {
            $problem = 'The customer sent less crypto than the amount due.';
        }
        if ($problem !== '') {
            $this->store->setStatus($sessionId, 'review');
            $summary['problem'] = $problem . ' The invoice was NOT marked paid: check the payment in your KemyPay space.';
            $this->log($summary, 'Needs Review');

            return $this->answer(200, 'Needs review');
        }

        $invoiceId = $this->whmcs->checkCbInvoiceID((int) $stored['invoice_id'], self::GATEWAY);
        $this->whmcs->checkCbTransID($sessionId);

        if (!$this->store->setStatus($sessionId, 'paying', ['open', 'expired', 'cancelled'])) {
            return $this->answer(200, 'Already processed');
        }
        $invoice = $this->whmcs->getInvoice($invoiceId);
        if (isset($invoice['status']) && $invoice['status'] === 'Paid') {
            $this->store->setStatus($sessionId, 'review');
            $summary['problem'] = 'A second payment was received for this already paid invoice. Check it in your KemyPay space and settle it with the customer.';
            $this->log($summary, 'Needs Review');

            return $this->answer(200, 'Needs review');
        }

        try {
            $this->whmcs->addInvoicePayment($invoiceId, $sessionId, (string) $stored['amount'], 0, self::GATEWAY);
        } catch (\Exception $e) {
            $this->store->setStatus($sessionId, 'open', ['paying']);
            $this->log($summary + ['error' => Redactor::clean($e->getMessage())], 'Error');

            return $this->answer(500, 'Could not record the payment, retry later');
        }
        $this->store->setStatus($sessionId, 'paid', ['paying']);
        if ($cryptoStatus === 'paid_over') {
            $summary['note'] = 'The customer sent more crypto than the amount due: the difference is in your KemyPay balance.';
        }
        $this->log($summary, 'Success');

        return $this->answer(200, 'OK');
    }

    private function summary(array $event, array $session, array $stored)
    {
        $payment = isset($session['payment']) && is_array($session['payment']) ? $session['payment'] : [];

        return [
            'event_id' => (string) $event['id'],
            'event_type' => (string) $event['type'],
            'mode' => isset($event['mode']) ? (string) $event['mode'] : '',
            'session_id' => (string) $stored['session_id'],
            'invoice_id' => (string) $stored['invoice_id'],
            'amount' => isset($session['amount']) ? (string) $session['amount'] : '',
            'currency' => isset($session['currency']) ? (string) $session['currency'] : '',
            'method' => isset($payment['method']) ? (string) $payment['method'] : '',
            'crypto_status' => isset($payment['crypto_status']) ? (string) $payment['crypto_status'] : '',
        ];
    }

    private function log(array $data, $status)
    {
        $this->whmcs->logTransaction(self::GATEWAY, $data, $status);
    }

    private function answer($status, $message)
    {
        return ['status' => $status, 'message' => $message];
    }
}
