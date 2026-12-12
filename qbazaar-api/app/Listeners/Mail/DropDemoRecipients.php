<?php

declare(strict_types=1);

namespace App\Listeners\Mail;

use App\Services\Sms\DemoRecipientGuard;
use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Runs for every outgoing message, queued or sync, so no Mailable or
 * notification needs to know about demo accounts. Demo recipients are removed
 * from To/Cc/Bcc; a message left with nobody is cancelled (returning false
 * stops the send).
 */
class DropDemoRecipients
{
    public function __construct(private readonly DemoRecipientGuard $demo) {}

    public function handle(MessageSending $event): ?bool
    {
        $message = $event->message;

        if (! $this->demo->enabled() || ! $message instanceof Email) {
            return null;
        }

        $to = $this->real($message->getTo());
        $cc = $this->real($message->getCc());
        $bcc = $this->real($message->getBcc());

        if ($to === [] && $cc === [] && $bcc === []) {
            return false;
        }

        $message->to(...$to);
        $message->cc(...$cc);
        $message->bcc(...$bcc);

        return null;
    }

    /**
     * @param list<Address> $addresses
     * @return list<Address>
     */
    private function real(array $addresses): array
    {
        return array_values(array_filter($addresses, fn (Address $a): bool => ! $this->demo->isDemoEmail($a->getAddress())));
    }
}
