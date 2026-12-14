<?php

namespace App\Support\Site;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A restaurant's English name in its page's address (/restaurants/grala-homemade; the owner's
 * decision a). Lower-case Latin letters, digits and hyphens, never digits alone (those are ids).
 * The QR code keeps /r/{id}, so a changed name never breaks a printed card.
 */
final class RestaurantSlug
{
    public const PATTERN = '/^(?!\d+$)[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public const MAX = 60;

    public static function valid(?string $slug): bool
    {
        return $slug !== null && strlen($slug) <= self::MAX && preg_match(self::PATTERN, $slug) === 1;
    }

    /** From a Latin name ("Grala homemade" → grala-homemade), free of other brands; null for an Arabic name. */
    public static function suggest(string $name, ?int $ignoreId = null): ?string
    {
        // Only from a name written in Latin letters: an Arabic one would be spelt out badly
        // ("بيت المجدرة" → byt-almgdr), so the admin chooses it.
        if (preg_match('/\p{Arabic}/u', $name) === 1) {
            return null;
        }

        $base = Str::limit(Str::slug($name), self::MAX - 3, '');
        $base = trim($base, '-');
        if (! self::valid($base)) {
            return null;
        }

        $slug = $base;
        for ($n = 2; self::taken($slug, $ignoreId); $n++) {
            $slug = $base.'-'.$n;
        }

        return $slug;
    }

    private static function taken(string $slug, ?int $ignoreId): bool
    {
        return DB::table('brands')->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }
}
