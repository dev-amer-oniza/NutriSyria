<?php

namespace App\Filament\Resources\RecipeReviews;

use App\Enums\NutritionApprovalStatus;
use App\Filament\Resources\RecipeReviews\Pages\EditRecipeReview;
use App\Filament\Resources\RecipeReviews\Pages\ListRecipeReviews;
use App\Filament\Resources\RecipeReviews\Schemas\RecipeReviewForm;
use App\Filament\Resources\RecipeReviews\Tables\RecipeReviewsTable;
use App\Models\Product;
use App\Models\User;
use App\Services\Nutrition\RecipeReviews;
use App\Services\Site\MealApprovers;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * «اعتماد الوصفات»: the one place whoever approves recipes works in (the owner's decisions 5a–12a),
 * a client's nutritionist or the reviewers. A table of what they approve, with the numbers of what
 * is sold and one press to approve, and each recipe's own page behind its row. The products
 * themselves (name, picture, price) stay their restaurant's: nothing here writes them.
 *
 * @phpstan-extends Resource<Product>
 */
class RecipeReviewResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static ?string $slug = 'approvals';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|BackedEnum|null $activeNavigationIcon = Heroicon::ClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'المطاعم والبراندات';

    protected static ?int $navigationSort = 0;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'اعتماد الوصفات';

    protected static ?string $modelLabel = 'وصفة';

    protected static ?string $pluralModelLabel = 'الوصفات';

    // The products have their own search results (ProductResource), which lead here.
    protected static bool $isGloballySearchable = false;

    /**
     * Not the product's own policy: that one says who may change the product. Here the right is to
     * approve its recipe (ProductPolicy::approveNutrition), and only reading and editing it exist.
     */
    public static function getAuthorizationResponse(string $action, ?Model $record = null): Response
    {
        $user = auth()->user();
        if (! $user instanceof User || $user->isSuperAdmin() || ! $user->approvesRecipes() || ! in_array($action, ['viewAny', 'view', 'update'], true)) {
            return Response::deny();
        }

        return $record === null || ($record instanceof Product && ! $record->isPlatform() && $user->can('approveNutrition', $record)) ? Response::allow() : Response::deny();
    }

    /** What the signed-in person approves; anyone else's recipe is not found. */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $query = parent::getEloquentQuery();

        return $user instanceof User ? RecipeReviews::approvedBy($user, NutritionApprovalStatus::withApprovalData($query)) : $query->whereRaw('1 = 0');
    }

    /** How many wait for them, on every page of the panel. */
    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();
        $waiting = $user instanceof User ? app(RecipeReviews::class)->waitingFor($user) : 0;

        return $waiting > 0 ? (string) $waiting : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'وصفات بانتظار اعتمادك';
    }

    /**
     * The line under a page's title, and for a nutritionist one more: their name goes on the public
     * page of what they approve (MealApprovers). A notice opens a recipe with no stop at the table,
     * so both pages say it. The reviewer is not named there, nor told here.
     */
    public static function subheading(string $line): string|Htmlable
    {
        $user = auth()->user();

        return $user instanceof User && MealApprovers::names($user)
            ? new HtmlString(e($line).'<br>اسمك بيظهر للناس بصفحة كل وجبة بتعتمدها.')
            : $line;
    }

    public static function form(Schema $schema): Schema
    {
        return RecipeReviewForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RecipeReviewsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRecipeReviews::route('/'),
            'edit' => EditRecipeReview::route('/{record}'),
        ];
    }
}
