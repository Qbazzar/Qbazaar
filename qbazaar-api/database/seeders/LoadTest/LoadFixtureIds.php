<?php

declare(strict_types=1);

namespace Database\Seeders\LoadTest;

use Symfony\Component\Uid\Ulid;

/**
 * Ids, emails and phone numbers of the fixture rows, computed from the run,
 * the seed and the row's index alone. Nothing is looked up, so a chunk can be
 * rebuilt (or found to be done) without reading what came before it.
 */
final readonly class LoadFixtureIds
{
    public const string EMAIL_DOMAIN = 'load-test.invalid';

    /**
     * The time part of a fixture ULID: a fixed instant plus the row's index in
     * milliseconds, so ids sort in generation order and never depend on when
     * the command ran.
     */
    private const int EPOCH_MS = 1_735_689_600_000;

    public function __construct(
        private int $seed,
        private int $run,
    ) {}

    public function user(int $index): string
    {
        return $this->ulid('user', $index);
    }

    public function ad(int $index): string
    {
        return $this->ulid('ad', $index);
    }

    public function mediaUuid(int $adIndex, int $position): string
    {
        $bytes = $this->bytes("media|{$adIndex}|{$position}");
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /**
     * Qatari numbers have 8 digits; a leading 2 is not a mobile prefix, so
     * fixtures never collide with real or demo members on a production copy.
     */
    public function phone(int $index): string
    {
        return '+9742' . $this->run . sprintf('%06d', $index);
    }

    public function email(int $index): string
    {
        return sprintf('load%d.u%06d@%s', $this->run, $index, self::EMAIL_DOMAIN);
    }

    /**
     * A seed for one chunk's random stream, so every chunk is reproducible on its own.
     */
    public function chunkSeed(string $kind, int $chunk): int
    {
        return (int) hexdec(substr(hash('xxh3', "{$this->seed}|{$this->run}|{$kind}|{$chunk}"), 0, 7));
    }

    private function ulid(string $kind, int $index): string
    {
        $time = substr(pack('J', self::EPOCH_MS + $index), 2);

        return strtolower(Ulid::fromBinary($time . substr($this->bytes("{$kind}|{$index}"), 0, 10))->toBase32());
    }

    private function bytes(string $key): string
    {
        return hash('xxh128', "{$this->seed}|{$this->run}|{$key}", true);
    }
}
