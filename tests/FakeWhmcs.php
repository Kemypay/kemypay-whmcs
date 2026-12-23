<?php

namespace KemyPayWhmcs\Tests;

use KemyPayWhmcs\Whmcs;

/**
 * Records every call. checkCbTransID() throws TransactionExists when WHMCS would stop the script.
 */
final class FakeWhmcs implements Whmcs
{
    public $invoices = [];
    public $clients = [];
    public $transactions = [];
    public $payments = [];
    public $logs = [];
    public $failPayment = false;

    public function getInvoice($invoiceId)
    {
        return isset($this->invoices[$invoiceId]) ? $this->invoices[$invoiceId] : [];
    }

    public function getClient($clientId)
    {
        return isset($this->clients[$clientId]) ? $this->clients[$clientId] : [];
    }

    public function checkCbInvoiceID($invoiceId, $gatewayName)
    {
        if (!isset($this->invoices[$invoiceId])) {
            throw new TransactionExists('Invoice ' . $invoiceId . ' not found: WHMCS stops the script.');
        }

        return (int) $invoiceId;
    }

    public function checkCbTransID($transactionId)
    {
        if (in_array($transactionId, $this->transactions, true)) {
            throw new TransactionExists('Transaction ' . $transactionId . ' already recorded: WHMCS stops the script.');
        }
    }

    public function addInvoicePayment($invoiceId, $transactionId, $amount, $fee, $gatewayModule)
    {
        if ($this->failPayment) {
            throw new \RuntimeException('Database is down');
        }
        $this->payments[] = compact('invoiceId', 'transactionId', 'amount', 'fee', 'gatewayModule');
        $this->transactions[] = $transactionId;
        $this->invoices[$invoiceId]['status'] = 'Paid';

        return true;
    }

    public function logTransaction($gatewayName, $data, $status)
    {
        $this->logs[] = compact('gatewayName', 'data', 'status');
    }
}

/** What WHMCS does with exit(): the test sees it as an exception. */
final class TransactionExists extends \RuntimeException
{
}
