<?php

namespace KemyPayWhmcs\Tests\Unit;

use KemyPayWhmcs\CallbackHandler;
use KemyPayWhmcs\Tests\TestCase;
use KemyPayWhmcs\Tests\TransactionExists;

final class CallbackHandlerTest extends TestCase
{
    private function handler(array $config = [])
    {
        return new CallbackHandler($this->config($config), $this->whmcs, $this->store, self::NOW);
    }

    private function completed(array $data = [], $mode = 'test', $secret = self::WEBHOOK_SECRET)
    {
        $data = array_merge(['payment' => ['method' => 'crypto', 'mobile_money_payment' => null, 'crypto_status' => 'paid']], $data);

        return $this->delivery('payment_session.completed', $data, $mode, $secret);
    }

    private function lastLog()
    {
        return end($this->whmcs->logs);
    }

    public function testRecordsThePaymentOnce()
    {
        $this->storeSession();
        list($payload, $header) = $this->completed();

        $result = $this->handler()->handle($payload, $header);

        $this->assertSame(['status' => 200, 'message' => 'OK'], $result);
        $this->assertSame([[
            'invoiceId' => 1042,
            'transactionId' => self::SESSION_ID,
            'amount' => '49.00',
            'fee' => 0,
            'gatewayModule' => 'kemypay',
        ]], $this->whmcs->payments);
        $this->assertSame('paid', $this->store->rows[self::SESSION_ID]['status']);
        $this->assertSame('Success', $this->lastLog()['status']);
        $this->assertSame('crypto', $this->lastLog()['data']['method']);

        $again = $this->handler()->handle($payload, $header);
        $this->assertSame('Already processed', $again['message']);
        $this->assertCount(1, $this->whmcs->payments);
    }

    public function testCheckCbTransIdStopsAPaymentAlreadyRecorded()
    {
        $this->storeSession();
        $this->whmcs->transactions[] = self::SESSION_ID;
        list($payload, $header) = $this->completed();
        try {
            $this->handler()->handle($payload, $header);
            $this->fail('WHMCS should have stopped the script');
        } catch (TransactionExists $e) {
            $this->assertSame([], $this->whmcs->payments);
            $this->assertSame('open', $this->store->rows[self::SESSION_ID]['status']);
        }
    }

    public function testMobileMoneyIsLogged()
    {
        $this->storeSession();
        list($payload, $header) = $this->completed(['payment' => ['method' => 'mobile_money', 'mobile_money_payment' => 'mm-1', 'crypto_status' => null]]);
        $this->handler()->handle($payload, $header);
        $this->assertSame('mobile_money', $this->lastLog()['data']['method']);
        $this->assertCount(1, $this->whmcs->payments);
    }

    /**
     * @dataProvider mismatches
     */
    public function testAMismatchIsNeverPaid(array $data, $expected)
    {
        $this->storeSession();
        list($payload, $header) = $this->completed($data);
        $result = $this->handler()->handle($payload, $header);

        $this->assertSame('Needs review', $result['message']);
        $this->assertSame([], $this->whmcs->payments);
        $this->assertSame('review', $this->store->rows[self::SESSION_ID]['status']);
        $this->assertSame('Needs Review', $this->lastLog()['status']);
        $this->assertStringContainsString($expected, $this->lastLog()['data']['problem']);
    }

    public function mismatches()
    {
        return [
            'amount' => [['amount' => '1.00'], 'Amount 1.00, expected 49.00'],
            'currency' => [['currency' => 'EUR'], 'Currency EUR, expected USD'],
            'underpaid crypto' => [['payment' => ['method' => 'crypto', 'crypto_status' => 'wrong_amount']], 'less crypto'],
        ];
    }

    public function testOverpaidCryptoIsPaidWithANote()
    {
        $this->storeSession();
        list($payload, $header) = $this->completed(['payment' => ['method' => 'crypto', 'crypto_status' => 'paid_over']]);
        $this->handler()->handle($payload, $header);
        $this->assertCount(1, $this->whmcs->payments);
        $this->assertStringContainsString('more crypto', $this->lastLog()['data']['note']);
    }

    public function testALatePaymentAfterExpiryStillCounts()
    {
        $this->storeSession(['status' => 'expired']);
        list($payload, $header) = $this->completed(['payment' => ['method' => 'crypto', 'crypto_status' => 'paid_late']]);
        $this->handler()->handle($payload, $header);
        $this->assertCount(1, $this->whmcs->payments);
    }

