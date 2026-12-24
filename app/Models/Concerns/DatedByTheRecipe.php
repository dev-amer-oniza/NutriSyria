<?php

namespace App\Models\Concerns;

/**
 * The owner's rule: only a change to the recipe (its foods, amounts, weight, servings) sends an
 * approved meal back for approval. Whether it changed is read from updated_at
 * (App\Enums\NutritionApprovalStatus), so a save that changes only what is beside the recipe
 * (the rows' order, what a serving is called) leaves that date alone.
 */
trait DatedByTheRecipe
{
    /** @return list<string> the columns that are not the recipe itself */
    abstract protected function besideTheRecipe(): array;

    /** The date is written by the model and by the query under it, so it is switched off for that save. */
    protected static function bootDatedByTheRecipe(): void
    {
        static::updating(function (self $model): void {
            if (array_diff(array_keys($model->getDirty()), $model->besideTheRecipe()) === []) {
                $model->timestamps = false;
            }
        });
        static::updated(function (self $model): void {
            $model->timestamps = true;
        });
    }

    /** Whether the save just made changed the recipe (a save with nothing changed did not). */
    public function changedTheRecipe(): bool
    {
        return $this->wasRecentlyCreated
            || array_diff(array_keys($this->getChanges()), [...$this->besideTheRecipe(), 'updated_at']) !== [];
    }
}
