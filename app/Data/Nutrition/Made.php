<?php

namespace App\Data\Nutrition;

/**
 * Something a brand makes and then uses as an ingredient of a product: a preparation (كريمة تمر) or
 * another of its products (كرانولا بالجوز), which a preparation may hold too. Its recipe, as the
 * analysis opens it.
 */
final readonly class Made
{
    public const PREPARATION = 'p';

    public const PRODUCT = 'm';

    /**
     * @param  ?float  $weight  all of it once made; a preparation without one weighs the sum of its foods
     * @param  list<RecipeLine>  $lines
     */
    public function __construct(
        public string $key,
        public int $brandId,
        public string $name,
        public ?float $weight,
        public array $lines,
    ) {}

    /** "p12", "m7": how a line, a form field and a snapshot name it. */
    public static function key(string $kind, int $id): string
    {
        return $kind.$id;
    }

    /** The id behind such a key ("p12" → 12), or null for a food record or the other kind. */
    public static function id(string $kind, mixed $key): ?int
    {
        return is_string($key) && str_starts_with($key, $kind) && ctype_digit(substr($key, strlen($kind)))
            ? (int) substr($key, strlen($kind)) : null;
    }

    public function isProduct(): bool
    {
        return self::id(self::PRODUCT, $this->key) !== null;
    }
}
