<?php
declare(strict_types=1);

namespace App\Services;

/** An agent may not work right now: paused by our team, stopped by the customer, or out of AI credits. */
final class AgentBlocked extends \RuntimeException
{
}
