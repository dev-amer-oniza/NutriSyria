<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * A source's note as it tells one record from another («…, cooked, boiled, with salt»), pure:
 * without the marks the importer writes around it, and without the reason an admin gave when
 * approving it (BatchReview), which is for the admins and carries a name.
 */
final class SourceNote
{
    /** Longer than any USDA description; a note typed by hand may run on. */
    private const MAX = 220;

    /** @return list<string> its parts, one per line: «مقاربة: …», then the source's own words */
    public static function parts(?string $notes): array
    {
        $parts = [];
        foreach (preg_split('/\R/u', (string) $notes) ?: [] as $line) {
            if (str_starts_with(trim($line), 'اعتُمد رغم التنبيه')) {
                continue;
            }
            foreach (explode(' | ', $line) as $part) {
                $part = trim((string) preg_replace(['/^\s*FDC:\s*/u', '/\s*\(published [^)]*\)\s*$/u'], '', $part));
                if ($part !== '') {
                    $parts[] = Str::limit($part, self::MAX);
                }
            }
        }

        return $parts;
    }
}
