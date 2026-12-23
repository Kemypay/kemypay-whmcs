<?php
/**
 * Test bootstrap: no WHMCS install (it is commercial), no network, no real key.
 * The WHMCS functions are reached through the KemyPayWhmcs\Whmcs interface, replaced by FakeWhmcs in tests.
 */

define('WHMCS', true);

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../modules/gateways/kemypay.php';
