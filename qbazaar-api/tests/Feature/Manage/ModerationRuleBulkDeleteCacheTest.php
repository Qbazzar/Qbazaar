<?php

declare(strict_types=1);

use App\Enums\ModerationRuleLanguage;
use App\Enums\ModerationRuleType;
use App\Models\ModerationRule;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

it('drops the cached rules when several are deleted at once', function (): void {
    $this->withoutVite();
    $this->seed(RolesAndPermissionsSeeder::class);
    $staff = User::factory()->create();
    $staff->assignRole('moderator');
    actingAs($staff);

    $rule = ModerationRule::query()->create([
        'type' => ModerationRuleType::BANNED_WORD->value,
        'value' => 'spamword',
        'language' => ModerationRuleLanguage::ANY->value,
        'is_active' => true,
    ]);
    Cache::put(ModerationRule::CACHE_KEY_BANNED_WORDS, ['spamword'], 3600);

    $this->post(route('admin.moderation-rules.bulk-destroy'), ['ids' => [$rule->id]])->assertRedirect();

    expect(ModerationRule::query()->count())->toBe(0)
        ->and(Cache::has(ModerationRule::CACHE_KEY_BANNED_WORDS))->toBeFalse();
});
