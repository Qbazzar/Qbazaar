<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When the stored original of an ad or chat photo was found or made free of
 * camera metadata (EXIF, GPS, XMP...). Until then the API withholds the
 * original's URL. Existing rows stay null: `media:strip-metadata` checks
 * them on the low queue, and the index lets it find the ones left.
 */
return new class extends Migration
{
    private const string INDEX = 'media_metadata_stripped_at_idx';

    public function up(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            $table->timestamp('metadata_stripped_at')->nullable()->after('phash_int');
            $table->index('metadata_stripped_at', self::INDEX);
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            $table->dropIndex(self::INDEX);
            $table->dropColumn('metadata_stripped_at');
        });
    }
};
