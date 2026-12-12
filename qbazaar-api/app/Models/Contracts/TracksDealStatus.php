<?php

declare(strict_types=1);

namespace App\Models\Contracts;

use App\Enums\DealSubject;

/**
 * A model whose status moves are written to the deal status history.
 * Implemented by {@see \App\Models\Concerns\RecordsStatusHistory}.
 */
interface TracksDealStatus
{
    public function dealSubject(): DealSubject;

    /** A reason the model itself carries for its latest status, if any. */
    public function historyReason(): ?string;
}
