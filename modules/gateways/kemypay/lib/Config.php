<?php

namespace KemyPayWhmcs;

/**
 * Settings of the gateway, read from the WHMCS gateway parameters.
 */
final class Config
{
    /** @var array */
    private $params;

    public function __construct(array $params)
    {
        $this->params = $params;
    }

    public static function fromParams(array $params)
    {
        return new self($params);
    }

    /** @return bool */
    public function isTestMode()
    {
        return $this->flag('testMode', true);
    }

    /** @return string secret key of the current mode */
    public function secretKey()
    {
        return trim((string) $this->value($this->isTestMode() ? 'testSecretKey' : 'liveSecretKey'));
    }

    /** @return array<string, string> signing secrets by mode */
    public function webhookSecrets()
    {
        return array_filter([
            'live' => trim((string) $this->value('liveWebhookSecret')),
            'test' => trim((string) $this->value('testWebhookSecret')),
        ], 'strlen');
    }

    /** @return string[] methods to send; empty = both (the KemyPay default) */
    public function methods()
    {
        $value = (string) $this->value('methods', 'both');
        if ($value === 'crypto' || $value === 'mobile_money') {
            return [$value];
        }

        return [];
    }

    /** @return string browser or client */
    public function language()
    {
        return $this->value('language', 'browser') === 'client' ? 'client' : 'browser';
    }

    /** @return bool */
    public function sendEmail()
    {
        return $this->flag('sendEmail', true);
    }

    /** @return string */
    public function referencePrefix()
    {
        $prefix = (string) preg_replace('/[^A-Za-z0-9._:\-]/', '', (string) $this->value('referencePrefix', ''));

        return $prefix === '' ? 'whmcs-' : $prefix;
    }

    /** @return string */
    public function systemUrl()
    {
        return rtrim((string) $this->value('systemurl', ''), '/') . '/';
    }

    /** @return string */
    public function buttonLabel()
    {
        $label = trim((string) $this->value('langpaynow', ''));

        return $label !== '' ? $label : 'Pay now';
    }

    private function flag($name, $default)
    {
        // WHMCS saves a ticked "yesno" field as "on" and an unticked one as "": only a missing value takes the default.
        if (!array_key_exists($name, $this->params) || $this->params[$name] === null) {
            return $default;
        }

        return in_array(strtolower((string) $this->params[$name]), ['on', 'yes', '1', 'true'], true);
    }

    private function value($name, $default = null)
    {
        return array_key_exists($name, $this->params) ? $this->params[$name] : $default;
    }
}
