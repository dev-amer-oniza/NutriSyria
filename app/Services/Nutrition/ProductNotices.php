<?php

namespace App\Services\Nutrition;

use App\Auth\Access;
use App\Enums\NutritionApprovalStatus;
use App\Filament\Clusters\Brands\Resources\Preparations\Pages\EditPreparation;
use App\Filament\Clusters\Brands\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\RecipeReviews\RecipeReviewResource;
use App\Models\Brand;
use App\Models\Preparation;
use App\Models\Product;
use App\Models\User;
use App\Services\Brands\BrandNutritionist;
use App\Support\ArabicCount;
use Closure;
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
 *  - its values are approved: the restaurant's managers hear, and the review starts over;
 *  - whoever approves it edited the recipe themselves: the managers hear what changed, to cook it
 *    that way from now on (the owner's decision 7a);
 *  - a preparation changed: one notice for all the meals it is in, either way (9a).
 * The platform's own kitchen is the admin's and approved by them: nobody is told.
 */
class ProductNotices
{
    public function __construct(private readonly RecipeAnalysisService $analysis) {}

    /**
     * Recipes saved in one go (RecipeChanges): those complete and not announced yet are, in one
     * notice per client. One still missing something is announced when it is complete.
     *
     * @param  list<int>  $recipeIds
     * @param  list<int>  $except  users who know already (whoever saved it)
     * @param  ?int  $preparationId  the preparation they all changed through, which the notice names
     */
    public function recipesChanged(array $recipeIds, array $except = [], ?int $preparationId = null): void
    {
        $products = self::waiting()
            ->whereHas('recipe', fn (Builder $recipe) => $recipe->whereKey($recipeIds))
            ->get()
            ->filter(fn (Product $product) => NutritionApprovalStatus::of($product)->needsReview());

        $lacks = $this->analysis->missingMany($products);
        [$complete, $missing] = $products->partition(fn (Product $product) => $lacks[(int) $product->id] === []);
        $this->mark($missing->filter(fn (Product $product) => $product->recipe->review_requested_at !== null), false);

        foreach ($complete->filter(fn (Product $product) => $product->recipe->review_requested_at === null)->groupBy('brand_id') as $due) {
            $this->ask($due->first()->brand, $due, $except, $preparationId ? Preparation::query()->find($preparationId) : null);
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
            ->actions([Action::make('open')->label('افتح الوصفات')->url(RecipeReviewResource::getUrl('index'))->markAsRead()])
            ->sendToDatabase($linked);
        $this->mark($due, true);
    }

    /** How many of the client's meals are complete and wait for approval now. */
    public function readyCount(Brand $brand): int
    {
        return $this->ready(self::waiting()->where('brand_id', $brand->id)->get())->count();
    }

    /**
     * The values became official: the restaurant hears, and a later change asks for review again.
     *
     * @param  list<string>  $changes  what whoever approved it changed in the recipe first (RecipeDiff)
     * @param  bool  $kept  it was approved already and stays so: only what they changed is news
     */
    public function approved(Product $product, array $changes = [], ?User $by = null, bool $kept = false): void
    {
        DB::table('product_recipes')->where('product_id', $product->id)->update(['review_requested_at' => null]);

        if ($kept) {
            $this->edited($product, $by, $changes, true);

            return;
        }

        $this->tellManagers($product, $by, fn (Notification $notice) => $notice
            ->title("اعتُمدت قيم «{$product->name}»")
            ->body(($changes === [] ? '' : self::who($product->brand_id, $by).' عدّل عليها قبل الاعتماد: '.RecipeDiff::text($changes).'. اطبخها هيك من هلّق. ')
                .'صارت قيمه الغذائية رسمية، '.match ($product->hiddenBy()) {
                    'product' => 'وبيظهر بالموقع لما تشغّل «ظاهر بالموقع» من صفحته.',
                    'brand' => 'وبيظهر بالموقع لما تفعّل الإدارة صفحة مطعمك.',
                    null => 'وظهر بصفحة مطعمك بالموقع.',
                })
            ->icon('heroicon-o-check-badge')
            ->success(), onSite: $product->hiddenBy() === null);
    }

    /**
     * Whoever approves the recipe edited it: its restaurant hears what changed.
     *
     * @param  list<string>  $changes
     * @param  bool  $approved  it is on the site with the new numbers; otherwise it still waits
     */
    public function edited(Product $product, ?User $by, array $changes, bool $approved): void
    {
        if ($changes === []) {
            return;
        }

        // Worked out again with it (RecipeReviews::saved), and still approved.
        $with = PreparationReviews::approved(app(PreparationReviews::class)->mealsWith($product));
        $this->tellManagers($product, $by, fn (Notification $notice) => $notice
            ->title(self::who($product->brand_id, $by)." عدّل «{$product->name}»")
            ->body(RecipeDiff::text($changes).'. '.($with->isEmpty() ? '' : 'وانحسبت معها من جديد: '.ArabicCount::names($with->pluck('name')).'. ').($approved
                ? ($product->hiddenBy() === null ? 'ضلّت معتمدة وظاهرة بالموقع بأرقامها الجديدة.' : 'ضلّت معتمدة بأرقامها الجديدة.').' إذا التعديل صح، اطبخها هيك من هلّق.'
                : 'لسا بانتظار الاعتماد. إذا التعديل مو صح، رجّعه من صفحة المنتج.'))
            ->icon('heroicon-o-pencil-square')
            ->info(), onSite: $approved && $product->hiddenBy() === null);
    }

    /**
     * Whoever approves the recipes edited a preparation: its restaurant hears once, however many
     * meals it is in.
     *
     * @param  list<string>  $changes
     * @param  Collection<int, Product>  $kept  the meals worked out again, still approved
     */
    public function preparationEdited(Preparation $preparation, User $by, array $changes, Collection $kept): void
    {
        $brand = $preparation->loadMissing('brand')->brand;
        if ($changes === [] || ! $brand instanceof Brand) {
            return;
        }

        $this->tell($brand, $by, Notification::make()
            ->title(self::who($brand->id, $by)." عدّل تحضير «{$preparation->name}»")
            ->body(RecipeDiff::text($changes).'. '.($kept->isEmpty()
                ? 'إذا التعديل مو صح، رجّعه من صفحة التحضير.'
                : 'انحسبت من جديد وضلّت معتمدة: '.ArabicCount::names($kept->pluck('name')).'. إذا التعديل صح، حضّرها هيك من هلّق.'))
            ->icon('heroicon-o-pencil-square')
            ->info()
            ->actions([Action::make('open')->label('التحضير')->url(EditPreparation::getUrl(['record' => $preparation]))->markAsRead()]));
    }

    /**
     * To the restaurant's managers, but not to whoever did it when they manage it too.
     *
     * @param  Closure(Notification): Notification  $write
     */
    private function tellManagers(Product $product, ?User $by, Closure $write, bool $onSite): void
    {
        $product->loadMissing('brand');
        /** @var Brand|null $brand */
        $brand = $product->brand;
        if (! $brand || $brand->is_platform) {
            return;
        }

        $this->tell($brand, $by, $write(Notification::make())
            ->actions([
                Action::make('open')->label('المنتج')->url(EditProduct::getUrl(['record' => $product]))->markAsRead(),
                ...($onSite ? [Action::make('site')->label('بالموقع')->url(route('site.meals.show', $product->id), shouldOpenInNewTab: true)] : []),
            ]));
    }

    private function tell(Brand $brand, ?User $by, Notification $notice): void
    {
        $managers = $brand->managers()->where('is_active', true)->when($by, fn ($users) => $users->whereKeyNot($by->id))->get();
        if ($managers->isNotEmpty()) {
            $notice->sendToDatabase($managers);
        }
    }

    /** «أخصائيك» for the client's own nutritionist, else the reviewer. */
    private static function who(int $brandId, ?User $by): string
    {
        return $by !== null && $by->reviewsBrand($brandId) ? 'أخصائيك' : 'مراجع الوصفات';
    }

    /**
     * One notice for these meals of one client, to whoever approves them. Without anyone to tell
     * they stay unannounced, so whoever is linked later hears of them.
     *
     * @param  Collection<int, Product>  $products
     * @param  list<int>  $except
     * @param  ?Preparation  $preparation  what they all changed through (the owner's decision 9a)
     */
    private function ask(Brand $brand, Collection $products, array $except = [], ?Preparation $preparation = null): void
    {
        $responsible = $this->responsibleFor($brand);
        if ($products->isEmpty() || $responsible->isEmpty()) {
            return;
        }

        $tell = $responsible->reject(fn (User $user) => in_array((int) $user->id, $except, true));
        if ($tell->isNotEmpty() && $preparation) {
            $changes = app(PreparationReviews::class)->changes($preparation, $products);
            Notification::make()
                ->title("تغيّر تحضير «{$preparation->name}» عند {$brand->name}")
                ->body(($changes === [] ? '' : RecipeDiff::text($changes).'. ').'أثّرت على '.ArabicCount::meals($products->count()).': '
                    .ArabicCount::names($products->pluck('name')).'. راجع أرقامها الجديدة واعتمدها سوا.')
                ->icon('heroicon-o-beaker')
                ->warning()
                ->actions([Action::make('open')->label('افتح الوجبات')
                    ->url(RecipeReviewResource::getUrl('index', ['preparation' => $preparation->id]))->markAsRead()])
                ->sendToDatabase($tell);
        } elseif ($tell->isNotEmpty()) {
            $one = $products->count() === 1 ? $products->first() : null;
            Notification::make()
                ->title($one
                    ? "«{$one->name}» من {$brand->name} ينتظر اعتمادك"
                    : ArabicCount::meals($products->count())." من {$brand->name} تنتظر اعتمادك")
                ->body($one
                    ? 'أضاف صاحب المطعم الوصفة أو عدّلها. راجع أرقامها واعتمدها.'
                    : mb_strimwidth($products->pluck('name')->implode('، '), 0, 140, '…'))
                ->icon('heroicon-o-clipboard-document-check')
                ->warning()
                ->actions([$one
                    ? Action::make('open')->label('افتح الوصفة')->url(RecipeReviewResource::getUrl('edit', ['record' => $one]))->markAsRead()
                    : Action::make('open')->label('افتح الوصفات')->url(RecipeReviewResource::getUrl('index'))->markAsRead()])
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
        $due = $products->filter(fn (Product $product) => NutritionApprovalStatus::of($product)->needsReview());
        $lacks = $this->analysis->missingMany($due);

        return $due->filter(fn (Product $product) => $lacks[(int) $product->id] === []);
    }

    /** @param  Collection<int, Product>  $products */
    private function mark(Collection $products, bool $announced): void
    {
        if ($products->isNotEmpty()) {
            DB::table('product_recipes')->whereIn('product_id', $products->modelKeys())->update(['review_requested_at' => $announced ? now() : null]);
        }
    }
}
