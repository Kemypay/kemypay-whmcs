<?php

namespace KemyPayWhmcs;

use KemyPayWhmcs\Exception\InvalidArgumentException;

/**
 * Amounts as decimal strings, never floats.
 */
final class Amount
{
    const ZERO_DECIMAL = ['BIF', 'CLP', 'DJF', 'GNF', 'ISK', 'JPY', 'KMF', 'KRW', 'PYG', 'RWF', 'UGX', 'UYI', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];
    const THREE_DECIMALS = ['BHD', 'IQD', 'JOD', 'KWD', 'LYD', 'OMR', 'TND'];

    /** @return int */
    public static function decimals($currency)
    {
        $currency = strtoupper((string) $currency);
        if (in_array($currency, self::ZERO_DECIMAL, true)) {
            return 0;
        }
        if (in_array($currency, self::THREE_DECIMALS, true)) {
            return 3;
        }

        return 2;
    }

    /**
     * Invoice balance (decimal string) → amount string sent to KemyPay. "49" → "49.00" (USD), "5000.00" → "5000" (XAF).
     *
     * @return string
     */
    public static function fromBalance($balance, $currency)
    {
        if (is_float($balance)) {
            throw new InvalidArgumentException('Amounts must be strings, never floats.');
        }
        if (preg_match('/^(\d+)(?:\.(\d+))?$/', trim((string) $balance), $parts) !== 1) {
            throw new InvalidArgumentException('The invoice balance is not a positive decimal number.');
        }
        $integer = ltrim($parts[1], '0');
        $integer = $integer === '' ? '0' : $integer;
        $fraction = isset($parts[2]) ? rtrim($parts[2], '0') : '';
        $decimals = self::decimals($currency);
        if (strlen($fraction) > $decimals) {
            throw new InvalidArgumentException(sprintf('The invoice balance has more decimals than %s allows (%d).', strtoupper((string) $currency), $decimals));
        }
        if ($integer === '0' && $fraction === '') {
            throw new InvalidArgumentException('Nothing to pay: the invoice balance is zero.');
        }

        return $decimals === 0 ? $integer : $integer . '.' . str_pad($fraction, $decimals, '0');
    }

    /** Exact comparison ("49" equals "49.00"). */
    public static function equals($a, $b)
    {
        $na = self::normalize($a);

        return $na !== null && $na === self::normalize($b);
    }

    /** @return string|null */
    public static function normalize($value)
    {
        if (!is_string($value) || preg_match('/^(\d+)(?:\.(\d+))?$/', trim($value), $parts) !== 1) {
            return null;
        }
        $integer = ltrim($parts[1], '0');
        $fraction = isset($parts[2]) ? rtrim($parts[2], '0') : '';

        return ($integer === '' ? '0' : $integer) . ($fraction === '' ? '' : '.' . $fraction);
    }
}
