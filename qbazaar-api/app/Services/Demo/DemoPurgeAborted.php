<?php

declare(strict_types=1);

namespace App\Services\Demo;

use RuntimeException;

/** The purge refused to start because the selection looked unsafe. */
class DemoPurgeAborted extends RuntimeException {}
