<?php

namespace KemyPayWhmcs\Tests;

use KemyPayWhmcs\SessionStore;

final class InMemorySessionStore implements SessionStore
{
    public $rows = [];

    public function find($sessionId)
    {
        return isset($this->rows[$sessionId]) ? $this->rows[$sessionId] : null;
    }

    public function latestForInvoice($invoiceId)
    {
        $found = null;
        foreach ($this->rows as $row) {
            if ((int) $row['invoice_id'] === (int) $invoiceId) {
                $found = $row;
            }
        }

        return $found;
    }

    public function countForInvoice($invoiceId)
    {
        return count(array_filter($this->rows, function ($row) use ($invoiceId) {
            return (int) $row['invoice_id'] === (int) $invoiceId;
        }));
    }

    public function add(array $row)
    {
        $row += ['status' => 'open'];
        $this->rows[$row['session_id']] = $row;
    }

    public function setStatus($sessionId, $status, array $from = null)
    {
        if (!isset($this->rows[$sessionId]) || ($from !== null && !in_array($this->rows[$sessionId]['status'], $from, true))) {
            return false;
        }
        $this->rows[$sessionId]['status'] = $status;

        return true;
    }
}
