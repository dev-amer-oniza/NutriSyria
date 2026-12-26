<?php

namespace App\Filament\Support\Concerns;

use App\Enums\NutritionApprovalStatus;
use App\Exceptions\RecipeNotApprovable;
use App\Models\Brand;
use App\Models\Product;
use App\Models\User;
use App\Services\Brands\BrandNutritionist;
use App\Services\Nutrition\PreparationReviews;
use App\Services\Nutrition\RecipeDiff;
use App\Services\Nutrition\RecipeReviews;
use App\Services\Nutrition\RecipeSnapshots;
use App\Support\ArabicCount;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;

/**
 * An edit page that holds a recipe (a restaurant's product, the approvals page, a kitchen dish),
 * saved whole or not at all:
 *  - by whoever may approve it, an approved recipe is worked out again and stays approved, or the
 *    save is refused with the reason (the owner's rule); a waiting one can be approved with the
 *    same press («احفظ واعتمد», decision 5a);
 *  - by anyone else (its restaurant), a changed recipe goes back for approval as always, and when
 *    the product is in a preparation, so do the meals with it: their names come first
 *    (AsksBeforeLeavingMenu);
 *  - a recipe someone else changed while the page was open is never written over.
 */
trait SavesRecipe
{
    use AsksBeforeLeavingMenu;

    /** The recipe this page was opened on (RecipeSnapshots::version). */
    #[Locked]
    public string $recipeVersion = '';

    /** @var array<string, mixed>|null the recipe before this save */
    private ?array $recipeBefore = null;

    private bool $wasApproved = false;

    /** @var Collection<int, Product>|null the meals with a preparation this one is in, before this save */
    private ?Collection $mealsWith = null;

    /** People saw it on the site before this save. */
    private bool $wasOnMenu = false;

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
        $this->mealsWith = app(PreparationReviews::class)->mealsWith($this->product());
        $this->wasOnMenu = $this->mealsWith->isNotEmpty() && $this->product()->hiddenBy() === null && $this->recipeStatus() === NutritionApprovalStatus::Approved;
    }

    protected function afterSave(): void
    {
        $user = auth()->user();
        $with = $this->mealsWith ?? new Collection;
        if ($user instanceof User && $this->mayApprove()) {
            try {
                $this->notApproved = app(RecipeReviews::class)->saved($this->product(), $user, $this->recipeBefore, $this->wasApproved, $this->approving,
                    array_map(intval(...), array_values(PreparationReviews::approved($with)->modelKeys())));
            } catch (RecipeNotApprovable $e) {
                $this->showWhatIsMissing();
                $this->refuse('ما انحفظت', $e->getMessage().' '.($with->isEmpty() ? 'الوجبة ضلّت بالموقع بأرقامها الصحيحة.' : 'كل شي ضلّ متل ما كان، والوجبات المعتمدة ضلّت بأرقامها الصحيحة.'));
            }
            if ($this->notApproved !== null) {
                $this->showWhatIsMissing();
            }
        } elseif ($with->isNotEmpty()) {
            $this->askAboutMealsWith($with);
        }
        $this->recipeVersion = $this->versionNow($this->recipeNow());
    }

    /**
     * The page itself says a changed dish waits for approval again; the meals it reaches through a
     * preparation are not in sight, so they are asked about, with it.
     *
     * @param  Collection<int, Product>  $with
     */
    private function askAboutMealsWith(Collection $with): void
    {
        $still = PreparationReviews::approved(app(PreparationReviews::class)->mealsWith($this->product()));
        $names = array_values(PreparationReviews::onMenu($with)->except($still->modelKeys())->map(fn (Product $meal) => (string) $meal->name)->all());
        if ($names === []) {
            return;
        }
        $itself = $this->wasOnMenu && $this->recipeStatus() !== NutritionApprovalStatus::Approved ? [(string) $this->product()->name] : [];

        // What changed, and why it reaches a meal that is not on this page: «كرانولا» مستعمل بتحضير: صوص.
        $why = array_filter([RecipeDiff::text(RecipeDiff::between($this->recipeBefore, $this->recipeNow())), $this->product()->usedInPreparations()]);

        $this->askFirst(implode('. ', $why), [...$itself, ...$names]);
    }

    protected function nutritionist(): ?string
    {
        $brand = $this->product()->loadMissing('brand')->brand;
        $user = $brand instanceof Brand ? app(BrandNutritionist::class)->of($brand) : null;

        return $user ? BrandNutritionist::nameOf($user) : null;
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

        $with = PreparationReviews::approved($this->mealsWith ?? new Collection)->count();
        $also = $with > 0 ? ArabicCount::meals($with).' فيها تحضير منها، وهي معتمدة بأرقامها الجديدة.' : null;

        return match (true) {
            $this->notApproved !== null => Notification::make()->title('انحفظت، بس ما اعتُمدت')->body($this->notApproved)->warning()->persistent(),
            $this->approving => Notification::make()->title("اعتُمدت «{$this->product()->name}»".($this->product()->hiddenBy() === null ? ' وظهرت بالموقع' : '، بس هي مخفية عن الموقع'))->body($also)->success(),
            $this->wasApproved => Notification::make()->title('انحفظت، وهي معتمدة')->body($also)->success(),
            $this->recipeStatus()->needsReview() => Notification::make()->title('انحفظت، ولسا بانتظار الاعتماد')->body($also)->success(),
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

        $this->undo();
    }
}
