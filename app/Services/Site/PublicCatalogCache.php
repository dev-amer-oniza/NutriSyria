<?php

namespace App\Services\Site;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The public catalog (approved meals, restaurants) built once and shared by every visitor
 * (the owner's decision 4a). Every entry carries the version it was built under; any change to
 * what the site shows (a product, recipe, brand, food or approved value: AppServiceProvider)
 * moves the version, so the next visitor rebuilds it and a change shows at once. A new version
 * replaces the old entry in place: the file store never deletes what it is not asked for again.
 * Within one request an entry is read once (Cache::memo): the day's page looks up many meals,
 * and each reading opens the whole list. Personal verdicts are not cached: they are computed
 * per person from this data.
 */
class PublicCatalogCache
{
    private const VERSION_KEY = 'site.catalog.version';

    /**
     * Raise it whenever a cached object changes shape (a new MealFacts field): entries cached
     * by the old code are then never read back, where a missing readonly property would fail.
     */
    private const SHAPE = 13;

    private const TTL_SECONDS = 86400;

    /** @template T @param Closure(): T $build @return T */
    public function remember(string $name, Closure $build): mixed
    {
        $key = 'site.catalog.v'.self::SHAPE.".{$name}";
        $version = $this->version();

        $entry = Cache::memo()->get($key);
        if (is_array($entry) && ($entry['version'] ?? null) === $version) {
            return $entry['data'];
        }

        // Kept under the version read before building: a change meanwhile makes it stale at once.
        $data = $build();
        Cache::memo()->put($key, ['version' => $version, 'data' => $data], self::TTL_SECONDS);

        return $data;
    }

    /**
     * Called whenever public data changes. Inside a transaction other visitors still read the
     * old rows, and could keep them under the new version: it moves again once committed.
     */
    public function flush(): void
    {
        $this->renew();
        if (DB::transactionLevel() > 0) {
            DB::afterCommit(fn () => $this->renew());
        }
    }

    private function renew(): void
    {
        Cache::memo()->forever(self::VERSION_KEY, self::newVersion());
    }

    private function version(): string
    {
        return Cache::memo()->rememberForever(self::VERSION_KEY, fn () => self::newVersion());
    }

    private static function newVersion(): string
    {
        return Str::random(16);
    }
}
