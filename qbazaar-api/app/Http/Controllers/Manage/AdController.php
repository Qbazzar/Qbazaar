<?php

declare(strict_types=1);

namespace App\Http\Controllers\Manage;

use App\Actions\Ads\ToggleAdFeaturedAction;
use App\Enums\AdStatus;
use App\Enums\Condition;
use App\Enums\PriceType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Manage\Moderation\BulkSanctionAdsRequest;
use App\Http\Requests\Manage\Moderation\SanctionRequest;
use App\Models\Ad;
use App\Models\Category;
use App\Models\Location;
use App\Models\User;
use App\Rules\NoMarkup;
use App\Services\Admin\Ads\AdDetailPanels;
use App\Services\Ads\AdLifecycleService;
use App\Services\Moderation\SanctionService;
use App\Support\Admin\SearchTerm;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\View\View;

class AdController extends Controller
{
    public function __construct(private readonly AdLifecycleService $lifecycle) {}

    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();
        $search = $request->string('q')->toString();
        $like = SearchTerm::from($search)?->contains();

        $ads = Ad::query()
            ->with(['user.avatarMedia', 'category', 'primaryImage'])
            ->when(
                in_array($status, array_column(AdStatus::cases(), 'value'), true),
                fn ($query) => $query->where('status', $status),
            )
            ->when(
                $search !== '',
                fn ($query) => $query->where(function ($inner) use ($search, $like): void {
                    $inner->when($like !== null, fn ($titles) => $titles->where('title', 'like', $like))
                        ->orWhere('id', $search);
                }),
            )
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.ads.index', [
            'ads' => $ads,
            'status' => $status,
            'search' => $search,
            'statuses' => AdStatus::cases(),
        ]);
    }

    public function show(#[CurrentUser] User $viewer, Ad $ad, AdDetailPanels $panels): View
    {
        return view('admin.ads.show', $panels->forShow($ad, $viewer));
    }

    public function edit(Ad $ad, AdDetailPanels $panels): View
    {
        return view('admin.ads.edit', [
            ...$panels->forEdit($ad),
            'categories' => $this->categoryOptions(),
            'locations' => $this->locationOptions(),
            'priceTypes' => PriceType::cases(),
            'conditions' => Condition::cases(),
        ]);
    }

    public function update(Request $request, Ad $ad): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255', new NoMarkup],
            'description' => ['required', 'string', new NoMarkup],
            'category_id' => ['required', Rule::exists('categories', 'id')],
            'location_id' => ['required', Rule::exists('locations', 'id')],
            'price' => ['nullable', 'numeric', 'min:0'],
            'price_type' => ['required', new Enum(PriceType::class)],
            'condition' => ['nullable', new Enum(Condition::class)],
            'featured' => ['boolean'],
        ]);

        // Featuring has its own permission, so an edit alone never changes it.
        $canFeature = (bool) $request->user()?->can('ads.feature');
        $ad->update([
            ...Arr::except($data, 'featured'),
            ...($canFeature ? ['featured' => $request->boolean('featured')] : []),
        ]);

        return redirect()
            ->route('admin.ads.show', $ad)
            ->with('status', __('admin.flash.ad_updated'));
    }

    /** @return array<string, string> */
    private function categoryOptions(): array
    {
        return Category::query()
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (Category $c): array => [$c->id => $c->getLocalizedName(app()->getLocale())])
            ->all();
    }

    /** @return array<string, string> */
    private function locationOptions(): array
    {
        return Location::query()
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (Location $l): array => [$l->id => $l->getLocalizedName(app()->getLocale())])
            ->all();
    }

    public function approve(Ad $ad): RedirectResponse
    {
        $this->lifecycle->approve($ad);

        return back()->with('status', __('admin.actions.ad_approved'));
    }

    public function reject(SanctionRequest $request, Ad $ad): RedirectResponse
    {
        $input = $request->sanction();
        $this->lifecycle->reject($ad, $input->summary(), $input->reason);

        return back()->with('status', __('admin.actions.ad_rejected'));
    }

    public function suspend(SanctionRequest $request, #[CurrentUser] User $actor, Ad $ad, SanctionService $sanctions): RedirectResponse
    {
        $sanctions->suspendAd($actor, $ad, $request->sanction());

        return back()->with('status', __('admin.actions.ad_suspended'));
    }

    public function unsuspend(Ad $ad): RedirectResponse
    {
        $this->lifecycle->unblock($ad);

        return back()->with('status', __('admin.actions.ad_unsuspended'));
    }

    public function toggleFeature(Ad $ad, ToggleAdFeaturedAction $toggleFeatured): RedirectResponse
    {
        $featured = $toggleFeatured($ad);

        return back()->with('status', __($featured ? 'admin.flash.ad_featured' : 'admin.flash.ad_unfeatured'));
    }

    public function forceExpire(Ad $ad): RedirectResponse
    {
        $this->lifecycle->expire($ad);

        return back()->with('status', __('admin.flash.ad_expired'));
    }

    public function destroy(SanctionRequest $request, #[CurrentUser] User $actor, Ad $ad, SanctionService $sanctions): RedirectResponse
    {
        $sanctions->removeAd($actor, $ad, $request->sanction());

        return redirect()
            ->route('admin.ads.index')
            ->with('status', __('admin.moderation.flash.ad_removed'));
    }

    public function bulkDestroy(BulkSanctionAdsRequest $request, #[CurrentUser] User $actor, SanctionService $sanctions): RedirectResponse
    {
        $selected = $request->adIds();
        $removed = $sanctions->removeAds($actor, $selected, $request->sanction());
        $skipped = count($selected) - $removed;

        $message = (string) __('admin.moderation.flash.ads_removed', ['count' => $removed]);

        return back()->with('status', $skipped > 0
            ? $message . ' ' . __('admin.moderation.flash.ads_already_removed', ['count' => $skipped])
            : $message);
    }
}
