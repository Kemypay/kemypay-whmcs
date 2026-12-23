<?php

namespace KemyPayWhmcs;

/**
 * The payment sessions this WHMCS created: which invoice, which amount, which status.
 *
 * A row: session_id, invoice_id, reference, amount, currency, mode, url, expires_at, status
 * (open, paying, paid, review, expired, cancelled), created_at.
 */
interface SessionStore
{
    /** @return array|null */
    public function find($sessionId);

    /** @return array|null the last session created for the invoice */
    public function latestForInvoice($invoiceId);

    /** @return int */
    public function countForInvoice($invoiceId);

    public function add(array $row);

    /**
     * Changes the status, only if the current status is one of $from (null = any). Atomic.
     *
     * @return bool true when the row was changed
     */
    public function setStatus($sessionId, $status, array $from = null);
}
