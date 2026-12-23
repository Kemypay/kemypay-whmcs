<?php

namespace KemyPayWhmcs;

/**
 * The few WHMCS functions the module uses, behind an interface so the logic can be tested without WHMCS.
 */
interface Whmcs
{
    /** @return array GetInvoice result (invoiceid, userid, status, balance, total…) or [] */
    public function getInvoice($invoiceId);

    /** @return array client details (email, language, currency_code) or [] */
    public function getClient($clientId);

    /** WHMCS checkCbInvoiceID(): returns the invoice id, stops the script if it does not exist. */
    public function checkCbInvoiceID($invoiceId, $gatewayName);

    /** WHMCS checkCbTransID(): stops the script if this transaction id was already recorded. */
    public function checkCbTransID($transactionId);

    /** WHMCS addInvoicePayment(). */
    public function addInvoicePayment($invoiceId, $transactionId, $amount, $fee, $gatewayModule);

    /** WHMCS logTransaction() (Billing → Gateway Log). */
    public function logTransaction($gatewayName, $data, $status);
}
