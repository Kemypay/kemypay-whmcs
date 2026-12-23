<?php
/**
 * KemyPay webhook endpoint for WHMCS: https://your-whmcs.example/modules/gateways/callback/kemypay.php
 *
 * Verifies the X-KemyPay-Signature header, then records the invoice payment once (addInvoicePayment with the session id
 * as transaction id, deduplicated by checkCbTransID), and logs every event in Billing → Gateway Log.
 *
 * @license MIT, Copyright (c) 2026 Kemite Group, LLC
 */

require_once __DIR__ . '/../../../init.php';
require_once __DIR__ . '/../../../includes/gatewayfunctions.php';
require_once __DIR__ . '/../../../includes/invoicefunctions.php';
require_once __DIR__ . '/../kemypay/lib/autoload.php';

use KemyPayWhmcs\CallbackHandler;
use KemyPayWhmcs\CapsuleSessionStore;
use KemyPayWhmcs\Config;
use KemyPayWhmcs\WhmcsFunctions;

$gatewayParams = getGatewayVariables('kemypay');
if (empty($gatewayParams['type'])) {
    http_response_code(503);
    die('Module Not Activated');
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    die('POST only');
}

$handler = new CallbackHandler(Config::fromParams($gatewayParams), new WhmcsFunctions(), new CapsuleSessionStore());
$result = $handler->handle((string) file_get_contents('php://input'), $_SERVER['HTTP_X_KEMYPAY_SIGNATURE'] ?? '');

http_response_code($result['status']);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(['message' => $result['message']]);
