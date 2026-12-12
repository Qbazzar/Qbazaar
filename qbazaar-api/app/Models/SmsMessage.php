<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SmsProvider;
use App\Enums\SmsPurpose;
use App\Enums\SmsStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property SmsProvider $provider
 * @property string|null $provider_message_id
 * @property SmsPurpose $purpose
 * @property string $recipient_masked
 * @property string $recipient_hash
 * @property SmsStatus $status
 * @property string|null $error_code
 * @property string|null $error_description
 * @property Carbon|null $sent_at
 * @property Carbon|null $delivered_at
 */
class SmsMessage extends Model
{
    use HasUlids;
    use MassPrunable;

    protected $table = 'sms_messages';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'provider', 'provider_message_id', 'purpose', 'recipient_masked', 'recipient_hash',
        'status', 'error_code', 'error_description', 'sent_at', 'delivered_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'provider' => SmsProvider::class,
            'purpose' => SmsPurpose::class,
            'status' => SmsStatus::class,
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    /**
     * Delivery history older than the retention window has no use.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(90));
    }
}
