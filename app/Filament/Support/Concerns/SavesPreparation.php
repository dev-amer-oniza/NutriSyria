<?php

namespace App\Filament\Support\Concerns;

use App\Exceptions\RecipeNotApprovable;
use App\Models\Preparation;
use App\Models\Product;
use App\Models\User;
use App\Services\Brands\BrandNutritionist;
use App\Services\Nutrition\PreparationReviews;
use App\Services\Nutrition\RecipeChanges;
use App\Services\Nutrition\RecipeDiff;
use App\Services\Nutrition\RecipeSnapshots;
use App\Support\ArabicCount;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;

/**
 * An edit page of a preparation (its restaurant's, and the approver's), saved whole or not at all:
 *  - by whoever approves the recipes using it, the approved meals are worked out again and stay
 *    approved, or the save is refused with the reason (the owner's rule);
 *  - by its restaurant, a change that takes meals off the menu names them first and waits for a yes
 *    (the owner's decision 10a). The save itself is tried and undone to know them, so what is asked
 *    about is exactly what would happen;
 *  - a preparation someone else changed while the page was open is never written over.
 */
trait SavesPreparation
{
    /** What this page was opened on (RecipeSnapshots::version). */
    #[Locked]
    public string $preparationVersion = '';

    /** @var array{name: string, weight: ?float, lines: list<array<string, mixed>>}|null the preparation before this save */
    private ?array $before = null;

    /** @var Collection<int, Product>|null the meals using it, before this save */
    private ?Collection $mealsBefore = null;

    /** The names were read and «احفظ التعديل» pressed. */
    private bool $confirmed = false;

    /** @var array{changes: string, meals: list<string>}|null what to ask about before saving */
    private ?array $leaving = null;

    /** The rows, the weight and the meals' approval are one save. */
    #[Unexposed]
    public function hasDatabaseTransactions(): bool
    {
        return true;
    }

    protected function afterFill(): void
    {
        $this->preparationVersion = RecipeSnapshots::version($this->preparationNow());
    }

    public function save(bool $shouldRedirect = true, bool $shouldSendSavedNotification = true): void
    {
        parent::save($shouldRedirect, $shouldSendSavedNotification);

        if ($this->leaving !== null) {
            $this->mountAction('confirmChange', $this->leaving);
        }
    }

    /** «وجبتين رح ينشالوا من المنيو»: their names, and what brings them back. */
    #[Unexposed]
    public function confirmChangeAction(): Action
    {
        return Action::make('confirmChange')
            ->requiresConfirmation()
            ->color('warning')
            ->modalIcon('heroicon-o-exclamation-triangle')
            ->modalHeading(fn (array $arguments) => count($arguments['meals'] ?? []) === 1
                ? "«{$arguments['meals'][0]}» رح تنشال من المنيو"
                : ArabicCount::meals(count($arguments['meals'] ?? [])).' رح ينشالوا من المنيو')
            ->modalDescription(fn (array $arguments) => (($arguments['changes'] ?? '') === '' ? '' : $arguments['changes'].'. ')
                .(count($arguments['meals'] ?? []) === 1 ? 'بترجع بعد ما يعتمدها ' : 'بيرجعوا بعد ما يعتمدهم ')
                .($this->nutritionist() ? 'أخصائي التغذية: '.$this->nutritionist() : 'مراجع الوصفات').'.')
            ->modalContent(fn (array $arguments) => count($arguments['meals'] ?? []) > 1
                ? view('filament.clusters.brands.components.leaving-meals', ['meals' => $arguments['meals']]) : null)
            ->modalSubmitActionLabel('احفظ التعديل')
            ->modalCancelActionLabel('رجوع')
            ->action(function (): void {
                $this->confirmed = true;
                $this->save();
            });
    }

    protected function beforeValidate(): void
    {
        $this->leaving = null;
        $this->before = $this->preparationNow();
        if (RecipeSnapshots::version($this->before) !== $this->preparationVersion) {
            $this->refuse('ما انحفظ: التحضير تغيّر', 'حدا عدّله وإنت فاتح الصفحة. افتحها من جديد لتشوف آخر نسخة، وبعدين اكتب تعديلك.', reload: true);
        }
        $this->mealsBefore = app(PreparationReviews::class)->meals($this->preparation());
    }

    protected function afterSave(): void
    {
        $reviews = app(PreparationReviews::class);
        $meals = $this->mealsBefore ?? new Collection;
        $user = auth()->user();

        if ($user instanceof User && $this->mayApprove()) {
            try {
                $reviews->saved($this->preparation(), $user, $this->before ?? $this->preparationNow(), array_values(PreparationReviews::approved($meals)->map(fn (Product $meal) => (int) $meal->id)->all()));
            } catch (RecipeNotApprovable $e) {
                $this->refuse('ما انحفظ', $e->getMessage().' كل شي ضلّ متل ما كان، والوجبات المعتمدة ضلّت بالموقع.');
            }
        } elseif (! $this->confirmed) {
            $menu = PreparationReviews::onMenu($meals);
            $changes = RecipeDiff::preparation($this->before, $this->preparationNow());
            if ($changes === [] && $menu->isNotEmpty()) {
                // Read from the dates too: a row saved again counts even where the words are the same.
                $menu = $menu->except(PreparationReviews::approved($reviews->meals($this->preparation()))->modelKeys());
            }
            if ($menu->isNotEmpty()) {
                $this->leaving = ['changes' => RecipeDiff::text($changes), 'meals' => array_values($menu->map(fn (Product $meal) => (string) $meal->name)->all())];
                $this->undo();
            }
        }
        $this->preparationVersion = RecipeSnapshots::version($this->preparationNow());
    }

    protected function getSavedNotification(): ?Notification
    {
        $kept = $this->mayApprove() ? PreparationReviews::approved($this->mealsBefore ?? new Collection)->count() : 0;

        return $kept > 0
            ? Notification::make()->title('انحفظ التحضير')->body(ArabicCount::meals($kept).' فيها هالتحضير، وهي معتمدة بأرقامها الجديدة.')->success()
            : parent::getSavedNotification();
    }

    protected function mayApprove(): bool
    {
        return auth()->user()?->can('review', $this->preparation()) ?? false;
    }

    protected function preparation(): Preparation
    {
        $record = $this->getRecord();
        assert($record instanceof Preparation);

        return $record;
    }

    private function nutritionist(): ?string
    {
        $brand = $this->preparation()->loadMissing('brand')->brand;
        $user = $brand ? app(BrandNutritionist::class)->of($brand) : null;

        return $user ? BrandNutritionist::nameOf($user) : null;
    }

    /** @return array{name: string, weight: ?float, lines: list<array<string, mixed>>} */
    private function preparationNow(): array
    {
        return app(RecipeSnapshots::class)->preparation($this->preparation());
    }

    /** Nothing of this save is kept; what was typed stays on the page. */
    private function refuse(string $title, string $why, bool $reload = false): never
    {
        Notification::make()->title($title)->body($why)->danger()->persistent()
            ->actions($reload ? [Action::make('reload')->label('افتحها من جديد')->button()->url(static::getUrl(['record' => $this->preparation()]))] : [])
            ->send();

        $this->undo();
    }

    private function undo(): never
    {
        app(RecipeChanges::class)->forget();

        throw (new Halt)->rollBackDatabaseTransaction();
    }
}
