<?php

declare(strict_types=1);

namespace App\Http\Controllers\Manage;

use App\Enums\ModerationRuleLanguage;
use App\Enums\ModerationRuleType;
use App\Http\Controllers\Controller;
use App\Models\ModerationRule;
use App\Support\Admin\SearchTerm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ModerationRuleController extends Controller
{
    public function index(Request $request): View
    {
        $type = $request->string('type')->toString();
        $language = $request->string('language')->toString();
        $search = $request->string('q')->toString();
        $term = SearchTerm::from($search);
        $like = $term?->contains();

        $rules = ModerationRule::query()
            ->when(
                in_array($type, array_column(ModerationRuleType::cases(), 'value'), true),
                fn ($query) => $query->where('type', $type),
            )
            ->when(
                in_array($language, array_column(ModerationRuleLanguage::cases(), 'value'), true),
                fn ($query) => $query->where('language', $language),
            )
            ->when(
                $term !== null,
                fn ($query) => $query->where('value', 'like', $like),
            )
            ->latest('updated_at')
            ->paginate(20)
            ->withQueryString();

        return view('admin.moderation-rules.index', [
            'rules' => $rules,
            'type' => $type,
            'language' => $language,
            'search' => $search,
            'types' => ModerationRuleType::cases(),
            'languages' => ModerationRuleLanguage::cases(),
        ]);
    }

    public function create(): View
    {
        return view('admin.moderation-rules.form', [
            'rule' => new ModerationRule(['is_active' => true, 'language' => ModerationRuleLanguage::ANY]),
            'types' => ModerationRuleType::cases(),
            'languages' => ModerationRuleLanguage::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        ModerationRule::query()->create($data);

        return redirect()
            ->route('admin.moderation-rules.index')
            ->with('status', __('admin.flash.rule_created'));
    }

    public function edit(ModerationRule $rule): View
    {
        return view('admin.moderation-rules.form', [
            'rule' => $rule,
            'types' => ModerationRuleType::cases(),
            'languages' => ModerationRuleLanguage::cases(),
        ]);
    }

    public function update(Request $request, ModerationRule $rule): RedirectResponse
    {
        $rule->update($this->validated($request));

        return redirect()
            ->route('admin.moderation-rules.index')
            ->with('status', __('admin.flash.rule_updated'));
    }

    public function destroy(ModerationRule $rule): RedirectResponse
    {
        $rule->delete();

        return redirect()
            ->route('admin.moderation-rules.index')
            ->with('status', __('admin.flash.rule_deleted'));
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:' . (int) config('qbazaar.admin.bulk_action_max')],
            'ids.*' => ['string', 'ulid', 'distinct'],
        ]);

        $count = ModerationRule::whereIn('id', $data['ids'])->delete();
        // A query-builder delete fires no model events, so the cached rules would linger.
        ModerationRule::flushCache();

        return back()->with('status', __('admin.flash.items_deleted', ['count' => $count]));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', 'string', 'in:' . implode(',', array_column(ModerationRuleType::cases(), 'value'))],
            'value' => ['required', 'string', 'max:255'],
            'language' => ['required', 'string', 'in:' . implode(',', array_column(ModerationRuleLanguage::cases(), 'value'))],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
