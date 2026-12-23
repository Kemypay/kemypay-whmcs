<?php

namespace KemyPayWhmcs;

/**
 * WHMCS client language → language code of the hosted page (38 languages).
 */
final class Language
{
    const WHMCS_TO_CODE = [
        'arabic' => 'ar', 'chinese' => 'zh', 'czech' => 'cs', 'danish' => 'da', 'dutch' => 'nl', 'english' => 'en',
        'estonian' => 'et', 'french' => 'fr', 'german' => 'de', 'hebrew' => 'he', 'hungarian' => 'hu', 'italian' => 'it',
        'norwegian' => 'nb', 'portuguese-br' => 'pt', 'portuguese-pt' => 'pt', 'romanian' => 'ro', 'russian' => 'ru',
        'spanish' => 'es', 'swedish' => 'sv', 'turkish' => 'tr', 'ukranian' => 'uk', 'ukrainian' => 'uk',
    ];

    /** @return string|null */
    public static function code($whmcsLanguage)
    {
        $key = strtolower(trim((string) $whmcsLanguage));

        return isset(self::WHMCS_TO_CODE[$key]) ? self::WHMCS_TO_CODE[$key] : null;
    }

    /** Adds &lang= to the hosted page URL. */
    public static function apply($url, $code)
    {
        if ($code === null || $code === '') {
            return $url;
        }

        return $url . (strpos($url, '?') === false ? '?' : '&') . 'lang=' . rawurlencode($code);
    }
}
