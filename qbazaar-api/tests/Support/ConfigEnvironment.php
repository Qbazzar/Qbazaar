<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Evaluates a config file under a given environment, for tests of the env
 * keys a config file reads. The process environment is restored afterwards.
 */
final class ConfigEnvironment
{
    /**
     * @param array<string, string|null> $env null unsets the variable
     * @return array<string, mixed>
     */
    public static function load(string $file, array $env): array
    {
        $previous = [];

        foreach ($env as $name => $value) {
            $previous[$name] = [$_SERVER[$name] ?? null, $_ENV[$name] ?? null, getenv($name)];
            self::set($name, $value);
        }

        try {
            return require config_path($file);
        } finally {
            foreach ($previous as $name => [$server, $envValue, $process]) {
                self::set($name, $server ?? $envValue ?? ($process === false ? null : $process));
            }
        }
    }

    private static function set(string $name, ?string $value): void
    {
        if ($value === null) {
            unset($_SERVER[$name], $_ENV[$name]);
            putenv($name);

            return;
        }

        $_SERVER[$name] = $_ENV[$name] = $value;
        putenv("{$name}={$value}");
    }
}
