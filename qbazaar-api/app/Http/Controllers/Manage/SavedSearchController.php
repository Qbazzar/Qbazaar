<?php

declare(strict_types=1);

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\SavedSearch;
use App\Support\Admin\SearchTerm;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SavedSearchController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->string('q')->toString();
        $term = SearchTerm::from($search);
        $like = $term?->contains();

        $savedSearches = SavedSearch::query()
            ->with(['user:id,full_name,email', 'user.avatarMedia'])
            ->when(
                $term !== null,
                fn ($query) => $query->where(function ($inner) use ($like): void {
                    $inner->where('name', 'like', $like)
                        ->orWhereHas('user', fn ($user) => $user->where('full_name', 'like', $like));
                }),
            )
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.saved-searches.index', [
            'savedSearches' => $savedSearches,
            'search' => $search,
        ]);
    }
}
