<?php

declare(strict_types=1);

use App\Services\Settings\WorkerRestarter;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\MasterSupervisor;

it('signals this host\'s Horizon masters and sets the restart stamp without the console command', function (): void {
    $masters = Mockery::mock(MasterSupervisorRepository::class);
    $masters->shouldReceive('all')->once()->andReturn([
        (object) ['name' => MasterSupervisor::basename() . '-ab12', 'pid' => 4242],
        (object) ['name' => 'another-host-cd34', 'pid' => 9999],
    ]);

    $restarter = new class($masters, app(Repository::class)) extends WorkerRestarter
    {
        /** @var list<int> */
        public array $signalled = [];

        protected function terminate(int $pid): void
        {
            $this->signalled[] = $pid;
        }
    };

    $restarter->restart();

    expect($restarter->signalled)->toBe([4242])
        ->and(Cache::get('illuminate:queue:restart'))->not->toBeNull();
});
