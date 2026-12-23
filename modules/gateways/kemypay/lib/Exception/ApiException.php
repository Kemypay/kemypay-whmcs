<?php

namespace KemyPayWhmcs\Exception;

use KemyPayWhmcs\Redactor;

/**
 * Error returned by the KemyPay API: stable code, message, details, HTTP status and request id.
 * Keys and webhook secrets never appear in the message.
 */
class ApiException extends \Exception
{
    /** @var string */
    private $errorCode;
    /** @var int */
    private $httpStatus;
    /** @var string */
    private $requestId;
    /** @var array */
    private $details;

    /**
     * @param string $message
     * @param string $errorCode
     * @param int    $httpStatus
     * @param string $requestId
     * @param array  $details
     */
    public function __construct($message, $errorCode = 'API_ERROR', $httpStatus = 0, $requestId = '', array $details = [])
    {
        parent::__construct(Redactor::clean((string) $message));
        $this->errorCode = (string) $errorCode;
        $this->httpStatus = (int) $httpStatus;
        $this->requestId = (string) $requestId;
        $this->details = $details;
    }

    /** @return string */
    public function getErrorCode()
    {
        return $this->errorCode;
    }

    /** @return int */
    public function getHttpStatus()
    {
        return $this->httpStatus;
    }

    /** @return string */
    public function getRequestId()
    {
        return $this->requestId;
    }

    /** @return array */
    public function getDetails()
    {
        return $this->details;
    }

    /**
     * @param string $code
     * @param string $message
     * @param int    $status
     * @param string $requestId
     * @param array  $details
     * @return ApiException
     */
    public static function fromApiError($code, $message, $status, $requestId, array $details)
    {
        if ($code === 'IDEMPOTENCY_CONFLICT') {
            return new IdempotencyException($message, $code, $status, $requestId, $details);
        }
        switch ((int) $status) {
            case 400:
            case 422:
                return new InvalidRequestException($message, $code, $status, $requestId, $details);
            case 401:
                return new AuthenticationException($message, $code, $status, $requestId, $details);
            case 403:
                return new PermissionException($message, $code, $status, $requestId, $details);
            case 404:
                return new NotFoundException($message, $code, $status, $requestId, $details);
            case 429:
                return new RateLimitException($message, $code, $status, $requestId, $details);
        }

        return new ApiException($message, $code, $status, $requestId, $details);
    }
}
