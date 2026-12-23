<?php
/**
 * "Pay now" of a KemyPay invoice: creates (or reuses) the payment session and redirects to the KemyPay payment page.
 *
 * @license MIT, Copyright (c) 2026 Kemite Group, LLC
 */

require_once __DIR__ . '/../../../init.php';
require_once __DIR__ . '/../../../includes/gatewayfunctions.php';
require_once __DIR__ . '/lib/autoload.php';

use KemyPayWhmcs\CapsuleSessionStore;
use KemyPayWhmcs\Config;
use KemyPayWhmcs\PayController;
use KemyPayWhmcs\WhmcsFunctions;

$gatewayParams = getGatewayVariables('kemypay');
if (empty($gatewayParams['type'])) {
    http_response_code(503);
    die('Module Not Activated');
}
if (empty($gatewayParams['systemurl']) && class_exists('\WHMCS\Config\Setting')) {
    $gatewayParams['systemurl'] = \WHMCS\Config\Setting::getValue('SystemURL');
}

$controller = new PayController(Config::fromParams($gatewayParams), new WhmcsFunctions(), new CapsuleSessionStore());
$result = $controller->handle($_GET['invoice'] ?? 0, isset($_GET['token']) ? (string) $_GET['token'] : '');

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
if (isset($result['redirect'])) {
    header('Location: ' . $result['redirect'], true, 303);
    exit;
}
http_response_code($result['status']);
header('Content-Type: text/html; charset=utf-8');
echo '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Payment</title></head>'
    . '<body style="font-family:system-ui,sans-serif;max-width:520px;margin:15vh auto;padding:0 24px;color:#1f2937">'
    . '<h1 style="font-size:20px">Payment unavailable</h1><p>' . htmlspecialchars($result['error'], ENT_QUOTES) . '</p>'
    . '<p><a href="javascript:history.back()">Back to the invoice</a></p></body></html>';
