<?php

declare(strict_types=1);

namespace App\Http\Requests\Manage;

use App\Models\User;

/**
 * The test email goes to the signed-in admin unless they type another
 * address, so an admin on a demo account can still verify real delivery.
 */
class SendTestEmailRequest extends SendIntegrationTestRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['test_email' => ['nullable', 'string', 'email:rfc', 'max:190']];
    }

    public function testEmail(): string
    {
        $typed = trim((string) $this->validated('test_email', ''));

        /** @var User $admin */
        $admin = $this->user();

        return $typed !== '' ? $typed : $admin->email;
    }
}
