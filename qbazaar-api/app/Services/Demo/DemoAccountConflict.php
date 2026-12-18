<?php

declare(strict_types=1);

namespace App\Services\Demo;

use RuntimeException;

/**
 * A real account already holds the email or phone a demo account needs.
 * Refused instead of taking that account over.
 */
class DemoAccountConflict extends RuntimeException {}
