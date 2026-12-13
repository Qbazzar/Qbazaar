<?php

declare(strict_types=1);

use App\Services\Content\PaymentsOffContentRewriter;
use Illuminate\Database\Migrations\Migration;

/**
 * The privacy policy and the help category name promised payments, commission
 * and paid promotion, which are off for this stage. Only the seeded text is
 * replaced (see PaymentsOffContentRewriter); text the staff edited stays. Rolling
 * back restores the old wording by the same rule.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PaymentsOffContentRewriter::class)->run();
    }

    public function down(): void
    {
        app(PaymentsOffContentRewriter::class)->revert();
    }
};
