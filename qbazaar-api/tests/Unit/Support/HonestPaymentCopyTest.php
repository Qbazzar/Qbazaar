<?php

declare(strict_types=1);

use Illuminate\Support\Arr;

/*
 * At launch there is no online gateway: the buyer pays the seller in cash at handover and QBazaar never holds
 * the money. User-facing strings (notifications, mail, SMS, errors) must not promise protection or speed that
 * does not exist. Admin and ledger files are staff-only and describe real bookkeeping, so they are not scanned.
 */
const HONEST_COPY_FILES = ['auth.php', 'business.php', 'catalog.php', 'chat.php', 'errors.php', 'messages.php', 'users.php'];

/** Keys where a flagged word is true, each with the reason. */
const HONEST_COPY_ALLOWED = [
    'messages.notifications.security_alert.body' => 'account security advice after a new sign-in, not a payment',
];

/** @return array<string, string> */
function honestCopyBanned(): array
{
    return [
        'guarantee' => '/guarantee|ضمان|نضمن/iu',
        'protection' => '/\bprotect(ed|ion|s)?\b|حماية|محمي/iu',
        'secure' => '/\bsecur(e|ely)\b|آمن|بأمان/iu',
        'multiplier' => '/\b\d+\s?x\b|\d+\s*ضعف|أضعاف/iu',
        'instant money' => '/instant(ly)?\s+(pay|payout|refund|money|transfer)|(دفع|تحويل|استرداد|أرباح)\s+فوري/iu',
        'payment received' => '/payment\s+received|تم\s+استلام\s+الدفع/iu',
        'trusted by' => '/trusted\s+by|الملايين/iu',
        'safe pay or escrow' => '/safe\s?pay|escrow|الدفع\s+الآمن/iu',
    ];
}

it('keeps user-facing API strings free of payment claims QBazaar cannot back', function (string $locale): void {
    $offences = [];
    foreach (HONEST_COPY_FILES as $file) {
        $lines = Arr::dot([basename($file, '.php') => require dirname(__DIR__, 3) . "/lang/{$locale}/{$file}"]);
        foreach ($lines as $key => $text) {
            if (! is_string($text) || array_key_exists($key, HONEST_COPY_ALLOWED)) {
                continue;
            }
            foreach (honestCopyBanned() as $label => $pattern) {
                if (preg_match($pattern, $text) === 1) {
                    $offences[] = "{$locale}: {$key} mentions {$label}";
                }
            }
        }
    }

    expect($offences)->toBe([]);
})->with(['en', 'ar']);

it('explains every allowed key and the key exists', function (): void {
    $messages = Arr::dot(['messages' => require dirname(__DIR__, 3) . '/lang/en/messages.php']);
    foreach (HONEST_COPY_ALLOWED as $key => $reason) {
        expect($messages)->toHaveKey($key)
            ->and(strlen($reason))->toBeGreaterThan(10);
    }
});
