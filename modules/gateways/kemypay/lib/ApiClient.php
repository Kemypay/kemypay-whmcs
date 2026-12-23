<?php

namespace KemyPayWhmcs;

use KemyPayWhmcs\Exception\ApiConnectionException;
use KemyPayWhmcs\Exception\ApiException;
use KemyPayWhmcs\Exception\InvalidArgumentException;
use KemyPayWhmcs\Exception\RateLimitException;

/**
 * Minimal KemyPay API client: payment sessions only, with cURL.
 *
 * Contract of every official KemyPay SDK: `User-Agent: KemyPay-SDK/php/<version>`, `X-KemyPay-Client`, a new
 * `X-Request-ID` per attempt, amounts as strings only, typed errors, keys never in errors, retries with a growing wait
 * on GET only (network error, timeout, 429, 5xx), never on POST.
 */
class ApiClient
{
    const API_BASE = 'https://api.kemypay.com/v1';
    const DEFAULT_TIMEOUT = 30;
    const DEFAULT_MAX_RETRIES = 2;
    const INITIAL_RETRY_DELAY = 0.5;
    const MAX_RETRY_DELAY = 5.0;

    /** @var string */
    private $secretKey;
    /** @var callable function (string $method, string $url, array $headers, ?string $body, int $timeout): array{status:int, body:string} */
    private $transport;
    /** @var callable */
    private $sleep;
    /** @var int */
    private $timeout;
    /** @var int */
    private $maxRetries;

    /**
     * @param string        $secretKey sk_test_… or sk_live_…
     * @param callable|null $transport HTTP transport (default: cURL)
     * @param array         $options   timeout, max_retries, sleep (tests)
     */
    public function __construct($secretKey, $transport = null, array $options = [])
    {
        $secretKey = trim((string) $secretKey);
        if (strpos($secretKey, 'pk_') === 0) {
            throw new InvalidArgumentException('This is a publishable key (pk_…). The module needs the secret key (sk_test_… or sk_live_…) of your KemyPay business account.');
        }
        if (preg_match('/^sk_(test|live)_[A-Za-z0-9_\-]+$/', $secretKey) !== 1) {
            throw new InvalidArgumentException('The secret key must start with sk_test_ or sk_live_ (Developers → API keys in your KemyPay space).');
        }
        $this->secretKey = $secretKey;
        $this->transport = $transport !== null ? $transport : [__CLASS__, 'curlTransport'];
        $this->sleep = isset($options['sleep']) && is_callable($options['sleep']) ? $options['sleep'] : static function ($seconds) {
            if ($seconds > 0) {
                usleep((int) round($seconds * 1000000));
            }
        };
        $this->timeout = isset($options['timeout']) ? max(1, (int) $options['timeout']) : self::DEFAULT_TIMEOUT;
        $this->maxRetries = isset($options['max_retries']) ? max(0, (int) $options['max_retries']) : self::DEFAULT_MAX_RETRIES;
    }

    /** @return string test or live */
    public function getMode()
    {
        return strpos($this->secretKey, 'sk_live_') === 0 ? 'live' : 'test';
    }

    /**
     * POST /v1/payment-sessions. Never retried automatically: send it again with the same reference to get the
     * same session.
     *
     * @param array $params
     * @return array
     */
    public function createPaymentSession(array $params)
    {
        if (!isset($params['amount']) || !is_string($params['amount'])) {
            throw new InvalidArgumentException('The amount must be a string such as "49.00", never a number.');
        }
        if (preg_match('/^\d+(\.\d+)?$/', $params['amount']) !== 1) {
            throw new InvalidArgumentException('The amount must be a positive decimal string such as "49.00".');
        }
        if (empty($params['currency']) || !is_string($params['currency'])) {
            throw new InvalidArgumentException('The currency (ISO 4217 code) is required.');
        }

        return $this->request('POST', '/payment-sessions', $params);
    }

    /**
     * GET /v1/payment-sessions/{id}.
     *
     * @param string $id
     * @return array
     */
    public function retrievePaymentSession($id)
    {
        if (preg_match('/^[A-Za-z0-9\-]{1,64}$/', (string) $id) !== 1) {
            throw new InvalidArgumentException('Invalid payment session id.');
        }

        return $this->request('GET', '/payment-sessions/' . rawurlencode((string) $id));
    }

