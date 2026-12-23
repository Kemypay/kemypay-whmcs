<?php

namespace KemyPayWhmcs;

/**
 * Masks anything that looks like a KemyPay key or webhook secret.
 */
final class Redactor
{
    /**
     * @param string $text
     * @return string
     */
    public static function clean($text)
    {
        $text = (string) preg_replace('/\b(sk|pk)_(test|live)_[A-Za-z0-9_\-]+/', '$1_$2_***', (string) $text);

        return (string) preg_replace('/\bwhsec_[A-Za-z0-9_\-]+/', 'whsec_***', $text);
    }
}
