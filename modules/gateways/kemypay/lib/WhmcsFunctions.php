<?php

namespace KemyPayWhmcs;

/**
 * The real WHMCS functions (loaded by init.php, gatewayfunctions.php and invoicefunctions.php).
 */
final class WhmcsFunctions implements Whmcs
{
    public function getInvoice($invoiceId)
    {
        $result = localAPI('GetInvoice', ['invoiceid' => (int) $invoiceId]);

        return is_array($result) && isset($result['result']) && $result['result'] === 'success' ? $result : [];
    }

    public function getClient($clientId)
    {
        $result = localAPI('GetClientsDetails', ['clientid' => (int) $clientId, 'stats' => false]);
        if (!is_array($result) || !isset($result['result']) || $result['result'] !== 'success') {
            return [];
        }

        return isset($result['client']) && is_array($result['client']) ? $result['client'] : $result;
    }

    public function checkCbInvoiceID($invoiceId, $gatewayName)
    {
        return checkCbInvoiceID($invoiceId, $gatewayName);
    }

    public function checkCbTransID($transactionId)
    {
        checkCbTransID($transactionId);
    }

    public function addInvoicePayment($invoiceId, $transactionId, $amount, $fee, $gatewayModule)
    {
        return addInvoicePayment($invoiceId, $transactionId, $amount, $fee, $gatewayModule);
    }

    public function logTransaction($gatewayName, $data, $status)
    {
        logTransaction($gatewayName, $data, $status);
    }
}
