<?php

namespace App\Filament\Resources\RecipeReviews\Pages;

use App\Data\Nutrition\RecipeReview;
use App\Enums\NutritionApprovalStatus;
use App\Exceptions\RecipeNotApprovable;
use App\Filament\Resources\PreparationReviews\PreparationReviewResource;
use App\Filament\Resources\RecipeReviews\RecipeReviewResource;
use App\Filament\Support\Concerns\HiddenFromAdmin;
use App\Models\Preparation;
use App\Models\Product;
use App\Models\User;
use App\Services\Nutrition\PreparationReviews;
use App\Services\Nutrition\RecipeDiff;
use App\Services\Nutrition\RecipeReviews;
use App\Support\ArabicCount;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * The table's page: it reads the numbers of all the rows shown at once (RecipeReviews::of), and
 * remembers which recipe each row showed, so nobody approves one that changed under their eyes.
 */
class ListRecipeReviews extends ListRecords
{
    use HiddenFromAdmin;

    protected static string $resource = RecipeReviewResource::class;

    protected static ?string $title = 'اعتماد الوصفات';

    /** @var array<int, string> product id => the version its row was drawn from */
    #[Locked]
    public array $seen = [];

    /** Opened on one preparation's meals (its notice): only they are shown, to approve together. */
    #[Url(as: 'preparation')]
    public ?int $preparationId = null;

    /** @var array{Preparation|null}|null */
    private ?array $preparation = null;

    /** @var array<int, RecipeReview>|null of the rows shown, worked out once per request */
    private ?array $reviews = null;

    /** @var array<string, mixed>|null the strip, asked for by each of its buttons while it is drawn */
    private ?array $strip = null;

    /** One page deep: the title says it. */
    #[Unexposed]
    public function getBreadcrumbs(): array
    {
        return [];
    }

    #[Unexposed]
    public function getSubheading(): string|Htmlable
    {
        $user = auth()->user();
        $waiting = $user instanceof User ? app(RecipeReviews::class)->waitingFor($user) : 0;

        return RecipeReviewResource::subheading('أرقام كل وجبة لحجم البيع: الكيس، الصحن، القطعة. '
            .($waiting > 0 ? "بانتظارك\u{A0}{$waiting}." : 'ما في شي ينتظرك هلّق.'));
    }

    // Not for the browser: a method that takes a model would load whichever id it is sent.
    #[Unexposed]
    public function reviewOf(Product $product): RecipeReview
    {
        if ($this->reviews === null) {
            /** @var Collection<int, Product> $shown */
            $shown = new Collection($this->getTableRecords()->all());
            $this->reviews = app(RecipeReviews::class)->of($shown);
        }

        // A row outside the page shown (an action on it from another one): read alone.
        return $this->reviews[(int) $product->getKey()] ??= app(RecipeReviews::class)->one($product);
    }

    /** The preparation the table is opened on: one of this person's, or none (deleted, or not theirs). */
    #[Unexposed]
    public function preparation(): ?Preparation
    {
        $this->preparation ??= [$this->preparationId === null ? null
            : PreparationReviewResource::getEloquentQuery()->find($this->preparationId)];

        return $this->preparation[0];
    }

    /**
     * What the strip over its meals says.
     *
     * @return array<string, mixed>
     */
    #[Unexposed]
    public function preparationStrip(Preparation $preparation): array
    {
        if ($this->strip !== null) {
            return $this->strip;
        }
        $reviews = app(PreparationReviews::class);
        $changes = $reviews->changes($preparation, $reviews->meals($preparation));
        $records = $this->getTableRecords();
        $statuses = array_map(fn (Product $meal) => $this->reviewOf($meal)->status, $records->all());
        $waiting = array_filter($statuses, fn (NutritionApprovalStatus $status) => $status->needsReview());
        $ready = count($this->ready());
        $here = ! ($records instanceof LengthAwarePaginator && $records->hasPages());

        return $this->strip = [
            'preparation' => $preparation,
            'changes' => $changes === [] ? null : RecipeDiff::text($changes, 8),
            'ready' => $ready,
            'all' => $here && count($waiting) === $ready,
            'done' => $here && $statuses !== [] && array_filter($statuses, fn (NutritionApprovalStatus $status) => $status !== NutritionApprovalStatus::Approved) === [],
            'url' => PreparationReviewResource::getUrl('edit', ['record' => $preparation]),
        ];
    }

