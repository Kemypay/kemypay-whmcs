<?php

namespace KemyPayWhmcs\Exception;

/** 429: too many calls. */
class RateLimitException extends ApiException
{
    /** @return int|null Seconds to wait, when the API says it. */
    public function getRetryAfter()
    {
        $details = $this->getDetails();

        return isset($details['retry_after']) && is_numeric($details['retry_after']) ? (int) $details['retry_after'] : null;
    }
}
