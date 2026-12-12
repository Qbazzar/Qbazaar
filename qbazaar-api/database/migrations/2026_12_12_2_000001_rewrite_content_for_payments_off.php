<?php

declare(strict_types=1);

use App\Services\Content\PaymentsOffContentRewriter;
use Illuminate\Database\Migrations\Migration;

/**
 * The privacy policy and the help category name promised payments, commission
 * and paid promotion, which are off for this stage. Only the seeded text is
 * replaced (see PaymentsOffContentRewriter); text the staff edited stays. It
 * is not reversed on rollback: nothing else depends on the old wording, and
 * the owner can paste the old policy back from /admin/pages if payments return.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PaymentsOffContentRewriter::class)->run();
    }
};
