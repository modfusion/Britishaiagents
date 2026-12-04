<?php
declare(strict_types=1);

namespace App\Services;

final class StripeException extends \RuntimeException
{
    public function __construct(string $message, int $status = 0, public readonly string $stripeCode = '')
    {
        parent::__construct($message, $status);
    }
}
