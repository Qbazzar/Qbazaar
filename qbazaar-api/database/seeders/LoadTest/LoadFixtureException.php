<?php

declare(strict_types=1);

namespace Database\Seeders\LoadTest;

use RuntimeException;

/**
 * A load-fixture run that refused to start, with a message meant for the
 * person running the command.
 */
final class LoadFixtureException extends RuntimeException {}
