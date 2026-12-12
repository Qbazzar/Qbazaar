<?php

/**
 * Creates the acceptance accounts in the THROWAWAY database of the runner.
 *
 *   ACCEPTANCE_ACCOUNTS_SPEC   accounts.spec.json
 *   ACCEPTANCE_CREDENTIALS_OUT where the generated logins are written (mode 0600, runner temp dir)
 *
 * Run from qbazaar-api with: php artisan tinker --execute="require getenv('ACCEPTANCE_ACCOUNTS_PHP');"
 * Passwords are random per run; the workflow masks them in the log. Nothing here is ever sent anywhere.
 */

use App\Actions\Social\UpdateBusinessProfileAction;
use App\Enums\AccountType;
use App\Enums\Language;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

$specPath = getenv('ACCEPTANCE_ACCOUNTS_SPEC');
$outPath = getenv('ACCEPTANCE_CREDENTIALS_OUT');

if (! $specPath || ! $outPath || ! str_contains((string) config('database.connections.mysql.host'), '127.0.0.1')) {
    throw new RuntimeException('accounts.php runs only against the local database of the acceptance stack');
}

$spec = json_decode((string) file_get_contents($specPath), true, 512, JSON_THROW_ON_ERROR)['accounts'];
$credentials = [];
$sequence = 0;

foreach ($spec as $entry) {
    $sequence++;
    $password = bin2hex(random_bytes(12));
    $kind = $entry['kind'];
    $email = str_replace('_', '-', $entry['key']) . '@acceptance.invalid';
    // Made-up but well formed Qatari mobile numbers, unique per account of this run.
    $phone = '+9745500' . sprintf('%04d', $sequence);

    $user = new User;
    $user->forceFill([
        'full_name' => $entry['name'],
        'email' => $email,
        'phone' => $phone,
        'password' => Hash::make($password),
        'status' => UserStatus::ACTIVE,
        'language' => Language::from($entry['language']),
        'account_type' => $kind === 'business_seller' ? AccountType::BUSINESS : AccountType::PRIVATE_INDIVIDUAL,
        'phone_verified' => true,
        'email_verified' => true,
    ])->save();

    if ($kind === 'staff') {
        $user->assignRole($entry['role']);
    }

    if ($kind === 'business_seller') {
        app(UpdateBusinessProfileAction::class)($user, [
            'business_name' => $entry['business_name'],
            'about' => 'Demo business created for the acceptance run.',
            'contact_phone' => $phone,
            'contact_email' => $email,
            'address' => 'Doha, Qatar',
        ]);
    }

    $credentials[$entry['key']] = [
        'id' => $user->id,
        'kind' => $kind,
        'role' => $entry['role'] ?? null,
        'name' => $entry['name'],
        'language' => $entry['language'],
        'email' => $email,
        'phone' => $phone,
        'password' => $password,
    ];
}

umask(0077);
file_put_contents($outPath, json_encode($credentials, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo 'created ' . count($credentials) . " acceptance accounts\n";
