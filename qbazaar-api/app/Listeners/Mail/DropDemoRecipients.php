<?php

declare(strict_types=1);

namespace App\Listeners\Mail;

use App\Services\Sms\DemoRecipientGuard;
use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Address;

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

        if (! $this->demo->enabled()) {
            return null;
        }

        $before = [$message->getTo(), $message->getCc(), $message->getBcc()];
        [$to, $cc, $bcc] = array_map($this->real(...), $before);

        if ($to === [] && $cc === [] && $bcc === []) {
            return false;
        }

        // Normal mail is left exactly as it was.
        if (count($to) === count($before[0]) && count($cc) === count($before[1]) && count($bcc) === count($before[2])) {
            return null;
        }

        $message->to(...$to);
        $message->cc(...$cc);
        $message->bcc(...$bcc);

        return null;
    }

    /**
     * @param array<Address> $addresses
     * @return list<Address>
     */
    private function real(array $addresses): array
    {
        return array_values(array_filter($addresses, fn (Address $a): bool => ! $this->demo->isDemoEmail($a->getAddress())));
    }
}
