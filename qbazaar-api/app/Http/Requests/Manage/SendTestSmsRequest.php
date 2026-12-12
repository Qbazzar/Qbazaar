<?php

declare(strict_types=1);

namespace App\Http\Requests\Manage;

/**
 * The test SMS goes to a number the admin types, so the action stays behind
 * integrations.manage and the integration-test throttle (3 a minute).
 */
class SendTestSmsRequest extends SendIntegrationTestRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['test_phone' => ['required', 'string', 'regex:/^\+[1-9]\d{6,14}$/']];
    }

    public function testPhone(): string
    {
        return (string) $this->validated('test_phone');
    }
}