    /** «اعتمد الكل»: the preparation's meals on this page that can be, as they were read. */
    public function approveShown(): void
    {
        if ($this->preparation() !== null) {
            $this->approve($this->ready());
        }
    }

    public function showAllMeals(): void
    {
        $this->preparationId = $this->preparation = null;
        $this->reviews = $this->strip = null;
        $this->flushCachedTableRecords();
        $this->resetPage();
    }

    /** @return list<Product> */
    private function ready(): array
    {
        return array_values(array_filter($this->getTableRecords()->all(), fn (Product $meal) => $this->reviewOf($meal)->approvable()));
    }

    /**
     * What was drawn is what may be approved from here on, and only where it could be: a grey
     * «اعتمد» never approves, even if what stopped it was settled meanwhile. Not when a window
     * alone was drawn: the table behind it still shows the numbers it had.
     */
    #[Unexposed]
    public function rendered(View $view): void
    {
        if ($view->name() !== $this->getView()) {
            return;
        }
        $this->seen = array_map(fn (RecipeReview $review) => $review->version,
            array_filter($this->reviews ?? [], fn (RecipeReview $review) => $review->approvable()));
    }

    /** «اعتمد» on a row: approves it, or says what stops it (the owner's decision 1a). */
    #[Unexposed]
    public function approveRow(Product $product): void
    {
        $refusal = $this->reviewOf($product)->refusal();
        if ($refusal === null) {
            $this->approve([$product]);

            return;
        }
        Notification::make()->warning()->title("«{$product->name}» ما بتنعتمد هلّق")->body($refusal)
            ->actions([Action::make('recipe')->label('الوصفة')->button()->url(RecipeReviewResource::getUrl('edit', ['record' => $product]))])
            ->send();
    }

    /**
     * «اعتمد», on one row or on those ticked: each is approved on its own, and one that cannot be
     * is told by name without holding the others back.
     *
     * @param  iterable<Product>  $products
     */
    #[Unexposed]
    public function approve(iterable $products): void
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        $done = [];
        $hidden = [];
        $refused = [];
        foreach ($products as $product) {
            abort_unless($user->can('approveNutrition', $product), 403);
            try {
                app(RecipeReviews::class)->approve($product, $user, $this->seen[(int) $product->getKey()] ?? '');
                $done[] = $product->name;
                if ($product->hiddenBy() !== null) {
                    $hidden[] = $product->name;
                }
            } catch (RecipeNotApprovable $e) {
                $refused[] = str_contains($e->getMessage(), $product->name) ? $e->getMessage() : "«{$product->name}»: {$e->getMessage()}";
            }
        }
        $this->reviews = $this->strip = null;
        $this->flushCachedTableRecords();

        if ($done !== []) {
            // Approved is not always shown: its restaurant may have it switched off.
            $shown = match (count($hidden)) {
                0 => ' وظهرت بالموقع',
                count($done) => '، بس مخفية عن الموقع',
                default => '',
            };
            Notification::make()->success()
                ->title('اعتُمدت '.(count($done) === 1 ? "«{$done[0]}»" : ArabicCount::meals(count($done))).$shown)
                ->body($shown === '' ? 'مخفية عن الموقع: '.ArabicCount::names($hidden).'.' : null)
                ->send();
        }
        if ($refused !== []) {
            Notification::make()->danger()->persistent()->title('ما اعتُمدت')->body(implode(' ', $refused))->send();
        }
    }
}
