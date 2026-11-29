<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ties a device token to the session that registered it, so ending that
     * session (sign-out, revoke, burn, expiry) stops its pushes.
     *
     * The refresh token is the anchor, not the access token: access tokens
     * rotate every few minutes and sanctum:prune-expired deletes them a day
     * after they lapse, while the refresh token lives as long as the session.
     * Rotation moves the link to the new refresh token. Pruning a dead
     * refresh token takes its device tokens along (cascade).
     *
     * Nullable: rows registered before this column, and registrations made
     * without a refresh-token session, keep the previous behaviour.
     */
    public function up(): void
    {
        Schema::table('device_tokens', function (Blueprint $table) {
            $table->ulid('refresh_token_id')->nullable()->after('user_id');

            // Declared before the foreign key so MariaDB reuses it instead of
            // adding its own; SQLite has no implicit index on foreign keys.
            $table->index('refresh_token_id');
            $table->foreign('refresh_token_id')
                ->references('id')
                ->on('refresh_tokens')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('device_tokens', function (Blueprint $table) {
            $table->dropConstrainedForeignId('refresh_token_id');
        });
    }
};
