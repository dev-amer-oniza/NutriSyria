<?php

namespace App\Providers;

use App\Auth\Access;
use App\Models\Brand;
use App\Models\DataSource;
use App\Models\Food;
use App\Models\FoodNutrientValue;
use App\Models\FoodPortion;
use App\Models\FoodSourceRecord;
use App\Models\Permission;
use App\Models\Preparation;
use App\Models\PreparationIngredient;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductRecipe;
use App\Models\ProductRecipeIngredient;
use App\Models\ProductReviewNote;
use App\Models\Role;
use App\Models\User;
use App\Services\Brands\BrandNutritionist;
use App\Services\Consultations\ConsultationService;
use App\Services\Nutrition\GramsConverter;
use App\Services\Nutrition\MadeGraph;
use App\Services\Nutrition\RecipeChanges;
use App\Services\Site\PublicCatalogCache;
use App\View\Composers\NotificationBellComposer;
use App\View\Composers\ProfileReminderComposer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(GramsConverter::class);
        $this->app->scoped(RecipeChanges::class);
    }

    /**
     * What the public site shows is cached (PublicCatalogCache): any change to it clears the
     * cache, so the next visitor sees it at once.
     */
    /** A restaurant's recipe that now waits for approval tells who approves it, once the whole save is done (RecipeChanges). */
    private function watchRecipes(): void
    {
        // None of these returns a value: a listener that returns false stops the ones after it.
        ProductRecipe::saved(function (ProductRecipe $recipe): void {
            app(RecipeChanges::class)->add($recipe->id);
            // How many it makes, or what one is called, changes nothing in a gram of it.
            if ($recipe->wasRecentlyCreated || $recipe->wasChanged('weight_after_cooking_g')) {
                self::touchMealsMadeWith($recipe->id);
            }
        });
        ProductRecipeIngredient::saved(function (ProductRecipeIngredient $line): void {
            app(RecipeChanges::class)->add($line->product_recipe_id);
            if ($line->wasRecentlyCreated || $line->wasChanged(['food_source_record_id', 'preparation_id', 'ingredient_product_id', 'measure_unit_id', 'food_portion_id', 'amount'])) {
                self::touchMealsMadeWith($line->product_recipe_id);
            }
        });
        // The last thing a dish lacked may be its allergens: answering them can complete it, and
        // whoever approves it hears then. An approved dish tells nobody (the owner's decision).
        Product::saved(function (Product $product): void {
            if ($product->wasChanged('allergens')) {
                app(RecipeChanges::class)->add($product->recipe()->value('id'));
            }
        });
        $this->app->terminating(fn () => $this->app->make(RecipeChanges::class)->tell());

        // A nutritionist whose account is deleted hands their clients' recipes back to the reviewers,
        // and the people they follow get their own numbers back.
        User::deleting(function (User $user): void {
            app(BrandNutritionist::class)->release($user);
            app(ConsultationService::class)->release($user);
        });
        // An ingredient taken out leaves no line to read a date from: the recipe's own moves (and
        // saving it tells who approves it, above).
        ProductRecipeIngredient::deleted(function (ProductRecipeIngredient $line): void {
            ProductRecipe::query()->find($line->product_recipe_id)?->touch();
            self::touchMealsMadeWith($line->product_recipe_id);
        });

        // A preparation's own recipe changed: every product line using it is touched, so those
        // products read "تغيّرت الوصفة بعد الاعتماد" and go back to the nutritionist (the owner's
        // request). Its name or note, or a save with nothing changed, leaves them approved.
        Preparation::saved(function (Preparation $prep): void {
            if ($prep->changedTheRecipe()) {
                self::touchLinesOf($prep->getKey());
            }
        });
        PreparationIngredient::saved(function (PreparationIngredient $line): void {
            if ($line->changedTheRecipe()) {
                self::touchLinesOf($line->preparation_id);
            }
        });
        PreparationIngredient::deleted(function (PreparationIngredient $line): void {
            self::touchLinesOf($line->preparation_id);
        });
        Preparation::updated(function (Preparation $prep): void {
            if ($prep->wasChanged('name')) {
                ProductRecipe::renameIngredient('preparation_id', (int) $prep->id, (string) $prep->getOriginal('name'), (string) $prep->name);
            }
        });
        Product::updated(function (Product $product): void {
            if ($product->wasChanged('name')) {
                ProductRecipe::renameIngredient('ingredient_product_id', (int) $product->id, (string) $product->getOriginal('name'), (string) $product->name);
            }
        });
    }

    private static function touchLinesOf(?int $preparationId): void
    {
        if ($preparationId) {
            app(RecipeChanges::class)->addPreparation($preparationId);
            self::touchLines([$preparationId], []);
        }
    }

    /** A product's recipe changed: so did every meal made with it (the owner's rule, as for a preparation). */
    private static function touchMealsMadeWith(int $recipeId): void
    {
        if ($product = ProductRecipe::query()->whereKey($recipeId)->value('product_id')) {
            self::touchLines([], [(int) $product]);
        }
    }

    /**
     * The recipe lines that hold any of these, and those that hold something made with them: all in
     * one go, so touching a line leads to no other.
     *
     * @param  list<int>  $preparationIds
     * @param  list<int>  $productIds
     */
    private static function touchLines(array $preparationIds, array $productIds): void
    {
        $made = app(MadeGraph::class)->uses($preparationIds, $productIds);
        if ($made['products'] === []) {
            return;
        }
        ProductRecipeIngredient::query()
            ->madeWith([...$preparationIds, ...$made['preparations']], [...$productIds, ...$made['products']])
            ->get()->each->touch();
    }

    private function watchPublicCatalog(): void
    {
        $models = [Brand::class, Product::class, ProductRecipe::class, ProductRecipeIngredient::class,
            FoodNutrientValue::class, Food::class, FoodSourceRecord::class, ProductCategory::class, Preparation::class, PreparationIngredient::class,
            // An open note takes a meal off the site; a source's name and priority are told on /method.
            ProductReviewNote::class, DataSource::class,
            // The weight of a cup or a piece can complete a recipe that waited for it (RecipeReviews).
            FoodPortion::class];

        foreach ($models as $model) {
            foreach (['saved', 'deleted'] as $event) {
                $model::$event(fn () => app(PublicCatalogCache::class)->flush());
            }
        }
    }

    public function boot(): void
    {
        $this->configureRateLimits();
        View::composer('site.layouts.app', ProfileReminderComposer::class);
        View::composer('site.partials.header', NotificationBellComposer::class);
        $this->watchPublicCatalog();
        $this->watchRecipes();
        foreach ([Role::class, Permission::class] as $model) {
            $model::saved(fn () => Access::forget());
            $model::deleted(fn () => Access::forget());
        }

        // N+1 guard (the owner's decision 4a): outside production, a relation loaded one row
        // at a time inside a list is an error, so a slow page is caught before it ships.
        Model::preventLazyLoading(! $this->app->isProduction());

        Livewire::setUpdateRoute(function ($handle) {
            return Route::post('/livewire/update', $handle)
                ->middleware(['web']);
        });

        Livewire::setScriptRoute(function ($handle) {
            return Route::get('/livewire/livewire.js', $handle)
                ->middleware(['web']);
        });
    }

    /**
     * Per-visitor limits on the site's account forms. A blocked visitor is sent back to the
     * form with a message instead of a bare 429 page.
     */
    private function configureRateLimits(): void
    {
        $tooMany = fn () => back()->withInput(request()->except('password'))
            ->with('error', 'طلبات كثيرة خلال وقت قصير. انتظر دقيقة ثم حاول مجدداً.');

        RateLimiter::for('auth-forms', fn (Request $request) => Limit::perMinute(10)->by($request->ip())->response($tooMany));
        RateLimiter::for('auth-codes', fn (Request $request) => Limit::perMinute(3)->by($request->ip())->response($tooMany));
        // "متابعتي": logging a meal is a small write; 30 a minute is far more than anyone eats.
        RateLimiter::for('daily', fn (Request $request) => Limit::perMinute(30)->by($request->user()?->id ?: $request->ip())->response($tooMany));
    }
}
