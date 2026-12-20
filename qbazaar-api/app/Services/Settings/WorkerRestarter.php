<?php

declare(strict_types=1);

namespace App\Services\Settings;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\MasterSupervisor;
use Throwable;

/**
 * Queue workers boot once and keep the config they started with, so saving
 * integration credentials asks Horizon to terminate; the supervisor
 * (systemd) starts it again with the new settings.
 *
 * Horizon registers its artisan commands in the console only, so a web
 * request cannot call `horizon:terminate`. This does the same two things the
 * command does: signal the master supervisors and set the shared restart stamp.
 */
class WorkerRestarter
{
    public function __construct(
        private readonly MasterSupervisorRepository $masters,
        private readonly Cache $cache,
    ) {}

    public function restart(): void
    {
        try {
            foreach ($this->masterPids() as $pid) {
                $this->terminate($pid);
            }

            $this->cache->forever('illuminate:queue:restart', time());
        } catch (Throwable $e) {
            Log::warning('integration_settings.worker_restart_failed', ['exception' => $e::class]);
        }
    }

    /**
     * @return list<int>
     */
    private function masterPids(): array
    {
        $pids = [];

        foreach ($this->masters->all() as $master) {
            if (Str::startsWith((string) $master->name, MasterSupervisor::basename())) {
                $pids[] = (int) $master->pid;
            }
        }

        return $pids;
    }

    protected function terminate(int $pid): void
    {
        if ($pid > 0 && ! posix_kill($pid, SIGTERM)) {
            Log::warning('integration_settings.worker_restart_failed', ['reason' => posix_strerror(posix_get_last_error())]);
        }
    }
}
