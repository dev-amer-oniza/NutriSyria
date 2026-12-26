<?php

namespace App\Filament\Clusters\Brands\Pages;

use App\Data\Nutrition\Made;
use App\Exceptions\RecipeNotApprovable;
use App\Filament\Clusters\Brands\BrandsCluster;
use App\Filament\Clusters\Brands\Resources\Products\ProductResource;
use App\Filament\Support\Concerns\HiddenFromAdmin;
use App\Models\Brand;
use App\Models\Preparation;
use App\Models\PreparationIngredient;
use App\Models\Product;
use App\Models\User;
use App\Services\Brands\BrandNutritionist;
use App\Services\Nutrition\RecipeAnalysisService;
use App\Services\Nutrition\RecipePreview;
use App\Services\Nutrition\RecipeReviews;
use App\Services\Nutrition\RecipeSnapshots;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Throwable;

class RecipeAnalysis extends Page
{
    use HiddenFromAdmin;

    protected string $view = 'filament.clusters.brands.pages.recipe-analysis';

    protected static ?string $cluster = BrandsCluster::class;

    protected static bool $shouldRegisterNavigation = false; // تُفتح فقط من زر على صفحة المنتج

    protected static ?string $title = 'تحليل الوصفة';

    /** Set once in mount() after the access check; the browser cannot swap it for another product. */
    #[Locked]
    public ?Product $product = null;

    public ?array $result = null;

    /** The recipe the numbers shown were worked out from: only that one may be approved here. */
    #[Locked]
    public string $seen = '';

    public ?string $errorMessage = null;

    /** Brand owners, the nutritionist and admins; which product is checked in mount(). */
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->can('viewAny', Product::class);
    }

    public function mount(): void
    {
        $productId = (int) request()->query('product');
        $this->product = Product::with('brand')->find($productId);

        // Another brand's product answers exactly like a missing one: no hint that it exists.
        if (! $this->product || ! Gate::allows('view', $this->product)) {
            abort(404);
        }

        $this->runAnalysis();
    }

    public function hasOpenNotes(): bool
    {
        return $this->product !== null && $this->product->reviewNotes()->open()->exists();
    }

    /** A note was sent or closed in the notes panel below: show or hide the approve button. */
    #[On('review-notes-changed')]
    public function refreshNotes(): void {}

    public function canApprove(): bool
    {
        return $this->product !== null && Gate::allows('approveNutrition', $this->product);
    }

    /** Who approves this one: the client's own nutritionist by name, or the reviewers. */
    public function approvedByText(): string
    {
        $brand = $this->product?->loadMissing('brand')->brand;
        $nutritionist = $brand instanceof Brand ? app(BrandNutritionist::class)->of($brand) : null;

        return $nutritionist ? 'أخصائي التغذية '.BrandNutritionist::nameOf($nutritionist) : 'مراجع الوصفات';
    }

    /** The product's page to go back to: whoever approves may not edit, so the one they may open. */
    protected function productUrl(): string
    {
        return ProductResource::pageUrlFor($this->product);
    }

    /** Opened from the product, not from the section's menu: like the product's own page, without it. */
    public function getSubNavigation(): array
    {
        return [];
    }

    /** «رجوع للمنتج» (App\Filament\Support\BackLink). */
    public function backLink(): ?array
    {
        return $this->product ? ['url' => $this->productUrl(), 'label' => 'رجوع للمنتج'] : null;
    }

    /**
     * The brand's own preparations in this recipe (كريمة تمر): what is in each, and per 100 g
     * of it (energy, protein, fat, carbohydrate only: the owner's request).
     *
     * @return list<array{name: string, per100g: array<string, ?float>, unconverted: list<string>}>
     */
    public function preparations(): array
    {
        if (! $this->product) {
            return [];
        }
        $ids = $this->product->recipeIngredients()->whereNotNull('preparation_id')->distinct()->pluck('preparation_id');
        if ($ids->isEmpty()) {
            return [];
        }

        $preview = app(RecipePreview::class);

        return Preparation::query()->whereKey($ids)->orderBy('name')
            ->with('ingredients')
            ->get()
            ->map(function (Preparation $prep) use ($preview) {
                $values = $preview->per100g([
                    'ingredients' => $prep->ingredients->map(fn (PreparationIngredient $line) => [
                        'food_source_record_id' => $line->product_id ? Made::key(Made::PRODUCT, (int) $line->product_id) : $line->food_source_record_id,
                        ...$line->only(['measure_unit_id', 'amount', 'food_portion_id']),
                    ])->all(),
                    'weight_after_g' => $prep->weight_after_g,
                ], (int) $prep->brand_id);

                return ['name' => $prep->name, 'per100g' => $values['per100g'], 'unconverted' => [...$values['unconverted'], ...$values['unusable']]];
            })->all();
    }

    public function runAnalysis(): void
    {
        $this->errorMessage = null;
        $this->result = null;
        $this->seen = RecipeSnapshots::version(app(RecipeSnapshots::class)->one($this->product));

        try {
            $this->result = app(RecipeAnalysisService::class)->analyze($this->product)->toArray();
        } catch (RecipeNotApprovable $e) {
            $this->errorMessage = $e->getMessage();
        } catch (Throwable $e) {
            report($e);
            $this->errorMessage = 'ما قدرنا نحسب هالوصفة هلّق. جرّب من جديد، وإذا ضلّت بلّغ إدارة المنصة.';
        }
    }

    public function approveAnalysis(): void
    {
        // Checked again here, not only by hiding the button.
        abort_unless($this->canApprove(), 403);

        $user = auth()->user();
        assert($user instanceof User && $this->product !== null);

        try {
            app(RecipeReviews::class)->approve($this->product, $user, $this->seen);

            Notification::make()
                ->title('تم اعتماد التحليل')
                ->body('أصبحت هذه القيم هي التحليل الرسمي للمنتج.')
                ->success()
                ->send();

            $this->redirect($this->productUrl());
        } catch (RecipeNotApprovable $e) {
            // Changed meanwhile: the new numbers are the ones to read before approving.
            $this->runAnalysis();
            Notification::make()
                ->title('ما اعتُمدت')
                ->body($e->getMessage())
                ->danger()
                ->persistent()
                ->send();
        }
    }
}
