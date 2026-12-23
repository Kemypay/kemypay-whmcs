<?php

namespace KemyPayWhmcs\Tests\Unit;

use KemyPayWhmcs\ApiClient;
use KemyPayWhmcs\PayController;
use KemyPayWhmcs\Tests\TestCase;

final class PayControllerTest extends TestCase
{
    private function controller(array $config = [])
    {
        return new PayController($this->config($config), $this->whmcs, $this->store, function ($key) {
            return new ApiClient($key, $this->transport());
        }, self::NOW);
    }

    private function token($invoiceId = 1042, $key = self::SECRET_KEY)
    {
        return PayController::token($invoiceId, $key);
    }

    public function testCreatesTheSessionAndRedirects()
    {
        $this->queueSession();
        $result = $this->controller()->handle('1042', $this->token());

        $this->assertSame(303, $result['status']);
        $this->assertSame('https://kemypay.com/pay/session/' . self::SESSION_ID . '?t=fake', $result['redirect']);
        $body = json_decode($this->calls[0]['body'], true);
        $this->assertSame([
            'amount' => '49.00',
            'currency' => 'USD',
            'reference' => 'whmcs-abc123-1042-1',
            'description' => 'Invoice #1042',
            'return_url' => 'https://billing.acmeshop.example/viewinvoice.php?id=1042&paymentsuccess=true',
            'cancel_url' => 'https://billing.acmeshop.example/viewinvoice.php?id=1042',
            'metadata' => ['invoice_id' => '1042', 'source' => 'whmcs'],
            'customer_email' => 'customer@example.com',
        ], $body);
        $this->assertSame('open', $this->store->rows[self::SESSION_ID]['status']);
        $this->assertSame('49.00', $this->store->rows[self::SESSION_ID]['amount']);
        $this->assertSame('kemypay-whmcs/0.1.0', $this->calls[0]['headers']['X-KemyPay-Client']);
    }

    public function testReusesTheOpenSession()
    {
        $this->storeSession();
        $result = $this->controller()->handle(1042, $this->token());
        $this->assertSame([], $this->calls);
        $this->assertStringContainsString(self::SESSION_ID, $result['redirect']);
    }

    public function testANewSessionGetsANewReferenceWhenTheBalanceChanged()
    {
        $this->storeSession();
        $this->whmcs->invoices[1042]['balance'] = '29.00';
        $this->queueSession(['id' => '11111111-2222-3333-4444-555555555555', 'amount' => '29.00']);
        $this->controller()->handle(1042, $this->token());
        $this->assertSame('whmcs-abc123-1042-2', json_decode($this->calls[0]['body'], true)['reference']);
        $this->assertCount(2, $this->store->rows);
    }

    public function testANewSessionWhenTheLastOneExpiresSoonOrWasClosed()
    {
        $this->storeSession(['expires_at' => gmdate('c', self::NOW + 60)]);
        $this->queueSession(['id' => '11111111-2222-3333-4444-555555555555']);
        $this->controller()->handle(1042, $this->token());
        $this->assertCount(1, $this->calls);
    }

    public function testOnlyTheChosenMethodAndNoEmail()
    {
        $this->queueSession();
        $this->controller(['methods' => 'crypto', 'sendEmail' => ''])->handle(1042, $this->token());
        $body = json_decode($this->calls[0]['body'], true);
        $this->assertSame(['crypto'], $body['methods']);
        $this->assertArrayNotHasKey('customer_email', $body);
    }

    public function testZeroDecimalCurrency()
    {
        $this->whmcs->clients[7]['currency_code'] = 'XAF';
        $this->whmcs->invoices[1042]['balance'] = '5000.00';
        $this->queueSession(['amount' => '5000.00', 'currency' => 'XAF']);
        $this->controller()->handle(1042, $this->token());
        $this->assertSame('5000', json_decode($this->calls[0]['body'], true)['amount']);
    }

    public function testTheClientLanguageCanBeForced()
    {
        $this->storeSession();
        $this->assertStringEndsWith('?t=fake&lang=fr', $this->controller(['language' => 'client'])->handle(1042, $this->token())['redirect']);
        $this->assertStringEndsWith('?t=fake', $this->controller()->handle(1042, $this->token())['redirect']);
    }

    public function testRefusesAWrongToken()
    {
        $this->assertSame(403, $this->controller()->handle(1042, 'nope')['status']);
        $this->assertSame(403, $this->controller()->handle(1043, $this->token(1042))['status']);
        $this->assertSame(403, $this->controller()->handle(1042, $this->token(1042, self::LIVE_KEY))['status']);
        $this->assertSame([], $this->calls);
    }

    public function testAPaidInvoiceGoesBackToTheInvoice()
    {
        $this->whmcs->invoices[1042]['status'] = 'Paid';
        $result = $this->controller()->handle(1042, $this->token());
        $this->assertSame('https://billing.acmeshop.example/viewinvoice.php?id=1042', $result['redirect']);
        $this->assertSame([], $this->calls);
    }

    public function testACancelledOrUnknownInvoiceCannotBePaid()
    {
        $this->whmcs->invoices[1042]['status'] = 'Cancelled';
        $this->assertSame(409, $this->controller()->handle(1042, $this->token())['status']);
        $this->assertSame(404, $this->controller()->handle(9, $this->token(9))['status']);
    }

    public function testWithoutKeyNothingHappens()
    {
        $this->assertSame(503, $this->controller(['testSecretKey' => ''])->handle(1042, $this->token())['status']);
    }

    public function testApiErrorsAreLoggedWithoutSecretsAndShownSoftly()
    {
        $this->queueError(422, 'VALIDATION_ERROR', 'Crypto needs at least 1 USD (key ' . self::SECRET_KEY . ').', ['methods' => 'crypto: amount too small']);
        $result = $this->controller()->handle(1042, $this->token());

        $this->assertSame(502, $result['status']);
        $this->assertStringNotContainsString('VALIDATION_ERROR', $result['error']);
        $log = end($this->whmcs->logs);
        $this->assertSame('Error', $log['status']);
        $this->assertSame('VALIDATION_ERROR', $log['data']['error_code']);
        $this->assertSame('b71c09e4d2a35f18', $log['data']['request_id']);
        $this->assertStringNotContainsString(self::SECRET_KEY, json_encode($this->whmcs->logs));
        $this->assertSame([], $this->store->rows);
    }

    public function testAPublishableKeyIsRefusedAndLogged()
    {
        $result = $this->controller(['testSecretKey' => 'pk_test_fake_1'])->handle(1042, PayController::token(1042, 'pk_test_fake_1'));
        $this->assertSame(500, $result['status']);
        $this->assertStringNotContainsString('pk_test_fake_1', json_encode($this->whmcs->logs));
    }

    public function testAnUntickedTestModeUsesTheLiveKey()
    {
        $this->queueSession(['mode' => 'live']);
        $result = $this->controller(['testMode' => ''])->handle(1042, $this->token(1042, self::LIVE_KEY));
        $this->assertSame(303, $result['status']);
        $this->assertSame('Bearer ' . self::LIVE_KEY, $this->calls[0]['headers']['Authorization']);
    }
}
