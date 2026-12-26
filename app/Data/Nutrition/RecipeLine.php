<?php

namespace App\Data\Nutrition;

/**
 * One line of a recipe, as the analysis needs it: which approved record, how much of it, when.
 * Or something the brand makes itself (recordId 0), weighed in grams, which the analysis opens into
 * its own foods: one of its preparations, or inside a preparation one of its products.
 */
final readonly class RecipeLine
{
    public function __construct(
        public int $recordId,
        public int $unitId,
        public float $amount,
        /** The portion size chosen on the line ("حبة وسط"), when the unit has several. */
        public ?int $portionId = null,
        public bool $addedAfterCooking = false,
        public ?int $preparationId = null,
        public ?int $productId = null,
    ) {}

    /** What the brand made that is on this line ("p12", "m7": see Made), or null for a food. */
    public function madeKey(): ?string
    {
        return match (true) {
            $this->preparationId !== null => Made::key(Made::PREPARATION, $this->preparationId),
            $this->productId !== null => Made::key(Made::PRODUCT, $this->productId),
            default => null,
        };
    }

    /** @return array{record_id: int, unit_id: int, amount: float, portion_id: ?int} for GramsConverter::resolveMany */
    public function toConversion(): array
    {
        return ['record_id' => $this->recordId, 'unit_id' => $this->unitId, 'amount' => $this->amount, 'portion_id' => $this->portionId];
    }
}