    public function testASecondPaymentOnAPaidInvoiceIsFlagged()
    {
        $this->storeSession();
        $this->whmcs->invoices[1042]['status'] = 'Paid';
        list($payload, $header) = $this->completed();
        $this->assertSame('Needs review', $this->handler()->handle($payload, $header)['message']);
        $this->assertSame([], $this->whmcs->payments);
        $this->assertStringContainsString('second payment', $this->lastLog()['data']['problem']);
    }

    public function testAFailedPaymentRecordingIsRetried()
    {
        $this->storeSession();
        $this->whmcs->failPayment = true;
        list($payload, $header) = $this->completed();
        $this->assertSame(500, $this->handler()->handle($payload, $header)['status']);
        $this->assertSame('open', $this->store->rows[self::SESSION_ID]['status']);

        $this->whmcs->failPayment = false;
        $this->assertSame(200, $this->handler()->handle($payload, $header)['status']);
        $this->assertCount(1, $this->whmcs->payments);
    }

    public function testABadSignatureIsRefused()
    {
        $this->storeSession();
        list($payload) = $this->completed();
        $result = $this->handler()->handle($payload, 't=' . self::NOW . ',v1=' . str_repeat('0', 64));
        $this->assertSame(400, $result['status']);
        $this->assertSame('Invalid Signature', $this->lastLog()['status']);
        $this->assertSame([], $this->whmcs->payments);
    }

    public function testAnExpiredDeliveryIsRefused()
    {
        $this->storeSession();
        list($payload, $header) = $this->completed();
        $handler = new CallbackHandler($this->config(), $this->whmcs, $this->store, self::NOW + 301);
        $this->assertSame(400, $handler->handle($payload, $header)['status']);
    }

    public function testATestEventNeedsTheTestSecret()
    {
        $this->storeSession();
        list($payload, $header) = $this->completed([], 'test', self::LIVE_SECRET);
        $this->assertSame('Mode mismatch', $this->handler()->handle($payload, $header)['message']);
        $this->assertSame([], $this->whmcs->payments);
    }

    public function testWithoutSecretTheWebhookFailsLoudly()
    {
        $this->storeSession();
        list($payload, $header) = $this->completed();
        $this->assertSame(500, $this->handler(['testWebhookSecret' => '', 'liveWebhookSecret' => ''])->handle($payload, $header)['status']);
    }

    public function testSessionsOfOtherSitesAreIgnored()
    {
        list($payload, $header) = $this->completed();
        $this->assertSame('Not a session of this WHMCS', $this->handler()->handle($payload, $header)['message']);

        $this->storeSession();
        list($payload, $header) = $this->completed(['metadata' => ['invoice_id' => '9']]);
        $this->assertSame('Not a session of this WHMCS', $this->handler()->handle($payload, $header)['message']);
        $this->assertSame([], $this->whmcs->payments);
    }

    public function testOtherEventsAreAcknowledged()
    {
        list($payload, $header) = $this->delivery('crypto.payment.paid');
        $this->assertSame('Ignored event type', $this->handler()->handle($payload, $header)['message']);
    }

    public function testExpiredCancelledAndFailedAreLoggedOnly()
    {
        $this->storeSession();
        list($payload, $header) = $this->delivery('payment_session.payment_failed', ['status' => 'open', 'failure_code' => 'insufficient_balance']);
        $this->handler()->handle($payload, $header);
        $this->assertSame('insufficient_balance', $this->lastLog()['data']['failure_code']);

        list($payload, $header) = $this->delivery('payment_session.expired', ['status' => 'expired']);
        $this->handler()->handle($payload, $header);
        $this->assertSame('expired', $this->store->rows[self::SESSION_ID]['status']);
        $this->assertSame('Session Expired', $this->lastLog()['status']);
        $this->assertSame([], $this->whmcs->payments);
    }

    public function testLogsNeverContainSecretsOrTheRawBody()
    {
        $this->storeSession();
        list($payload, $header) = $this->completed(['customer_email' => 'customer@example.com']);
        $this->handler()->handle($payload, $header);
        $logged = json_encode($this->whmcs->logs);
        $this->assertStringNotContainsString(self::WEBHOOK_SECRET, $logged);
        $this->assertStringNotContainsString(self::SECRET_KEY, $logged);
        $this->assertStringNotContainsString('customer@example.com', $logged);
    }
}
