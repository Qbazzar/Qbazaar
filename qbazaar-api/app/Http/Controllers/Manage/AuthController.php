<?php

declare(strict_types=1);

namespace App\Http\Controllers\Manage;

use App\Actions\Admin\LoginStaffAction;
use App\Enums\StaffLoginOutcome;
use App\Http\Controllers\Controller;
use App\Services\Admin\AdminAuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Session authentication for the custom /admin panel. Uses the stateful web
 * guard (cookie session) — distinct from the Sanctum token guard the public
 * API uses. Only active staff are allowed past the login gate.
 */
class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.login');
    }

    public function login(Request $request, LoginStaffAction $loginStaff): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $outcome = $loginStaff->execute($request, $credentials['email'], $credentials['password'], $request->boolean('remember'));

        if ($outcome === StaffLoginOutcome::TWO_FACTOR_REQUIRED) {
            return redirect()->route('admin.two-factor.challenge');
        }

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $request, AdminAuditLogger $audit): RedirectResponse
    {
        $user = $request->user();

        if ($user !== null) {
            $audit->recordSignIn('admin.logout', $user, (string) $request->ip());
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
