<?php

namespace App\Filament\Support\Concerns;

use App\Enums\NutritionApprovalStatus;
use App\Exceptions\RecipeNotApprovable;
use App\Models\Product;
use App\Models\User;
use App\Services\Nutrition\RecipeReviews;
use App\Services\Nutrition\RecipeSnapshots;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

/**
 * An edit page that holds a recipe (a restaurant's product, the approvals page, a kitchen dish),
 * saved whole or not at all:
 *  - by whoever may approve it, an approved recipe is worked out again and stays approved, or the
 *    save is refused with the reason (the owner's rule); a waiting one can be approved with the
 *    same press («احفظ واعتمد», decision 5a);
 *  - by anyone else (its restaurant), a changed recipe goes back for approval as always;
 *  - a recipe someone else changed while the page was open is never written over.
 */
trait SavesRecipe
{
    /** The recipe this page was opened on (RecipeSnapshots::version). */
    #[Locked]
    public string $recipeVersion = '';

    /** @var array<string, mixed>|null the recipe before this save */
    private ?array $recipeBefore = null;

    private bool $wasApproved = false;

    /** «احفظ واعتمد» was pressed, not «احفظ». */
    private bool $approving = false;

    /** Why the recipe was saved but not approved as asked. */
    private ?string $notApproved = null;

    /** The rows, the dish and its approval are one save. */
    public function hasDatabaseTransactions(): bool
    {
        return true;
    }

    protected function afterFill(): void
    {
        $this->recipeVersion = $this->versionNow($this->recipeNow());
    }

    public function saveAndApprove(): void
    {
        abort_unless($this->mayApprove(), 403);

        $this->approving = true;
        $this->save();
        $this->approving = false;
    }

    /** A note was sent or closed in the panel on this page: its buttons and status follow. */
    #[On('review-notes-changed')]
    public function refreshAfterNotes(): void {}

    protected function beforeValidate(): void
    {
        $this->recipeBefore = $this->recipeNow();
        if ($this->versionNow($this->recipeBefore) !== $this->recipeVersion) {
            $this->refuse('ما انحفظت: الوصفة تغيّرت', 'حدا عدّلها وإنت فاتح الصفحة. افتحها من جديد لتشوف آخر نسخة، وبعدين اكتب تعديلك.', reload: true);
        }
        $this->wasApproved = $this->mayApprove() && $this->recipeStatus() === NutritionApprovalStatus::Approved;
    }

    protected function afterSave(): void
    {
        $user = auth()->user();
        if ($user instanceof User && $this->mayApprove()) {
            try {
                $this->notApproved = app(RecipeReviews::class)->saved($this->product(), $user, $this->recipeBefore, $this->wasApproved, $this->approving);
            } catch (RecipeNotApprovable $e) {
                $this->showWhatIsMissing();
                $this->refuse('ما انحفظت', $e->getMessage().' الوجبة ضلّت بالموقع بأرقامها الصحيحة.');
            }
            if ($this->notApproved !== null) {
                $this->showWhatIsMissing();
            }
        }
        $this->recipeVersion = $this->versionNow($this->recipeNow());
    }

    /** On a page with its parts behind tabs (ShowsRecipeNumbers), the one to complete opens. */
    private function showWhatIsMissing(): void
    {
        if (method_exists($this, 'openWhatIsMissing')) {
            $this->openWhatIsMissing();
        }
    }

    protected function getSavedNotification(): ?Notification
    {
        if (! $this->mayApprove()) {
            return parent::getSavedNotification();
        }

        return match (true) {
            $this->notApproved !== null => Notification::make()->title('انحفظت، بس ما اعتُمدت')->body($this->notApproved)->warning()->persistent(),
            $this->approving => Notification::make()->title("اعتُمدت «{$this->product()->name}»".($this->product()->hiddenBy() === null ? ' وظهرت بالموقع' : '، بس هي مخفية عن الموقع'))->success(),
            $this->wasApproved => Notification::make()->title('انحفظت، وهي معتمدة')->success(),
            $this->recipeStatus()->needsReview() => Notification::make()->title('انحفظت، ولسا بانتظار الاعتماد')->success(),
            default => parent::getSavedNotification(),
        };
    }

    /** @return array<Action> */
    protected function getFormActions(): array
    {
        if (! $this->mayApprove()) {
            return [$this->getSaveFormAction()->label('احفظ')];
        }
        if (! $this->recipeStatus()->needsReview()) {
            return [$this->getSaveFormAction()->label('احفظ'), $this->getCancelFormAction()];
        }

        return [
            Action::make('saveAndApprove')
                ->label('احفظ واعتمد')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->action('saveAndApprove'),
            $this->getSaveFormAction()->label('احفظ')->color('gray'),
            $this->getCancelFormAction()->link(),
        ];
    }

    protected function mayApprove(): bool
    {
        return auth()->user()?->can('approveNutrition', $this->product()) ?? false;
    }

    /** Read from the database each time: a save, or a note, moves it. */
    protected function recipeStatus(): NutritionApprovalStatus
    {
        return NutritionApprovalStatus::of(
            NutritionApprovalStatus::withApprovalData(Product::query())->findOrFail($this->product()->getKey()),
        );
    }

    private function product(): Product
    {
        $record = $this->getRecord();
        assert($record instanceof Product);

        return $record;
    }

    /** @return array<string, mixed>|null */
    private function recipeNow(): ?array
    {
        return app(RecipeSnapshots::class)->one($this->product());
    }

    /**
     * Whoever approves signs the numbers, which a preparation changed elsewhere moves too; for a
     * restaurant only the rows written on this page can be lost.
     *
     * @param  array<string, mixed>|null  $recipe
     */
    private function versionNow(?array $recipe): string
    {
        return RecipeSnapshots::version($recipe, rowsOnly: ! $this->mayApprove());
    }

    /** Nothing of this save is kept; what was typed stays on the page. */
    private function refuse(string $title, string $why, bool $reload = false): never
    {
        Notification::make()->title($title)->body($why)->danger()->persistent()
            ->actions($reload ? [Action::make('reload')->label('افتحها من جديد')->button()->url(static::getUrl(['record' => $this->product()]))] : [])
            ->send();

        throw (new Halt)->rollBackDatabaseTransaction();
    }
}
