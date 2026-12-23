<?php

namespace KemyPayWhmcs;

use WHMCS\Database\Capsule;

/**
 * Sessions stored in the WHMCS database, table mod_kemypay_sessions (created on first use).
 */
final class CapsuleSessionStore implements SessionStore
{
    const TABLE = 'mod_kemypay_sessions';

    /** @var bool */
    private static $ready = false;

    public function find($sessionId)
    {
        $this->ensureTable();
        $row = Capsule::table(self::TABLE)->where('session_id', (string) $sessionId)->first();

        return $row ? (array) $row : null;
    }

    public function latestForInvoice($invoiceId)
    {
        $this->ensureTable();
        $row = Capsule::table(self::TABLE)->where('invoice_id', (int) $invoiceId)->orderBy('id', 'desc')->first();

        return $row ? (array) $row : null;
    }

    public function countForInvoice($invoiceId)
    {
        $this->ensureTable();

        return (int) Capsule::table(self::TABLE)->where('invoice_id', (int) $invoiceId)->count();
    }

    public function add(array $row)
    {
        $this->ensureTable();
        Capsule::table(self::TABLE)->insert([
            'session_id' => (string) $row['session_id'],
            'invoice_id' => (int) $row['invoice_id'],
            'reference' => (string) $row['reference'],
            'amount' => (string) $row['amount'],
            'currency' => (string) $row['currency'],
            'mode' => (string) $row['mode'],
            'url' => (string) $row['url'],
            'expires_at' => (string) $row['expires_at'],
            'status' => isset($row['status']) ? (string) $row['status'] : 'open',
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    public function setStatus($sessionId, $status, array $from = null)
    {
        $this->ensureTable();
        $query = Capsule::table(self::TABLE)->where('session_id', (string) $sessionId);
        if ($from !== null) {
            $query->whereIn('status', $from);
        }

        return $query->update(['status' => (string) $status]) > 0;
    }

    private function ensureTable()
    {
        if (self::$ready) {
            return;
        }
        $schema = Capsule::schema();
        if (!$schema->hasTable(self::TABLE)) {
            $schema->create(self::TABLE, function ($table) {
                $table->increments('id');
                $table->string('session_id', 64)->unique();
                $table->unsignedInteger('invoice_id')->index();
                $table->string('reference', 100);
                $table->string('amount', 32);
                $table->string('currency', 3);
                $table->string('mode', 4);
                $table->text('url');
                $table->string('expires_at', 40);
                $table->string('status', 16)->default('open');
                $table->dateTime('created_at');
            });
        }
        self::$ready = true;
    }
}
