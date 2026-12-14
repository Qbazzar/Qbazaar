<?php

declare(strict_types=1);

namespace App\Notifications\Concerns;

use App\Services\Payments\PaymentsSwitch;

/**
 * Keeps a notice about money from reaching anyone while payments are off, even one queued before
 * the switch went off. A queued notification is split per channel when it is dispatched, so the
 * worker never asks `via()` again; `shouldSend()` is the check that runs at send time.
 */
trait HeldWhilePaymentsOff
{
    abstract protected function concernsMoney(): bool;

    public function shouldSend(mixed $notifiable, string $channel): bool
    {
        return ! $this->heldBack();
    }

    protected function heldBack(): bool
    {
        return $this->concernsMoney() && ! app(PaymentsSwitch::class)->enabled();
    }
}
