<?php
declare(strict_types=1);

namespace App\Services;

/** An AI error worth retrying: rate limits, overload, timeouts. */
final class AIRetryable extends \RuntimeException
{
}
