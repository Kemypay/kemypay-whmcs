<?php

namespace KemyPayWhmcs\Tests;

use KemyPayWhmcs\Config;
use KemyPayWhmcs\Webhook;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    const SECRET_KEY = 'sk_test_fake_9f8e7d6c5b4a';
    const LIVE_KEY = 'sk_live_fake_1a2b3c4d5e6f';
    const WEBHOOK_SECRET = 'whsec_fake_test_0123456789';
    const LIVE_SECRET = 'whsec_fake_live_9876543210';
    const SESSION_ID = '6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10';
    const NOW = 1766398800;

    /** @var array[] */
    protected $calls = [];
    /** @var array */
    protected $responses = [];
    /** @var FakeWhmcs */
    protected $whmcs;
    /** @var InMemorySessionStore */
    protected $store;

    protected function setUp(): void
    {
        $this->calls = [];
        $this->responses = [];
        $this->whmcs = new FakeWhmcs();
        $this->store = new InMemorySessionStore();
        $this->whmcs->invoices[1042] = ['result' => 'success', 'invoiceid' => 1042, 'userid' => 7, 'status' => 'Unpaid', 'balance' => '49.00', 'total' => '49.00'];
        $this->whmcs->clients[7] = ['email' => 'customer@example.com', 'language' => 'french', 'currency_code' => 'USD'];
    }

    protected function config(array $overrides = [])
    {
        return Config::fromParams(array_merge([
            'testMode' => 'on',
            'testSecretKey' => self::SECRET_KEY,
            'testWebhookSecret' => self::WEBHOOK_SECRET,
            'liveSecretKey' => self::LIVE_KEY,
            'liveWebhookSecret' => self::LIVE_SECRET,
            'methods' => 'both',
            'language' => 'browser',
            'sendEmail' => 'on',
            'referencePrefix' => 'whmcs-abc123-',
            'systemurl' => 'https://billing.acmeshop.example/',
            'langpaynow' => 'Pay Now',
        ], $overrides));
    }

    protected function transport()
    {
        return function ($method, $url, array $headers, $body, $timeout) {
            $this->calls[] = compact('method', 'url', 'headers', 'body', 'timeout');
            $next = array_shift($this->responses);
            if ($next instanceof \Exception) {
                throw $next;
            }

            return $next;
        };
    }

    protected function queue($status, array $envelope)
    {
        $this->responses[] = ['status' => $status, 'body' => json_encode($envelope)];
    }

    protected function queueSession(array $overrides = [], $status = 201)
    {
        $this->queue($status, ['success' => true, 'data' => $this->session($overrides), 'meta' => ['request_id' => 'a4f8e2c1b3d97056', 'mode' => 'test']]);
    }

    protected function queueError($status, $code, $message, array $details = [])
    {
        $this->queue($status, ['success' => false, 'error' => ['code' => $code, 'message' => $message, 'details' => $details], 'meta' => ['request_id' => 'b71c09e4d2a35f18']]);
    }

    protected function session(array $overrides = [])
    {
        return array_merge([
            'id' => self::SESSION_ID,
            'object' => 'payment_session',
            'status' => 'open',
            'amount' => '49.00',
            'currency' => 'USD',
            'reference' => 'whmcs-abc123-1042-1',
            'metadata' => ['invoice_id' => '1042', 'source' => 'whmcs'],
            'url' => 'https://kemypay.com/pay/session/' . self::SESSION_ID . '?t=fake',
            'payment' => null,
            'mode' => 'test',
            'expires_at' => gmdate('c', self::NOW + 900),
        ], $overrides);
    }

    /** The session as pay.php stores it. */
    protected function storeSession(array $overrides = [])
    {
        $this->store->add(array_merge([
            'session_id' => self::SESSION_ID,
            'invoice_id' => 1042,
            'reference' => 'whmcs-abc123-1042-1',
            'amount' => '49.00',
            'currency' => 'USD',
            'mode' => 'test',
            'url' => 'https://kemypay.com/pay/session/' . self::SESSION_ID . '?t=fake',
            'expires_at' => gmdate('c', self::NOW + 900),
            'status' => 'open',
        ], $overrides));
    }

    /** @return array{0: string, 1: string} payload and signature header */
    protected function delivery($type, array $data = [], $mode = 'test', $secret = self::WEBHOOK_SECRET)
    {
        $event = [
            'id' => 'evt_ps_' . str_replace('-', '', self::SESSION_ID) . '_' . substr($type, strlen('payment_session.')),
            'type' => $type,
            'created_at' => '2026-12-22T10:07:41+00:00',
            'data' => $this->session(array_merge(['status' => 'completed'], $data)),
            'mode' => $mode,
        ];
        $payload = json_encode($event);

        return [$payload, Webhook::generateTestHeader($payload, $secret, self::NOW)];
    }
}
