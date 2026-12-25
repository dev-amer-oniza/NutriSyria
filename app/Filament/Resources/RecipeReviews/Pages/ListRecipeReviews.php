<?php

namespace App\Filament\Resources\RecipeReviews\Pages;

use App\Data\Nutrition\RecipeReview;
use App\Exceptions\RecipeNotApprovable;
use App\Filament\Resources\RecipeReviews\RecipeReviewResource;
use App\Filament\Support\Concerns\HiddenFromAdmin;
use App\Models\Product;
use App\Models\User;
use App\Services\Nutrition\RecipeReviews;
use App\Support\ArabicCount;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Locked;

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

    /** @var array<int, RecipeReview>|null of the rows shown, worked out once per request */
    private ?array $reviews = null;

    /** One page deep: the title says it. */
    #[Unexposed]
    public function getBreadcrumbs(): array
    {
        return [];
    }

    #[Unexposed]
    public function getSubheading(): string
    {
        $user = auth()->user();
        $waiting = $user instanceof User ? app(RecipeReviews::class)->waitingFor($user) : 0;

        return 'القيم لحجم البيع: الكيس، الصحن، القطعة. '.($waiting > 0 ? "بانتظارك\u{A0}{$waiting}." : 'ما في شي ينتظرك هلّق.');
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

    /** What was drawn is what may be approved from here on. */
    #[Unexposed]
    public function rendered(): void
    {
        $this->seen = array_map(fn (RecipeReview $review) => $review->version, $this->reviews ?? []);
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
        $refused = [];
        foreach ($products as $product) {
            abort_unless($user->can('approveNutrition', $product), 403);
            try {
                app(RecipeReviews::class)->approve($product, $user, $this->seen[(int) $product->getKey()] ?? '');
                $done[] = $product->name;
            } catch (RecipeNotApprovable $e) {
                $refused[] = str_contains($e->getMessage(), $product->name) ? $e->getMessage() : "«{$product->name}»: {$e->getMessage()}";
            }
        }
        $this->reviews = null;
        $this->flushCachedTableRecords();

        if ($done !== []) {
            Notification::make()->success()
                ->title(count($done) === 1 ? "اعتُمدت «{$done[0]}» وظهرت بالموقع" : 'اعتُمدت '.ArabicCount::meals(count($done)).' وظهرت بالموقع')
                ->send();
        }
        if ($refused !== []) {
            Notification::make()->danger()->persistent()->title('ما اعتُمدت')->body(implode(' ', $refused))->send();
        }
    }
}
