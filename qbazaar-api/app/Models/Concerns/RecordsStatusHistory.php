<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Enums\DealSubject;
use App\Models\Contracts\TracksDealStatus;
use App\Services\Deals\DealStageRecorder;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes a deal status history row whenever the model is created or its
 * `status` changes. Hooking the model (instead of every caller) is what
 * makes the history complete: a transition cannot skip it.
 *
 * @mixin Model
 */
trait RecordsStatusHistory
{
    abstract public function dealSubject(): DealSubject;

    public static function bootRecordsStatusHistory(): void
    {
        static::created(function (Model&TracksDealStatus $model): void {
            app(DealStageRecorder::class)->record($model, null, self::historyStatus($model->getAttribute('status') ?? $model->newQuery()->whereKey($model->getKey())->value('status')));
        });

        static::updated(function (Model&TracksDealStatus $model): void {
            if (! $model->wasChanged('status')) {
                return;
            }

            app(DealStageRecorder::class)->record(
                $model,
                (string) $model->getRawOriginal('status'),
                self::historyStatus($model->getAttribute('status')),
            );
        });
    }

    /**
     * A reason the model itself carries for its latest status, if any.
     */
    public function historyReason(): ?string
    {
        return null;
    }

    private static function historyStatus(mixed $status): string
    {
        return $status instanceof BackedEnum ? (string) $status->value : (string) $status;
    }
}
