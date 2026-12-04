<?php
declare(strict_types=1);

namespace App\Services;

/** Stops sending to BritishCRM for this run (limit reached or the key stopped working). */
final class CrmStop extends \RuntimeException
{
}
