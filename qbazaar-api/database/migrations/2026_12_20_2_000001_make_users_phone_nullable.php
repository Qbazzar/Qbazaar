<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // An account that loses an unproven phone to its real owner keeps no number.
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Released accounts hold NULL, so give each a unique placeholder before the column turns NOT NULL again.
        DB::table('users')->whereNull('phone')->orderBy('id')->each(
            fn (object $row) => DB::table('users')->where('id', $row->id)->update(['phone' => 'released-' . $row->id]),
        );

        Schema::table('users', function (Blueprint $table) {
            $table->string('phone')->nullable(false)->change();
        });
    }
};
