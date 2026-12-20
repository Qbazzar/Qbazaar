<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Throwable;

/**
 * View data for the HTML error pages.
 *
 * These pages render while the app may be broken, so nothing here may touch
 * the database, session, cache, settings or the Vite manifest unguarded.
 */
final class ErrorPage
{
    private const ICONS = [
        401 => 'lock', 403 => 'lock', 404 => 'search', 405 => 'ban',
        419 => 'clock', 429 => 'clock', 500 => 'alert', 503 => 'wrench',
    ];

    /** @return array<string, mixed> */
    public static function context(int $code, ?Request $request = null, ?Throwable $exception = null): array
    {
        $request ??= self::currentRequest();
        $locale = self::locale($request);
        $key = array_key_exists($code, self::ICONS) ? $code : 500;
        $t = static fn (string $path, array $replace = []): string => (string) __('errors.pages.' . $path, $replace, $locale);
        $retryAfter = self::retryAfter($exception);

        return [
            'code' => $code,
            'locale' => $locale,
            'dir' => $locale === 'ar' ? 'rtl' : 'ltr',
            'icon' => self::ICONS[$key],
            'title' => $t($key . '.title'),
            'message' => $t($key . '.message'),
            'brand' => $t('brand'),
            'codeLabel' => $t('code_label'),
            'hint' => $retryAfter !== null && $key === 429 ? $t('retry_after', ['seconds' => $retryAfter]) : null,
            'actions' => self::actions($key, $request, $t),
            'fontCss' => self::fontCss(),
        ];
    }

    public static function locale(?Request $request): string
    {
        if ($request === null) {
            return 'ar';
        }
        $lang = $request->query('lang');
        if (in_array($lang, ['ar', 'en'], true)) {
            return $lang;
        }
        if ($request->is('admin', 'admin/*')) {
            return 'ar';
        }
        foreach (explode(',', (string) $request->header('Accept-Language')) as $tag) {
            $short = substr(strtolower(trim(explode(';', $tag)[0])), 0, 2);
            if (in_array($short, ['ar', 'en'], true)) {
                return $short;
            }
        }

        return 'ar';
    }

    /** @return list<array{label: string, href: string, primary: bool}> */
    private static function actions(int $code, ?Request $request, callable $t): array
    {
        if ($code === 503) {
            return [];
        }
        $inAdmin = $request !== null && $request->is('admin', 'admin/*');
        $dashboard = ['label' => $t('actions.dashboard'), 'href' => url('/admin'), 'primary' => true];
        $login = ['label' => $t('actions.login'), 'href' => url('/admin/login'), 'primary' => false];
        $reload = ['label' => $t('actions.reload'), 'href' => $request?->url() ?? url('/'), 'primary' => true];
        $guest = ! self::hasUser();

        return match ($code) {
            401 => [array_merge($login, ['primary' => true])],
            419 => [$reload, $login],
            429 => [array_merge($reload, ['label' => $t('actions.retry')])],
            500 => $inAdmin ? [$dashboard] : [],
            default => $inAdmin ? ($guest ? [array_merge($login, ['primary' => true])] : [$dashboard]) : [],
        };
    }

    private static function hasUser(): bool
    {
        try {
            return auth()->guard('web')->hasUser();
        } catch (Throwable) {
            return false;
        }
    }

    private static function retryAfter(?Throwable $exception): ?int
    {
        if ($exception === null || ! method_exists($exception, 'getHeaders')) {
            return null;
        }
        $value = $exception->getHeaders()['Retry-After'] ?? null;

        return is_numeric($value) && (int) $value > 0 ? min((int) $value, 86400) : null;
    }

    private static function currentRequest(): ?Request
    {
        try {
            return app()->bound('request') ? app('request') : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Font-face rules from the built assets; empty (system fonts) when the manifest is missing. */
    private static function fontCss(): string
    {
        try {
            $kufi = Vite::asset('resources/fonts/noto-kufi-arabic-variable.woff2');
            $r400 = Vite::asset('resources/fonts/poppins-latin-400.woff2');
            $r600 = Vite::asset('resources/fonts/poppins-latin-600.woff2');
        } catch (Throwable) {
            return '';
        }
        $face = static fn (string $name, string $url, string $weight, string $range): string => sprintf(
            "@font-face{font-family:'%s';src:url('%s') format('woff2');font-weight:%s;font-display:swap;unicode-range:%s}",
            $name,
            e($url),
            $weight,
            $range,
        );
        $latin = 'U+0000-00FF,U+2000-206F,U+20AC';

        return $face('Noto Kufi Arabic', $kufi, '100 900', 'U+0020,U+00A0,U+0600-06FF,U+0750-077F,U+08A0-08FF,U+FB50-FDFF,U+FE70-FEFF,U+200C-200F')
            . $face('Poppins', $r400, '400', $latin)
            . $face('Poppins', $r600, '600 700', $latin);
    }
}
