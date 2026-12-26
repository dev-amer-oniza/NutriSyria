<?php

namespace App\Filament\Support\Concerns;

use App\Services\Nutrition\RecipeChanges;
use App\Support\ArabicCount;
use Filament\Actions\Action;
use Filament\Support\Components\Attributes\Unexposed;
use Filament\Support\Exceptions\Halt;

/**
 * An edit page whose save can take meals off the menu: a restaurant's preparation, or a product
 * that others are made of. Their names come first, and the save waits for a yes (the owner's
 * decision 10a). The save itself is tried and undone to know them, so what is asked about is
 * exactly what would happen.
 */
trait AsksBeforeLeavingMenu
{
    /** The names were read and «احفظ التعديل» pressed. */
    private bool $confirmed = false;

    /** @var array{changes: string, meals: list<string>}|null what to ask about before saving */
    private ?array $leaving = null;

    /** Who approves these meals, by name, or null for the reviewers. */
    abstract protected function nutritionist(): ?string;

    public function save(bool $shouldRedirect = true, bool $shouldSendSavedNotification = true): void
    {
        parent::save($shouldRedirect, $shouldSendSavedNotification);

        [$leaving, $this->leaving] = [$this->leaving, null];
        if ($leaving !== null) {
            $this->mountAction('confirmChange', $leaving);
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
                .(($name = $this->nutritionist()) ? "أخصائي التغذية: {$name}" : 'مراجع الوصفات').'.')
            ->modalContent(fn (array $arguments) => count($arguments['meals'] ?? []) > 1
                ? view('filament.clusters.brands.components.leaving-meals', ['meals' => $arguments['meals']]) : null)
            ->modalSubmitActionLabel('احفظ التعديل')
            ->modalCancelActionLabel('رجوع')
            ->action(function (): void {
                $this->confirmed = true;
                $this->save();
            });
    }

    /**
     * Called inside the save: with meals that would leave, nothing is kept until they say yes.
     *
     * @param  list<string>  $meals
     */
    protected function askFirst(string $changes, array $meals): void
    {
        if ($meals !== [] && ! $this->confirmed) {
            $this->leaving = ['changes' => $changes, 'meals' => $meals];
            $this->undo();
        }
    }

    /** Nothing of this save is kept; what was typed stays on the page. */
    private function undo(): never
    {
        app(RecipeChanges::class)->forget();

        throw (new Halt)->rollBackDatabaseTransaction();
    }
}
