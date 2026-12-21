<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * A requested resource does not exist for the current user.
 * API controllers map it to HTTP 404; other RuntimeExceptions are server errors.
 */
class NotFoundException extends RuntimeException
{
}
