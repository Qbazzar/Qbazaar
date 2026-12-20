<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\LoadTest\LoadFixtureException;
use Database\Seeders\LoadTest\LoadUserTokens;
use Illuminate\Console\Command;

/**
 * Tokens, conversations and draft listings for chat.js, upload.js and
 * capacity.js (DOCS/LOAD-TEST.md). Prints counts only; the tokens go to a
 * file that never leaves the test machine. Never in production.
 */
class GenerateLoadUsersCommand extends Command
{
    protected $signature = 'qbazaar:load-users
        {--count=2000 : Fixture members to prepare}
        {--file= : Where to write the users file for k6 (default storage/app/k6-users.json)}';

    protected $description = 'Issue tokens and give fixture members a conversation and a draft listing for the load test. Never in production.';

    public function handle(LoadUserTokens $tokens): int
    {
        if ($this->laravel->isProduction()) {
            $this->components->error('Refusing to create load-test users in production. Run this on a throwaway stack only.');

            return self::FAILURE;
        }

        $count = filter_var($this->option('count'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 2, 'max_range' => 20_000]]);

        if ($count === false) {
            $this->components->error('--count must be a whole number between 2 and 20000.');

            return self::INVALID;
        }

        try {
            $rows = $tokens->run($count);
        } catch (LoadFixtureException $failure) {
            $this->components->error($failure->getMessage());

            return self::FAILURE;
        }

        $file = (string) ($this->option('file') ?: storage_path('app/k6-users.json'));
        file_put_contents($file, json_encode($rows, JSON_THROW_ON_ERROR));
        chmod($file, 0600);

        $this->components->info(sprintf('%d members ready: a token, a conversation and a draft listing each.', count($rows)));

        return self::SUCCESS;
    }
}
