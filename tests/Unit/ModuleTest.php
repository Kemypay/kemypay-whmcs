<?php

namespace KemyPayWhmcs\Tests\Unit;

use KemyPayWhmcs\PayController;
use KemyPayWhmcs\Tests\TestCase;

final class ModuleTest extends TestCase
{
    public function testMetadata()
    {
        $meta = kemypay_MetaData();
        $this->assertSame('1.1', $meta['APIVersion']);
        $this->assertTrue($meta['DisableLocalCreditCardInput']);
        $this->assertFalse($meta['TokenisedStorage']);
    }

    public function testConfigFields()
    {
        $config = kemypay_config();
        $this->assertSame(
            ['FriendlyName', 'methods', 'testMode', 'testSecretKey', 'testWebhookSecret', 'liveSecretKey', 'liveWebhookSecret', 'language', 'sendEmail', 'referencePrefix'],
            array_keys($config)
        );
        $this->assertSame('System', $config['FriendlyName']['Type']);
        $this->assertSame('both', $config['methods']['Default']);
        $this->assertSame(['both', 'crypto', 'mobile_money'], array_keys($config['methods']['Options']));
        foreach (['testSecretKey', 'testWebhookSecret', 'liveSecretKey', 'liveWebhookSecret'] as $secret) {
            $this->assertSame('password', $config[$secret]['Type']);
        }
        $this->assertStringContainsString('/modules/gateways/callback/kemypay.php', $config['testWebhookSecret']['Description']);
        $this->assertMatchesRegularExpression('/^whmcs-[0-9a-f]{6}-$/', $config['referencePrefix']['Default']);
    }

    public function testLinkIsAButtonToThePayPage()
    {
        $params = [
            'invoiceid' => 1042,
            'amount' => '49.00',
            'currency' => 'USD',
            'systemurl' => 'https://billing.acmeshop.example/',
            'langpaynow' => 'Pay <Now>',
            'testMode' => 'on',
            'testSecretKey' => self::SECRET_KEY,
        ];
        $html = kemypay_link($params);
        $token = PayController::token(1042, self::SECRET_KEY);
        $this->assertStringContainsString('href="https://billing.acmeshop.example/modules/gateways/kemypay/pay.php?invoice=1042&amp;token=' . $token . '"', $html);
        $this->assertStringContainsString('Pay &lt;Now&gt;', $html);
        $this->assertStringNotContainsString(self::SECRET_KEY, $html);
    }

    public function testLinkWithoutKey()
    {
        $this->assertStringContainsString('not available yet', kemypay_link(['invoiceid' => 1, 'testMode' => 'on']));
    }
}
