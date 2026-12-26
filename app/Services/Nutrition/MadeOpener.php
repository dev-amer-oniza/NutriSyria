<?php

namespace App\Services\Nutrition;

use App\Data\Nutrition\Made;
use App\Data\Nutrition\RecipeLine;
use Closure;

/**
 * Opens what a brand made (Made) into the foods it is made of, however deep: صوص الكرانولا holds
 * 50 g of a granola that weighs 400 g once baked, so an eighth of each of its foods. Pure, and each
 * one is opened once however many recipes use it.
 *
 * Nothing is guessed: a product with no cooked weight, a food that cannot be weighed, or one that
 * ends up inside itself blocks every line that uses it, with the reason.
 *
 * @phpstan-type Row array{key: ?string, name: string, went: float, foods: array<int, float>}
 * @phpstan-type Batch array{problem: ?string, grams: float, went: float, rows: list<Row>, foods: array<int, float>}
 */
final class MadeOpener
{
    /** @var array<string, Batch> all of each one, as its recipe makes it */
    private array $batches = [];

    /** @var array<string, true> being opened now: met again, it is inside itself */
    private array $opening = [];

    /**
     * @param  array<string, Made>  $made  by key (MadeGraph::inside)
     * @param  array<int, float>  $grams  what one of each weight unit weighs, by unit id
     * @param  Closure(RecipeLine): GramsConversion  $weigh  a food line in grams
     * @param  Closure(int): string  $food  a record's food, by its name
     */
    public function __construct(
        private readonly array $made,
        private readonly array $grams,
        private readonly Closure $weigh,
        private readonly Closure $food,
    ) {}

    /** The one on this line; null when it is not this brand's, or no longer there. */
    public function on(RecipeLine $line, ?int $brandId): ?Made
    {
        $made = $this->made[(string) $line->madeKey()] ?? null;

        return $made !== null && $made->brandId === $brandId ? $made : null;
    }

    /** A line of it in grams: weighed in grams or kilos only (the owner's decisions 3a, 2a). */
    public function gramsOf(RecipeLine $line): ?float
    {
        $factor = $this->grams[$line->unitId] ?? 0.0;

        return $factor > 0 ? $line->amount * $factor : null;
    }

    /** Why it cannot be opened, in words for whoever writes with it, or null. */
    public function problem(Made $made): ?string
    {
        return $this->batch($made)['problem'];
    }

    /**
     * These grams of it, food by food. A product inside a preparation keeps its foods together
     * (inside), so the preparation is read as it was written. weighs is each food's share of the
     * grams used: cooked down (or with water added) it weighs what the recipe says it uses, not its
     * raw foods.
     *
     * @return list<array{record: int, grams: float, weighs: float, inside: array{row: int, id: int, name: string, grams: float}|null}>
     */
    public function open(Made $made, float $grams): array
    {
        $batch = $this->batch($made);
        if ($batch['problem'] !== null) {
            return [];
        }
        [$scale, $share] = [$grams / $batch['grams'], $batch['went'] > 0 ? $grams / $batch['went'] : 0.0];

        $out = [];
        foreach ($batch['rows'] as $i => $row) {
            $raw = array_sum($row['foods']);
            $product = Made::id(Made::PRODUCT, $row['key']);
            foreach ($row['foods'] as $record => $food) {
                $out[] = [
                    'record' => $record,
                    'grams' => $food * $scale,
                    'weighs' => $raw > 0 ? $row['went'] * $food / $raw * $share : 0.0,
                    'inside' => $product === null ? null : ['row' => $i, 'id' => $product, 'name' => $row['name'], 'grams' => $row['went'] * $scale],
                ];
            }
        }

        return $out;
    }

    /**
     * The first of these, or of what is inside them, that holds more macros than it weighs: a weight
     * or an amount typed wrong on its own page. What is inside comes first: it is the one to correct.
     *
     * @param  iterable<Made>  $some
     * @param  Closure(int): float  $macros  protein, carbohydrate and fat in 100 g of a record's food
     * @return array{name: string, product: bool, per100g: float}|null
     */
    public function impossible(iterable $some, Closure $macros): ?array
    {
        $seen = [];

        return $this->firstImpossible($some, $macros, $seen);
    }

