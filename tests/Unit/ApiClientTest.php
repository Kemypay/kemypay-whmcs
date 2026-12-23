<?php

namespace KemyPayWhmcs\Tests\Unit;

use KemyPayWhmcs\ApiClient;
use KemyPayWhmcs\Exception;
use KemyPayWhmcs\Tests\TestCase;

final class ApiClientTest extends TestCase
{
    private $sleeps = [];

    private function client($key = self::SECRET_KEY)
    {
        return new ApiClient($key, $this->transport(), ['sleep' => function ($seconds) {
            $this->sleeps[] = $seconds;
        }]);
    }

    public function testRefusesAPublishableKey()
    {
        $this->expectException(Exception\InvalidArgumentException::class);
        $this->expectExceptionMessage('publishable key');
        $this->client('pk_test_fake_123');
    }

    public function testRefusesAMalformedKeyWithoutEchoingIt()
    {
        try {
            $this->client('secret_fake_value_42');
            $this->fail('Accepted');
        } catch (Exception\InvalidArgumentException $e) {
            $this->assertStringNotContainsString('secret_fake_value_42', $e->getMessage());
        }
    }

    public function testModeComesFromTheKey()
    {
        $this->assertSame('test', $this->client()->getMode());
        $this->assertSame('live', $this->client(self::LIVE_KEY)->getMode());
    }

    public function testCreatesASessionWithTheContractHeaders()
    {
        $this->queueSession();
        $session = $this->client()->createPaymentSession(['amount' => '49.00', 'currency' => 'USD', 'reference' => 'inv-1042']);
        $this->assertSame(self::SESSION_ID, $session['id']);
        $call = $this->calls[0];
        $this->assertSame('POST', $call['method']);
        $this->assertSame('https://api.kemypay.com/v1/payment-sessions', $call['url']);
        $this->assertSame('Bearer ' . self::SECRET_KEY, $call['headers']['Authorization']);
        $this->assertStringStartsWith('KemyPay-SDK/php/0.1.0 (kemypay-whmcs)', $call['headers']['User-Agent']);
        $this->assertSame('kemypay-whmcs/0.1.0', $call['headers']['X-KemyPay-Client']);
        $this->assertMatchesRegularExpression('/^req_[0-9a-f]{24}$/', $call['headers']['X-Request-ID']);
        $this->assertSame('{"amount":"49.00","currency":"USD","reference":"inv-1042"}', $call['body']);
    }

    public function testRefusesAFloatAmountBeforeSending()
    {
        try {
            $this->client()->createPaymentSession(['amount' => 49.0, 'currency' => 'USD']);
            $this->fail('Sent a float');
        } catch (Exception\InvalidArgumentException $e) {
            $this->assertSame([], $this->calls);
        }
    }

    public function testNeverRetriesAPost()
    {
        $this->queueError(503, 'SERVICE_UNAVAILABLE', 'Try again.');
        $this->queueSession();
        try {
            $this->client()->createPaymentSession(['amount' => '49.00', 'currency' => 'USD']);
            $this->fail('No error');
        } catch (Exception\ApiException $e) {
            $this->assertCount(1, $this->calls);
            $this->assertSame([], $this->sleeps);
        }
    }

    public function testRetriesAGetWithAGrowingWaitAndANewRequestId()
    {
        $this->responses[] = new Exception\ApiConnectionException('Could not reach KemyPay.', 'NETWORK_ERROR');
        $this->queueError(502, 'API_ERROR', 'Bad gateway');
        $this->queueSession(['status' => 'completed'], 200);
        $session = $this->client()->retrievePaymentSession(self::SESSION_ID);
        $this->assertSame('completed', $session['status']);
        $this->assertSame([0.5, 1.0], $this->sleeps);
        $this->assertCount(3, array_unique(array_map(function ($c) {
            return $c['headers']['X-Request-ID'];
        }, $this->calls)));
    }

    public function testA429WaitsRetryAfter()
    {
        $this->queueError(429, 'RATE_LIMIT_EXCEEDED', 'Slow down.', ['retry_after' => 2]);
        $this->queueSession([], 200);
        $this->client()->retrievePaymentSession(self::SESSION_ID);
        $this->assertSame([2.0], $this->sleeps);
    }

    /**
     * @dataProvider errors
     */
    public function testMapsErrorsToTypedExceptions($status, $code, $class)
    {
        $this->queueError($status, $code, 'Refused.', ['field' => 'amount']);
        try {
            $this->client()->createPaymentSession(['amount' => '49.00', 'currency' => 'USD']);
            $this->fail('No error');
        } catch (Exception\ApiException $e) {
            $this->assertInstanceOf($class, $e);
            $this->assertSame($code, $e->getErrorCode());
            $this->assertSame($status, $e->getHttpStatus());
            $this->assertSame('b71c09e4d2a35f18', $e->getRequestId());
            $this->assertSame(['field' => 'amount'], $e->getDetails());
        }
    }

    public function errors()
    {
        return [
            [422, 'VALIDATION_ERROR', Exception\InvalidRequestException::class],
            [401, 'AUTHENTICATION_FAILED', Exception\AuthenticationException::class],
            [403, 'IP_NOT_ALLOWED', Exception\PermissionException::class],
            [404, 'RESOURCE_NOT_FOUND', Exception\NotFoundException::class],
            [409, 'IDEMPOTENCY_CONFLICT', Exception\IdempotencyException::class],
            [429, 'RATE_LIMIT_EXCEEDED', Exception\RateLimitException::class],
            [500, 'API_ERROR', Exception\ApiException::class],
        ];
    }

    public function testErrorsNeverContainAKeyOrSecret()
    {
        $this->queueError(401, 'AUTHENTICATION_FAILED', 'Key ' . self::SECRET_KEY . ' refused, secret whsec_fake_abc');
        try {
            $this->client()->createPaymentSession(['amount' => '49.00', 'currency' => 'USD']);
        } catch (Exception\ApiException $e) {
            $this->assertStringNotContainsString(self::SECRET_KEY, $e->getMessage());
            $this->assertStringNotContainsString('whsec_fake_abc', $e->getMessage());
        }
    }

    public function testAnAnswerThatIsNotJsonIsAnApiError()
    {
        $this->responses[] = ['status' => 502, 'body' => '<html>Bad gateway</html>'];
        $this->expectException(Exception\ApiException::class);
        $this->expectExceptionMessage('HTTP 502');
        $this->client()->createPaymentSession(['amount' => '49.00', 'currency' => 'USD']);
    }

    public function testTheCurlTransportReportsAnUnreachableHostAsAConnectionError()
    {
        try {
            ApiClient::curlTransport('GET', 'https://127.0.0.1:1/v1/payment-sessions', ['X-Request-ID' => 'req_test_123456'], null, 2);
            $this->fail('No error');
        } catch (Exception\ApiConnectionException $e) {
            $this->assertContains($e->getErrorCode(), ['NETWORK_ERROR', 'TIMEOUT']);
            $this->assertSame('req_test_123456', $e->getRequestId());
        }
    }
}
