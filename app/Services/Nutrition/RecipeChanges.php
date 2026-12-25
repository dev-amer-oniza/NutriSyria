<?php

namespace App\Services\Nutrition;

/**
 * The recipes saved in this request, told about once at its end (AppServiceProvider). A recipe
 * is saved row by row: judged on the way, one missing half its foods could look complete, and a
 * preparation used in five meals would send five notices.
 */
class RecipeChanges
{
    /** @var array<int, true> */
    private array $recipes = [];

    private ?int $by = null;

    public function add(?int $recipeId): void
    {
        if ($recipeId) {
            $this->recipes[$recipeId] = true;
            $this->by ??= auth()->id() !== null ? (int) auth()->id() : null;
        }
    }

    /** Runs after the answer was sent, so a failure here is logged and costs the user nothing. */
    public function tell(): void
    {
        if ($this->recipes === []) {
            return;
        }
        $recipes = array_keys($this->recipes);
        $by = $this->by !== null ? [$this->by] : [];
        $this->recipes = [];
        $this->by = null;

        rescue(fn () => app(ProductNotices::class)->recipesChanged($recipes, $by));
    }
}