    /**
     * @param  iterable<Made>  $some
     * @param  Closure(int): float  $macros
     * @param  array<string, true>  $seen
     * @return array{name: string, product: bool, per100g: float}|null
     */
    private function firstImpossible(iterable $some, Closure $macros, array &$seen): ?array
    {
        foreach ($some as $made) {
            $batch = $this->batch($made);
            if (isset($seen[$made->key]) || $batch['problem'] !== null) {
                continue;
            }
            $seen[$made->key] = true;
            $within = array_filter(array_map(fn (array $row) => $this->made[(string) $row['key']] ?? null, $batch['rows']));
            if ($wrong = $this->firstImpossible($within, $macros, $seen)) {
                return $wrong;
            }
            $held = 0.0;
            foreach ($batch['foods'] as $record => $grams) {
                $held += $grams / 100 * $macros($record);
            }
            if (RecipeAnalysisResult::cannotHold($batch['grams'], $held)) {
                return ['name' => $made->name, 'product' => $made->isProduct(), 'per100g' => $held / $batch['grams'] * 100];
            }
        }

        return null;
    }

    /** @return Batch */
    private function batch(Made $made): array
    {
        if (isset($this->batches[$made->key])) {
            return $this->batches[$made->key];
        }
        if (isset($this->opening[$made->key])) {
            return self::blocked("«{$made->name}» صار جوّا حاله. شيله من التحضير، أو شيل التحضير من وصفته.");
        }

        $this->opening[$made->key] = true;
        $batch = $this->make($made);
        unset($this->opening[$made->key]);

        return $this->batches[$made->key] = $batch;
    }

    /** @return Batch */
    private function make(Made $made): array
    {
        $lacks = fn (string $what): array => self::blocked("وصفة «{$made->name}» ناقصة: {$what}.");
        if ($made->lines === []) {
            return $made->isProduct() ? $lacks('المكوّنات') : self::blocked('التحضير بلا مكوّنات بعد.');
        }

        $rows = [];
        foreach ($made->lines as $line) {
            $row = $line->madeKey() === null ? $this->foodRow($line) : $this->madeRow($line, $made);
            if (is_string($row)) {
                return $made->isProduct() ? $lacks($row) : self::blocked($row);
            }
            $rows[] = $row;
        }
        if ($made->isProduct() && $made->weight === null) {
            return $lacks('وزن الطبخة بعد الطبخ');
        }

        $went = array_sum(array_column($rows, 'went'));
        $grams = $made->weight ?? $went;
        if ($grams <= 0) {
            return self::blocked('وزن التحضير صفر.');
        }
        $foods = [];
        foreach ($rows as $row) {
            foreach ($row['foods'] as $record => $food) {
                $foods[$record] = ($foods[$record] ?? 0.0) + $food;
            }
        }

        return ['problem' => null, 'grams' => $grams, 'went' => $went, 'rows' => $rows, 'foods' => $foods];
    }

    /** @return Row|string the row, or why it cannot be weighed */
    private function foodRow(RecipeLine $line): array|string
    {
        $conversion = ($this->weigh)($line);
        $name = ($this->food)($line->recordId);

        return $conversion->grams === null ? "{$name}: {$conversion->message}"
            : ['key' => null, 'name' => $name, 'went' => (float) $conversion->grams, 'foods' => [$line->recordId => (float) $conversion->grams]];
    }

    /** @return Row|string */
    private function madeRow(RecipeLine $line, Made $in): array|string
    {
        $made = $this->on($line, $in->brandId);
        if ($made === null) {
            return $line->productId !== null ? 'فيه منتج لم يعد موجوداً' : 'فيها تحضير لم يعد موجوداً';
        }
        $grams = $this->gramsOf($line);
        if ($grams === null) {
            return "اكتب كمية «{$made->name}» بالغرام أو الكيلو";
        }
        $batch = $this->batch($made);

        return $batch['problem'] !== null ? rtrim($batch['problem'], '.')
            : ['key' => $made->key, 'name' => $made->name, 'went' => $grams, 'foods' => array_map(fn (float $food) => $food * $grams / $batch['grams'], $batch['foods'])];
    }

    /** @return Batch */
    private static function blocked(string $problem): array
    {
        return ['problem' => $problem, 'grams' => 0.0, 'went' => 0.0, 'rows' => [], 'foods' => []];
    }
}
