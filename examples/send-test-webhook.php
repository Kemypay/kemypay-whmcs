<?php
/**
 * Sends a signed `payment_session.completed` event to your WHMCS, exactly as KemyPay signs it.
 *
 * Use it on a test WHMCS that KemyPay cannot reach. In production, use the real webhook, or
 * `POST /v1/webhooks/{code}/test-event` from KemyPay.
 *
 *   php examples/send-test-webhook.php \
 *     --url="https://billing.acmeshop.example/modules/gateways/callback/kemypay.php" \
 *     --secret="whsec_fake_your_test_secret" \
 *     --invoice=1042 --session=6f1c0c3e-8f0a-4a57-9a0e-1f4c3b2a9d10 --amount=49.00 --currency=USD [--method=crypto]
 *
 * The session id is in the mod_kemypay_sessions table, created when the client clicked "Pay now".
 */

$options = getopt('', ['url:', 'secret:', 'invoice:', 'session:', 'amount:', 'currency:', 'method::']);
foreach (['url', 'secret', 'invoice', 'session', 'amount', 'currency'] as $required) {
    if (empty($options[$required])) {
        fwrite(STDERR, "Missing --$required. See the top of this file.\n");
        exit(1);
    }
}
$method = isset($options['method']) && $options['method'] === 'mobile_money' ? 'mobile_money' : 'crypto';

$event = [
    'id' => 'evt_ps_' . str_replace('-', '', $options['session']) . '_completed',
    'type' => 'payment_session.completed',
    'created_at' => gmdate('c'),
    'data' => [
        'id' => $options['session'],
        'object' => 'payment_session',
        'status' => 'completed',
        'amount' => (string) $options['amount'],
        'currency' => strtoupper($options['currency']),
        'metadata' => ['invoice_id' => (string) $options['invoice'], 'source' => 'whmcs'],
        'payment' => [
            'method' => $method,
            'mobile_money_payment' => $method === 'mobile_money' ? 'test-payment' : null,
            'crypto_status' => $method === 'crypto' ? 'paid' : null,
        ],
        'mode' => 'test',
        'completed_at' => gmdate('c'),
    ],
    'mode' => 'test',
];
$payload = json_encode($event, JSON_UNESCAPED_SLASHES);
$timestamp = time();
$signature = 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $payload, $options['secret']);

$context = stream_context_create(['http' => [
    'method' => 'POST',
    'header' => "Content-Type: application/json\r\nX-KemyPay-Signature: $signature\r\n",
    'content' => $payload,
    'ignore_errors' => true,
]]);
$response = file_get_contents($options['url'], false, $context);
echo (isset($http_response_header[0]) ? $http_response_header[0] : 'no answer') . "\n" . $response . "\n";

// Sending the same event again must give "Already processed": the invoice is paid once.
