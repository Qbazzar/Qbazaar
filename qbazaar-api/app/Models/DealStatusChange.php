<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DealSubject;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One status move of a purchase request, offer or order: who did it (NULL
 * for the platform), why, and when. Written only by DealStageRecorder.
 *
 * @property string $id
 * @property DealSubject $subject_type
 * @property string $subject_id
 * @property string|null $from_status
 * @property string $to_status
 * @property string|null $actor_id
 * @property string|null $reason
 * @property Carbon $created_at
 */
class DealStatusChange extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $table = 'deal_status_changes';

    /** @var list<string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['subject_type' => DealSubject::class];
    }
}
