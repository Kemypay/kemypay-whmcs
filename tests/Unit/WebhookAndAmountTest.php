<?php

namespace KemyPayWhmcs\Tests\Unit;

use KemyPayWhmcs\Amount;
use KemyPayWhmcs\Exception;
use KemyPayWhmcs\Language;
use KemyPayWhmcs\Tests\TestCase;
use KemyPayWhmcs\Webhook;

final class WebhookAndAmountTest extends TestCase
{
    const PAYLOAD = '{"id":"evt_1","type":"payment_session.completed","data":{"id":"s1"},"mode":"test"}';

    public function testAcceptsAValidSignature()
    {
        $header = 't=' . self::NOW . ',v1=' . hash_hmac('sha256', self::NOW . '.' . self::PAYLOAD, self::WEBHOOK_SECRET);
        $this->assertSame('evt_1', Webhook::constructEvent(self::PAYLOAD, $header, self::WEBHOOK_SECRET, 300, self::NOW + 10)['id']);
    }

    public function testAcceptsOneValidSignatureAmongSeveral()
    {
        $good = hash_hmac('sha256', self::NOW . '.' . self::PAYLOAD, self::WEBHOOK_SECRET);
        Webhook::verifySignature(self::PAYLOAD, 't=' . self::NOW . ',v1=' . str_repeat('a', 64) . ',v1=' . strtoupper($good), self::WEBHOOK_SECRET, 300, self::NOW);
        $this->addToAssertionCount(1);
    }

    /**
     * @dataProvider refused
     */
    public function testRefusesBadDeliveries($payload, $header, $now)
    {
        $this->expectException(Exception\SignatureVerificationException::class);
        Webhook::verifySignature($payload, $header, self::WEBHOOK_SECRET, 300, $now);
    }

    public function refused()
    {
        $valid = Webhook::generateTestHeader(self::PAYLOAD, self::WEBHOOK_SECRET, self::NOW);

        return [
            'no header' => [self::PAYLOAD, '', self::NOW],
            'malformed' => [self::PAYLOAD, 'v1=abc', self::NOW],
            'wrong secret' => [self::PAYLOAD, Webhook::generateTestHeader(self::PAYLOAD, 'whsec_fake_other', self::NOW), self::NOW],
            'altered body' => [self::PAYLOAD . ' ', $valid, self::NOW],
            'too old' => [self::PAYLOAD, $valid, self::NOW + 301],
            'from the future' => [self::PAYLOAD, $valid, self::NOW - 301],
        ];
    }

    public function testRefusesASignedBodyThatIsNotAnEvent()
    {
        $this->expectException(\UnexpectedValueException::class);
        $payload = '{"hello":"world"}';
        Webhook::constructEvent($payload, Webhook::generateTestHeader($payload, self::WEBHOOK_SECRET, self::NOW), self::WEBHOOK_SECRET, 300, self::NOW);
    }

    public function testAmounts()
    {
        $this->assertSame('49.00', Amount::fromBalance('49', 'USD'));
        $this->assertSame('5000', Amount::fromBalance('5000.00', 'XAF'));
        $this->assertSame('1.250', Amount::fromBalance('1.25', 'KWD'));
        $this->assertTrue(Amount::equals('49', '49.00'));
        $this->assertFalse(Amount::equals('49.00', '49.01'));
        foreach (['0.00', '-1', '1e3', '5000.5'] as $bad) {
            try {
                Amount::fromBalance($bad, 'XAF');
                $this->fail('Accepted ' . $bad);
            } catch (Exception\InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(Exception\InvalidArgumentException::class);
        Amount::fromBalance(49.0, 'USD');
    }

    public function testLanguages()
    {
        $this->assertSame('fr', Language::code('French'));
        $this->assertSame('pt', Language::code('portuguese-br'));
        $this->assertNull(Language::code('klingon'));
        $this->assertSame('https://kemypay.com/pay?t=x&lang=ar', Language::apply('https://kemypay.com/pay?t=x', 'ar'));
        $this->assertSame('https://kemypay.com/pay?t=x', Language::apply('https://kemypay.com/pay?t=x', null));
    }
}
