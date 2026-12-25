<?php

namespace App\Services\Nutrition;

use App\Auth\Access;
use App\Enums\NutritionApprovalStatus;
use App\Filament\Clusters\Brands\Pages\RecipeAnalysis;
use App\Filament\Clusters\Brands\Resources\Products\Pages\EditProduct;
use App\Filament\Clusters\Brands\Resources\Products\ProductResource;
use App\Models\Brand;
use App\Models\Product;
use App\Models\User;
use App\Services\Brands\BrandNutritionist;
use App\Support\ArabicCount;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The panel bell around a restaurant's product (the owner's choices 1 and 2):
 *  - its recipe is complete and waits for approval: the client's nutritionist hears, or the
 *    reviewers when it has none, once per review (product_recipes.review_requested_at, written
 *    without touching the recipe's own dates, which tell whether it changed after approval);
 *  - its values are approved: the restaurant's managers hear, and the review starts over.
 * The platform's own kitchen is the admin's and approved by them: nobody is told.
 */
class ProductNotices
{
    /**
     * Recipes saved in one go (RecipeChanges): those complete and not announced yet are, in one
     * notice per client. One still missing something is announced when it is complete.
     *
     * @param  list<int>  $recipeIds
     * @param  list<int>  $except  users who know already (whoever saved it)
     */
    public function recipesChanged(array $recipeIds, array $except = []): void
    {
        $products = self::waiting()
            ->whereHas('recipe', fn (Builder $recipe) => $recipe->whereKey($recipeIds))
            ->get()
            ->filter(fn (Product $product) => NutritionApprovalStatus::of($product)->needsReview());

        [$complete, $missing] = $products->partition(fn (Product $product) => $this->isComplete($product));
        $this->mark($missing->filter(fn (Product $product) => $product->recipe->review_requested_at !== null), false);

        foreach ($complete->filter(fn (Product $product) => $product->recipe->review_requested_at === null)->groupBy('brand_id') as $due) {
            $this->ask($due->first()->brand, $due, $except);
        }
    }

    /**
     * Someone else approves this client's recipes from now on: what waits is theirs, in one
     * notice. With $linked, that notice also tells them they were given the client.
     */
    public function handOver(Brand $brand, ?User $linked = null): void
    {
        $products = self::waiting()->where('brand_id', $brand->id)->get();
        // Announced to whoever had it before: a meal sent back with a note is announced again
        // when the note is answered (ProductReviewNotes).
        $this->mark($products, false);
        $due = $this->ready($products);

        if ($linked === null) {
            $this->ask($brand, $due);

            return;
        }

        Notification::make()
            ->title("صرت المسؤول عن اعتماد وصفات «{$brand->name}»")
            ->body($due->isEmpty()
                ? 'لما تجهز وصفة بيوصلك إشعار هون.'
                : 'عندك '.ArabicCount::meals($due->count()).' بانتظار اعتمادك. والجاي بيوصلك إشعاره هون.')
            ->icon('heroicon-o-clipboard-document-check')
            ->success()
            ->actions([Action::make('open')->label('افتح المنتجات')->url(ProductResource::getUrl('index'))->markAsRead()])
            ->sendToDatabase($linked);
        $this->mark($due, true);
    }

    /** How many of the client's meals are complete and wait for approval now. */
    public function readyCount(Brand $brand): int
    {
        return $this->ready(self::waiting()->where('brand_id', $brand->id)->get())->count();
    }

    /** The values became official: the restaurant hears, and a later change asks for review again. */
    public function approved(Product $product): void
    {
        DB::table('product_recipes')->where('product_id', $product->id)->update(['review_requested_at' => null]);

        $product->loadMissing('brand');
        /** @var Brand|null $brand */
        $brand = $product->brand;
        if (! $brand || $brand->is_platform) {
            return;
        }

        $managers = $brand->managers()->where('is_active', true)->get();
        if ($managers->isEmpty()) {
            return;
        }

        Notification::make()
            ->title("اعتُمدت قيم «{$product->name}»")
            ->body('صارت قيمه الغذائية رسمية، وظهر بصفحة مطعمك بالموقع.')
            ->icon('heroicon-o-check-badge')
            ->success()
            ->actions([
                Action::make('open')->label('المنتج')->url(EditProduct::getUrl(['record' => $product]))->markAsRead(),
                Action::make('site')->label('بالموقع')->url(route('site.meals.show', $product->id), shouldOpenInNewTab: true),
            ])
            ->sendToDatabase($managers);
    }

    /**
     * One notice for these meals of one client, to whoever approves them. Without anyone to tell
     * they stay unannounced, so whoever is linked later hears of them.
     *
     * @param  Collection<int, Product>  $products
     * @param  list<int>  $except
     */
    private function ask(Brand $brand, Collection $products, array $except = []): void
    {
        $responsible = $this->responsibleFor($brand);
        if ($products->isEmpty() || $responsible->isEmpty()) {
            return;
        }

        $tell = $responsible->reject(fn (User $user) => in_array((int) $user->id, $except, true));
        if ($tell->isNotEmpty()) {
            $one = $products->count() === 1 ? $products->first() : null;
            Notification::make()
                ->title($one
                    ? "«{$one->name}» من {$brand->name} ينتظر اعتمادك"
                    : ArabicCount::meals($products->count())." من {$brand->name} تنتظر اعتمادك")
                ->body($one
                    ? 'أضاف صاحب المطعم الوصفة أو عدّلها. راجع التحليل واعتمد القيم.'
                    : mb_strimwidth($products->pluck('name')->implode('، '), 0, 140, '…'))
                ->icon('heroicon-o-clipboard-document-check')
                ->warning()
                ->actions([$one
                    ? Action::make('open')->label('تحليل الوصفة')->url(RecipeAnalysis::getUrl().'?product='.$one->id)->markAsRead()
                    : Action::make('open')->label('افتح المنتجات')->url(ProductResource::getUrl('index'))->markAsRead()])
                ->sendToDatabase($tell);
        }

        $this->mark($products, true);
    }

    /** @return Collection<int, User> the client's nutritionist, or every active reviewer */
    private function responsibleFor(Brand $brand): Collection
    {
        // Asked for here, not injected: that service uses this one.
        $nutritionist = app(BrandNutritionist::class)->of($brand);

        return $nutritionist
            ? new Collection([$nutritionist])
            : User::permission(Access::NUTRITION_APPROVE)->where('is_active', true)->get();
    }

    /** @return Builder<Product> restaurants' products with what their status is read from */
    private static function waiting(): Builder
    {
        return NutritionApprovalStatus::withApprovalData(Product::query()->with('brand'))
            ->has('recipe')
            ->whereHas('brand', fn (Builder $brand) => $brand->where('is_platform', false));
    }

    /**
     * @param  Collection<int, Product>  $products
     * @return Collection<int, Product>
     */
    private function ready(Collection $products): Collection
    {
        return $products->filter(fn (Product $product) => NutritionApprovalStatus::of($product)->needsReview() && $this->isComplete($product));
    }

    private function isComplete(Product $product): bool
    {
        return app(RecipeAnalysisService::class)->missing($product) === [];
    }

    /** @param  Collection<int, Product>  $products */
    private function mark(Collection $products, bool $announced): void
    {
        if ($products->isNotEmpty()) {
            DB::table('product_recipes')->whereIn('product_id', $products->modelKeys())->update(['review_requested_at' => $announced ? now() : null]);
        }
    }
}
