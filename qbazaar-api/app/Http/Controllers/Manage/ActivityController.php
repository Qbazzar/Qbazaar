<?php

declare(strict_types=1);

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Admin\SearchTerm;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

class ActivityController extends Controller
{
    private const string LOG_NAMES_CACHE_KEY = 'admin.activity.log_names';

    private const int LOG_NAMES_TTL_SECONDS = 300;

    public function index(Request $request): View
    {
        $search = $request->string('q')->toString();
        $term = SearchTerm::from($search);
        $like = $term?->contains();
        $logName = $request->string('log_name')->toString();

        // The DISTINCT scans the whole log, so it is kept for a few minutes.
        $logNames = Cache::remember(
            self::LOG_NAMES_CACHE_KEY,
            self::LOG_NAMES_TTL_SECONDS,
            fn () => Activity::query()->distinct()->orderBy('log_name')->pluck('log_name')->filter()->values()->all(),
        );
        $logNames = collect($logNames);

        $activities = Activity::query()
            ->with('subject')
            ->with(['causer' => function (Relation $causer): void {
                if ($causer instanceof MorphTo) {
                    $causer->morphWith([User::class => ['avatarMedia']]);
                }
            }])
            ->when(
                $term !== null,
                fn ($query) => $query->where('description', 'like', $like),
            )
            ->when(
                $logName !== '' && $logNames->contains($logName),
                fn ($query) => $query->where('log_name', $logName),
            )
            ->latest()
            ->paginate(30)
            ->withQueryString();

        return view('admin.activity.index', [
            'activities' => $activities,
            'search' => $search,
            'logName' => $logName,
            'logNames' => $logNames,
        ]);
    }
}
