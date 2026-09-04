<?php
declare(strict_types=1);

namespace App\Services;

/**
 * A bootstrap security invariant could not be established. Requests must fail
 * closed until the server-side problem (normally runtime permissions) is fixed.
 */
final class SecurityInitializationException extends \RuntimeException
{
}
