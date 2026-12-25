<?php

namespace App\Services\Nutrition;

/**
 * The recipes saved in this request, told about once at its end (AppServiceProvider). A recipe
 * is saved row by row: judged on the way, one missing half its foods could look complete, and a
 * preparation used in five meals would send five notices: it sends one, which names it (the
 * owner's decision 9a).
 */
class RecipeChanges
{
    /** @var array<int, true> */
    private array $recipes = [];

    /** @var array<int, true> the preparations changed, whose meals are among those recipes */
    private array $preparations = [];

    private ?int $by = null;

    public function add(?int $recipeId): void
    {
        if ($recipeId) {
            $this->recipes[$recipeId] = true;
            $this->by ??= auth()->id() !== null ? (int) auth()->id() : null;
        }
    }

    public function addPreparation(int $preparationId): void
    {
        $this->preparations[$preparationId] = true;
    }

    /** The save was undone: there is nothing to tell. */
    public function forget(): void
    {
        $this->recipes = $this->preparations = [];
        $this->by = null;
    }

    /** Runs after the answer was sent, so a failure here is logged and costs the user nothing. */
    public function tell(): void
    {
        if ($this->recipes === []) {
            return;
        }
        $recipes = array_keys($this->recipes);
        $by = $this->by !== null ? [$this->by] : [];
        $preparation = count($this->preparations) === 1 ? array_key_first($this->preparations) : null;
        $this->forget();

        rescue(fn () => app(ProductNotices::class)->recipesChanged($recipes, $by, $preparation));
    }
}