    /**
     * @param string     $method
     * @param string     $path
     * @param array|null $body
     * @return mixed the data of the KemyPay envelope
     */
    public function request($method, $path, $body = null)
    {
        $attempt = 0;
        while (true) {
            try {
                return $this->send($method, $path, $body);
            } catch (ApiException $error) {
                $delay = $this->retryDelay($method, $error, $attempt);
                if ($delay === null) {
                    throw $error;
                }
                call_user_func($this->sleep, $delay);
                ++$attempt;
            }
        }
    }

    /**
     * @return float|null
     */
    private function retryDelay($method, ApiException $error, $attempt)
    {
        if ($method !== 'GET' || $attempt >= $this->maxRetries) {
            return null;
        }
        $backoff = min(self::MAX_RETRY_DELAY, self::INITIAL_RETRY_DELAY * pow(2, $attempt));
        if ($error instanceof RateLimitException) {
            $wait = $error->getRetryAfter() !== null ? (float) $error->getRetryAfter() : $backoff;

            return $wait <= self::MAX_RETRY_DELAY ? $wait : null;
        }
        if ($error instanceof ApiConnectionException || $error->getHttpStatus() >= 500) {
            return $backoff;
        }

        return null;
    }

    /**
     * @return mixed
     */
    private function send($method, $path, $body)
    {
        $requestId = self::newRequestId();
        $headers = [
            'Authorization' => 'Bearer ' . $this->secretKey,
            'Accept' => 'application/json',
            'User-Agent' => 'KemyPay-SDK/php/' . Version::VERSION . ' (kemypay-whmcs) PHP/' . PHP_VERSION,
            'X-KemyPay-Client' => 'kemypay-whmcs/' . Version::VERSION,
            'X-Request-ID' => $requestId,
        ];
        $json = null;
        if ($body !== null) {
            $json = (string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $headers['Content-Type'] = 'application/json';
        }

        $response = call_user_func($this->transport, $method, self::API_BASE . $path, $headers, $json, $this->timeout);
        $status = isset($response['status']) ? (int) $response['status'] : 0;
        $raw = isset($response['body']) ? (string) $response['body'] : '';
        $envelope = $raw === '' ? null : json_decode($raw, true, 512, JSON_BIGINT_AS_STRING);
        $envelope = is_array($envelope) ? $envelope : null;
        $meta = $envelope !== null && isset($envelope['meta']) && is_array($envelope['meta']) ? $envelope['meta'] : [];
        $id = isset($meta['request_id']) && is_string($meta['request_id']) ? $meta['request_id'] : $requestId;

        if ($status >= 200 && $status < 300 && $envelope !== null && (isset($envelope['success']) ? $envelope['success'] : true) !== false && array_key_exists('data', $envelope)) {
            return $envelope['data'];
        }
        $error = $envelope !== null && isset($envelope['error']) && is_array($envelope['error']) ? $envelope['error'] : null;
        if ($error !== null && isset($error['code']) && is_string($error['code']) && $error['code'] !== '') {
            throw ApiException::fromApiError(
                $error['code'],
                isset($error['message']) && is_string($error['message']) ? $error['message'] : 'The request was refused.',
                $status,
                $id,
                isset($error['details']) && is_array($error['details']) ? $error['details'] : []
            );
        }

        throw ApiException::fromApiError('API_ERROR', sprintf('Unexpected answer from KemyPay (HTTP %d).', $status), $status, $id, []);
    }

    /**
     * Default transport: cURL.
     *
     * @return array{status: int, body: string}
     */
    public static function curlTransport($method, $url, array $headers, $body, $timeout)
    {
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);
        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
        }
        $raw = curl_exec($handle);
        if ($raw === false) {
            $errno = curl_errno($handle);
            $message = curl_error($handle);
            curl_close($handle);
            $timedOut = $errno === 28;
            $hint = $method === 'GET'
                ? 'Check the connection and try again.'
                : 'The call may or may not have reached KemyPay: it is safe to try again, the same invoice reference returns the same session.';
            throw new ApiConnectionException(($timedOut ? 'No answer from KemyPay in time. ' : 'Could not reach KemyPay. ') . $hint . ' (' . $message . ')', $timedOut ? 'TIMEOUT' : 'NETWORK_ERROR', 0, $headers['X-Request-ID']);
        }
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);

        return ['status' => $status, 'body' => (string) $raw];
    }

    /** @return string req_<24 hex> */
    public static function newRequestId()
    {
        return 'req_' . bin2hex(random_bytes(12));
    }
}
