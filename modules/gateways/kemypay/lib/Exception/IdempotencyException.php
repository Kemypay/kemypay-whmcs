<?php

namespace KemyPayWhmcs\Exception;

/** 409 IDEMPOTENCY_CONFLICT: the reference was already used with another body. */
class IdempotencyException extends ApiException
{
}
