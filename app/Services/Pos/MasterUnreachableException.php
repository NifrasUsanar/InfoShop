<?php

namespace App\Services\Pos;

/**
 * The master cannot be reached.
 *
 * A counter keeps selling when this happens, so this is not an error that has
 * to stop anything: the sync waits for the next round.
 */
class MasterUnreachableException extends \RuntimeException
{
}
