<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per outbound SMS attempt. The recipient is stored masked (for the
 * admin list) and as a keyed hash (to correlate); the number and the text
 * are never stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_messages', function (Blueprint $table): void {
            $table->ulid('id')->primary();
            $table->string('provider', 16);
            $table->string('provider_message_id', 100)->nullable();
            $table->string('purpose', 24);
            $table->string('recipient_masked', 32);
            $table->char('recipient_hash', 64);
            $table->string('status', 16);
            $table->string('error_code', 100)->nullable();
            $table->string('error_description', 255)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'provider_message_id'], 'sms_messages_provider_msg_uq');
            $table->index(['status', 'created_at'], 'sms_messages_status_created_idx');
            $table->index(['provider', 'status', 'sent_at'], 'sms_messages_poll_idx');
            $table->index(['recipient_hash', 'created_at'], 'sms_messages_recipient_idx');
            $table->index('created_at', 'sms_messages_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_messages');
    }
};
