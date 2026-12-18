<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Jobs\Catalog\WarmCatalogCacheJob;
use App\Jobs\Orders\ReleaseDueEscrowOrdersJob;
use App\Models\Ad;
use App\Models\User;
use App\Services\Ledger\LedgerReconciler;
use Closure;
use Database\Seeders\Demo\Content\DemoAdRenewer;
use Database\Seeders\Demo\DemoClock;
use Database\Seeders\Demo\DemoContext;
use Database\Seeders\Demo\DemoDataException;
use Database\Seeders\Demo\DemoMedia;
use Database\Seeders\Demo\DemoOptions;
use Database\Seeders\Demo\DemoRandom;
use Database\Seeders\Demo\Steps\SeedDeals;
use Database\Seeders\Demo\Steps\SeedEngagement;
use Database\Seeders\Demo\Steps\SeedListings;
use Database\Seeders\Demo\Steps\SeedModeration;
use Database\Seeders\Demo\Steps\SeedPeople;
use Database\Seeders\Demo\Steps\SeedPromotions;
use Database\Seeders\Demo\Steps\SeedPurchaseRequests;
use Database\Seeders\Demo\Steps\SeedSocialGraph;
use Database\Seeders\Demo\Steps\SeedWalletActivity;
use Illuminate\Database\Seeder;

/**
 * A realistic Qatar marketplace to click through: staff for every role,
 * private and business members, listings in every status with photos,
 * follows, favourites, chats, offers, "Buy now" requests, orders with
 * checkout and disputes, commission settlements, withdrawals, paid
 * promotions, reports and support tickets.
 *
 * Everything that has rules goes through the production actions and
 * services, so the data obeys the same invariants as real traffic and the
 * ledger reconciles at the end. Driven by `php artisan qbazaar:demo`.
 */
class DemoDataSeeder extends Seeder
{
    private ?DemoContext $context = null;

    public function __construct(
        private readonly DemoMedia $media,
        private readonly LedgerReconciler $reconciler,
        private readonly DemoAdRenewer $renewer,
    ) {}

    /**
     * @throws DemoDataException in production without confirmation, when demo data already exists, or when the ledger does not reconcile
     */
    public function run(?DemoOptions $options = null): void
    {
        $options ??= new DemoOptions;
        $this->ensureAllowedHere($options);
        $this->ensureNoDemoDataYet();

        $context = $this->context = new DemoContext($options, new DemoRandom, new DemoClock);
        app(LocationSeeder::class)->backfillCoordinates();

        $this->withDemoRuntime($options, fn () => Ad::withoutSyncingToSearch(function () use ($context): void {
            $this->step('Staff and members', fn () => app(SeedPeople::class)->run($context));
            $this->step('Follows and saved searches', fn () => app(SeedSocialGraph::class)->run($context));
            $this->step('Listings and photos', fn () => app(SeedListings::class)->run($context));
            $this->step('Favourites and browsing history', fn () => app(SeedEngagement::class)->run($context));
            $this->step('Chats, offers, orders and commission', fn () => app(SeedDeals::class)->run($context));
            $this->step('"Buy now" requests', fn () => app(SeedPurchaseRequests::class)->run($context));
            $this->step('Settlements, bank accounts and withdrawals', fn () => app(SeedWalletActivity::class)->run($context));
            $this->step('Paid promotions', fn () => app(SeedPromotions::class)->run($context));
            $this->step('Escrow release sweep', fn () => ReleaseDueEscrowOrdersJob::dispatchSync());
            $this->step('Reports, tickets and suspensions', fn () => app(SeedModeration::class)->run($context));
        }));

        $this->step('Fresh expiry for live listings', fn () => $this->renewer->renew(false, (int) config('qbazaar.demo.keep_alive_days'), reviveExpired: false, restagger: false));
        $this->step('Ledger reconciliation', fn () => $this->assertLedgerReconciles());
        $this->step('Catalog cache', fn () => WarmCatalogCacheJob::dispatchSync());
    }

    /**
     * The accounts to sign in with, for the summary.
     *
     * @return list<array{string, string}> label and email
     */
    public function accounts(): array
    {
        if ($this->context === null) {
            return [];
        }

        $staff = array_map(fn (string $role, User $user): array => [$role, $user->email], array_keys($this->context->staff), $this->context->staff);
        $members = array_map(fn (User $user): array => [$user->isBusiness() ? 'business member' : 'private member', $user->email], array_slice($this->context->members, 0, 2));

        return [...$staff, ...$members];
    }

    /**
     * `db:seed --class=DemoDataSeeder --force` would skip the command's
     * typed confirmation, so the seeder checks for it as well.
     */
    private function ensureAllowedHere(DemoOptions $options): void
    {
        if (app()->isProduction() && ! $options->confirmedForProduction) {
            throw new DemoDataException('Demo data is never seeded in production directly. Use `php artisan qbazaar:demo --force` and confirm.');
        }
    }

    private function ensureNoDemoDataYet(): void
    {
        if (User::withTrashed()->where('is_demo', false)->where('email', 'like', '%@' . DemoOptions::EMAIL_DOMAIN)->exists()) {
            throw new DemoDataException('Demo data is already in this database. Run `php artisan qbazaar:demo --fresh` to rebuild it.');
        }
    }

    /**
     * Listeners and jobs run inline so notifications, inbox counters and
     * ledger postings exist when the run ends; image conversions go to the
     * app's own queue unless asked to run inline. Nothing is mailed or
     * broadcast, and search is reindexed once at the end.
     *
     * @param Closure(): void $callback
     */
    private function withDemoRuntime(DemoOptions $options, Closure $callback): void
    {
        $mediaConnection = $options->syncMedia ? 'sync' : (string) config('queue.default');
        $overrides = [
            'queue.default' => 'sync',
            'media-library.queue_connection_name' => $mediaConnection,
            'broadcasting.default' => 'null',
            'mail.default' => 'array',
        ];
        $previous = array_combine(array_keys($overrides), array_map(fn (string $key): mixed => config($key), array_keys($overrides)));

        config($overrides);
        $this->media->useConnection($mediaConnection);

        try {
            $callback();
        } finally {
            config($previous);
            $this->media->cleanUp();
        }
    }

    private function assertLedgerReconciles(): void
    {
        $report = $this->reconciler->run();

        if (! $report->isClean()) {
            throw new DemoDataException('The demo ledger does not reconcile: ' . json_encode($report->toArray(), JSON_PRETTY_PRINT));
        }
    }

    /**
     * @param Closure(): mixed $work
     */
    private function step(string $label, Closure $work): void
    {
        if ($this->command === null) {
            $work();

            return;
        }

        $this->command->outputComponents()->task($label, $work);
    }
}
