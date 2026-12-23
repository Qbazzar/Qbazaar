<?php

declare(strict_types=1);

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\HelpCategory;
use App\Rules\KnownIconName;
use App\Support\Admin\SearchTerm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HelpCategoryController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->string('q')->toString();
        $term = SearchTerm::from($search);
        $like = $term?->contains();

        $categories = HelpCategory::query()
            ->withCount('articles')
            ->when(
                $term !== null,
                fn ($query) => $query->where(function ($inner) use ($like): void {
                    $inner->where('name->ar', 'like', $like)
                        ->orWhere('name->en', 'like', $like)
                        ->orWhere('slug', 'like', $like);
                }),
            )
            ->orderBy('display_order')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.help-categories.index', [
            'categories' => $categories,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('admin.help-categories.form', ['category' => new HelpCategory]);
    }

    public function store(Request $request): RedirectResponse
    {
        HelpCategory::create($this->validated($request));
        $this->flushCache();

        return redirect()
            ->route('admin.help-categories.index')
            ->with('status', __('admin.flash.help_category_created'));
    }

    public function edit(HelpCategory $help_category): View
    {
        // A side-card figure: if it fails the form still opens and the card says so.
        rescue(fn () => $help_category->loadCount([
            'articles',
            'articles as published_articles_count' => fn (Builder $query): Builder => $query->where('is_published', true),
        ]));

        return view('admin.help-categories.form', ['category' => $help_category]);
    }

    public function update(Request $request, HelpCategory $help_category): RedirectResponse
    {
        $help_category->update($this->validated($request, $help_category));
        $this->flushCache();

        return redirect()
            ->route('admin.help-categories.index')
            ->with('status', __('admin.flash.help_category_updated'));
    }

    public function destroy(HelpCategory $help_category): RedirectResponse
    {
        $help_category->delete();
        $this->flushCache();

        return redirect()
            ->route('admin.help-categories.index')
            ->with('status', __('admin.flash.help_category_deleted'));
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:' . (int) config('qbazaar.admin.bulk_action_max')],
            'ids.*' => ['string', 'ulid', 'distinct'],
        ]);

        $count = HelpCategory::whereIn('id', $data['ids'])->delete();
        $this->flushCache();

        return back()->with('status', __('admin.flash.items_deleted', ['count' => $count]));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?HelpCategory $category = null): array
    {
        $validated = $request->validate([
            'slug' => ['required', 'string', 'max:64', 'alpha_dash', Rule::unique('help_categories', 'slug')->ignore($category?->id)],
            'icon' => ['nullable', 'string', 'max:64', new KnownIconName($category?->icon)],
            'display_order' => ['required', 'integer', 'min:0'],
            'name_ar' => ['required', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'description_ar' => ['nullable', 'string', 'max:1000'],
            'description_en' => ['nullable', 'string', 'max:1000'],
        ]);

        return [
            'slug' => $validated['slug'],
            'icon' => $validated['icon'] ?? null,
            'display_order' => $validated['display_order'],
            'name' => ['ar' => $validated['name_ar'], 'en' => $validated['name_en'] ?? ''],
            'description' => [
                'ar' => $validated['description_ar'] ?? '',
                'en' => $validated['description_en'] ?? '',
            ],
        ];
    }

    private function flushCache(): void
    {
        Cache::forget('help.categories');
    }
}
