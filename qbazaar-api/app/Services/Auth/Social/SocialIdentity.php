<?php

declare(strict_types=1);

namespace App\Services\Auth\Social;

use App\Enums\SocialProvider;

/**
 * The verified claims a social sign-in relies on. The email is only ever one
 * the provider vouched for. `nonce` is the id_token's nonce claim, and
 * `ticketId` is set when the identity was redeemed from a sign-up ticket.
 */
final readonly class SocialIdentity
{
    public function __construct(
        public SocialProvider $provider,
        public string $subject,
        public string $email,
        public ?string $name,
        public ?string $nonce = null,
        public ?string $ticketId = null,
    ) {}

    public function withName(?string $name): self
    {
        return $this->name !== null || $name === null
            ? $this
            : new self($this->provider, $this->subject, $this->email, $name, $this->nonce, $this->ticketId);
    }

    public function withTicketId(string $ticketId): self
    {
        return new self($this->provider, $this->subject, $this->email, $this->name, $this->nonce, $ticketId);
    }
}
