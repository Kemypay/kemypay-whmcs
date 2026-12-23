<?php

namespace KemyPayWhmcs;

use KemyPayWhmcs\Exception\InvalidArgumentException;
use KemyPayWhmcs\Exception\SignatureVerificationException;

/**
 * Verification of KemyPay webhooks (same algorithm as the official kemypay-php SDK).
 *
 * `X-KemyPay-Signature: t=<unix timestamp>,v1=<hex>`, `v1 = HMAC-SHA256(secret, "<timestamp>.<raw body>")`.
 * Deliveries older or newer than 300 seconds are refused.
 */
final class Webhook
{
    const SIGNATURE_HEADER = 'X-KemyPay-Signature';
    const DEFAULT_TOLERANCE = 300;

    /**
     * Verifies the delivery, then returns the decoded event.
     *
     * @param string      $payload raw body, exactly as received
     * @param string|null $signatureHeader
     * @param string      $secret
     * @param int         $tolerance
     * @param int|null    $now (tests)
     * @return array
     * @throws SignatureVerificationException
     * @throws \UnexpectedValueException signed, but not a KemyPay event
     */
    public static function constructEvent($payload, $signatureHeader, $secret, $tolerance = self::DEFAULT_TOLERANCE, $now = null)
    {
        self::verifySignature($payload, $signatureHeader, $secret, $tolerance, $now);
        $data = json_decode((string) $payload, true, 512, JSON_BIGINT_AS_STRING);
        if (!is_array($data) || !isset($data['id'], $data['type']) || !is_string($data['id']) || !is_string($data['type'])) {
            throw new \UnexpectedValueException('The webhook body is not a KemyPay event (no "id" or "type").');
        }

        return $data;
    }

    /**
     * @throws SignatureVerificationException
     */
    public static function verifySignature($payload, $signatureHeader, $secret, $tolerance = self::DEFAULT_TOLERANCE, $now = null)
    {
        if (trim((string) $secret) === '') {
            throw new InvalidArgumentException('The webhook signing secret is not set (Setup → Payments → Payment Gateways → KemyPay).');
        }
        list($timestamp, $signatures) = self::parseHeader((string) $signatureHeader);
        if ($timestamp === null || $signatures === []) {
            throw new SignatureVerificationException('Missing or malformed X-KemyPay-Signature header (expected "t=<timestamp>,v1=<signature>").');
        }
        $now = $now === null ? time() : (int) $now;
        if (abs($now - $timestamp) > (int) $tolerance) {
            throw new SignatureVerificationException(sprintf('Timestamp outside the tolerance of %d seconds: replayed or delayed delivery.', (int) $tolerance));
        }
        $expected = self::computeSignature($timestamp, (string) $payload, (string) $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return;
            }
        }

        throw new SignatureVerificationException('Signature mismatch: check the signing secret of the endpoint.');
    }

    /** @return string */
    public static function computeSignature($timestamp, $payload, $secret)
    {
        return hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
    }

    /** Builds a signature header, for tests. */
    public static function generateTestHeader($payload, $secret, $timestamp = null)
    {
        $timestamp = $timestamp === null ? time() : (int) $timestamp;

        return 't=' . $timestamp . ',v1=' . self::computeSignature($timestamp, $payload, $secret);
    }

    /**
     * @return array{0: int|null, 1: string[]}
     */
    private static function parseHeader($header)
    {
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $item) {
            $pair = explode('=', trim($item), 2);
            if (count($pair) !== 2) {
                continue;
            }
            list($key, $value) = $pair;
            if ($key === 't' && preg_match('/^\d{1,12}$/', $value) === 1) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && preg_match('/^[0-9a-fA-F]{64}$/', $value) === 1) {
                $signatures[] = strtolower($value);
            }
        }

        return [$timestamp, $signatures];
    }
}
