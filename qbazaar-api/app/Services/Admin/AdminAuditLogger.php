<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Models\User;
use App\Support\IdentifierNormalizer;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Database\Eloquent\Model;

/**
 * Single writer for the admin audit trail: every entry is caused by the
 * acting staff member, never by the account they acted on.
 *
 * Scoped per request so AuditAdminMutations can tell whether an action
 * already wrote a detailed entry and skip its generic one.
 */
#[Scoped]
class AdminAuditLogger
{
    public const LOG_NAME = 'admin';

    private bool $recorded = false;

    /**
     * @param array<string, mixed> $properties
     */
    public function record(User $admin, string $event, ?Model $subject = null, array $properties = []): void
    {
        $entry = activity(self::LOG_NAME)
            ->causedBy($admin)
            ->event($event)
            ->withProperties($properties);

        if ($subject !== null) {
            $entry->performedOn($subject);
        }

        $entry->log($event);

        $this->recorded = true;
    }

    /**
     * Sign-in, failure, lockout and sign-out of the panel. These routes sit
     * outside the audited group, and a failure has no signed-in staff member
     * to blame, so the email is kept masked (the IP is stored as in the
     * other admin entries).
     *
     * @param array<string, string> $extra
     */
    public function recordSignIn(string $event, ?User $staff, string $ip, ?string $email = null, array $extra = []): void
    {
        $properties = ['ip' => $ip] + $extra;

        if ($email !== null) {
            $properties['email'] = $this->maskEmail($email);
        }

        $entry = activity(self::LOG_NAME)->event($event)->withProperties($properties);

        if ($staff !== null) {
            $entry->causedBy($staff);
        }

        $entry->log($event);
    }

    public function hasRecorded(): bool
    {
        return $this->recorded;
    }

    public function forgetRecorded(): void
    {
        $this->recorded = false;
    }

    private function maskEmail(string $email): string
    {
        [$local, $domain] = explode('@', IdentifierNormalizer::normalize($email), 2) + [1 => ''];

        return mb_substr($local, 0, 2) . str_repeat('*', max(1, mb_strlen($local) - 2)) . '@' . $domain;
    }
}
