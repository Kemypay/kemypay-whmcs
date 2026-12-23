<?php
/**
 * KemyPay payment gateway for WHMCS.
 *
 * Get paid in crypto by customers anywhere in the world, and by mobile money where that is how they pay. The client
 * clicks "Pay now" on the invoice and pays on a secure KemyPay page, in 38 languages. The invoice is paid only from a
 * signed webhook (modules/gateways/callback/kemypay.php).
 *
 * @see https://docs.kemypay.com
 * @license MIT, Copyright (c) 2026 Kemite Group, LLC
 */

if (!defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

require_once __DIR__ . '/kemypay/lib/autoload.php';

use KemyPayWhmcs\Config;
use KemyPayWhmcs\PayController;

/**
 * Module metadata.
 *
 * @return array
 */
function kemypay_MetaData()
{
    return [
        'DisplayName' => 'KemyPay (crypto and mobile money)',
        'APIVersion' => '1.1',
        'DisableLocalCreditCardInput' => true,
        'TokenisedStorage' => false,
    ];
}

/**
 * Settings shown in Setup → Payments → Payment Gateways.
 *
 * @return array
 */
function kemypay_config()
{
    $systemUrl = class_exists('\WHMCS\Config\Setting') ? (string) \WHMCS\Config\Setting::getValue('SystemURL') : '';
    $webhookUrl = rtrim($systemUrl, '/') . '/modules/gateways/callback/kemypay.php';

    return [
        'FriendlyName' => [
            'Type' => 'System',
            'Value' => 'Crypto or mobile money (KemyPay)',
        ],
        'methods' => [
            'FriendlyName' => 'Payment methods',
            'Type' => 'dropdown',
            'Options' => [
                'both' => 'Crypto and mobile money (the client chooses)',
                'crypto' => 'Crypto only (worldwide)',
                'mobile_money' => 'Mobile money only',
            ],
            'Default' => 'both',
            'Description' => 'Crypto is offered for amounts of at least 1 USD; mobile money when an operator takes the invoice currency.',
        ],
        'testMode' => [
            'FriendlyName' => 'Test mode',
            'Type' => 'yesno',
            'Default' => 'on',
            'Description' => 'Use the test keys: no real money moves, the payment page shows a "Test mode" banner.',
        ],
        'testSecretKey' => [
            'FriendlyName' => 'Test secret key',
            'Type' => 'password',
            'Size' => '60',
            'Description' => 'sk_test_… from your KemyPay space, Developers → API keys.',
        ],
        'testWebhookSecret' => [
            'FriendlyName' => 'Test webhook signing secret',
            'Type' => 'password',
            'Size' => '60',
            'Description' => 'whsec_… In Developers → Webhooks, add <code>' . htmlspecialchars($webhookUrl, ENT_QUOTES) . '</code> and tick the payment_session.* events.',
        ],
        'liveSecretKey' => [
            'FriendlyName' => 'Live secret key',
            'Type' => 'password',
            'Size' => '60',
            'Description' => 'sk_live_… Live payments need a business verified by the KemyPay team. If the IP allowlist of the key is on, add the IP address of this server to it.',
        ],
        'liveWebhookSecret' => [
            'FriendlyName' => 'Live webhook signing secret',
            'Type' => 'password',
            'Size' => '60',
            'Description' => 'whsec_… of the live webhook endpoint (same URL).',
        ],
        'language' => [
            'FriendlyName' => 'Payment page language',
            'Type' => 'dropdown',
            'Options' => [
                'browser' => "The client's browser language (recommended)",
                'client' => 'The language of the client account',
            ],
            'Default' => 'browser',
            'Description' => 'The payment page speaks 38 languages, and the client can always change it.',
        ],
        'sendEmail' => [
            'FriendlyName' => 'Client email',
            'Type' => 'yesno',
            'Default' => 'on',
            'Description' => 'Send the client email to KemyPay for the payment receipt.',
        ],
        'referencePrefix' => [
            'FriendlyName' => 'Reference prefix',
            'Type' => 'text',
            'Size' => '20',
            'Default' => 'whmcs-' . substr(hash('sha256', $systemUrl), 0, 6) . '-',
            'Description' => 'Added before the invoice number in the KemyPay reference. Keep it unique if several sites share one KemyPay account.',
        ],
    ];
}

/**
 * The "Pay now" button of an invoice. It opens modules/gateways/kemypay/pay.php, which creates (or reuses) the
 * payment session and redirects to the KemyPay payment page. No API call is made while the invoice is only displayed
 * or emailed.
 *
 * @param array $params WHMCS invoice and gateway parameters
 * @return string HTML
 */
function kemypay_link($params)
{
    $config = Config::fromParams($params);
    if ($config->secretKey() === '') {
        return '<p class="text-muted">Crypto and mobile money payments are not available yet.</p>';
    }
    $url = PayController::payUrl($config, isset($params['invoiceid']) ? $params['invoiceid'] : 0);

    return '<a class="btn btn-success" href="' . htmlspecialchars($url, ENT_QUOTES) . '" rel="nofollow noopener">'
        . htmlspecialchars($config->buttonLabel(), ENT_QUOTES) . '</a>'
        . '<div class="small text-muted" style="margin-top:6px">Crypto or mobile money, on a secure KemyPay page.</div>';
}
