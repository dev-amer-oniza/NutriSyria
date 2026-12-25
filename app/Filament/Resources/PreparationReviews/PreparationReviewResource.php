<?php

namespace App\Filament\Resources\PreparationReviews;

use App\Auth\Access;
use App\Filament\Clusters\Brands\Resources\Preparations\PreparationResource;
use App\Filament\Clusters\Brands\Resources\Products\Schemas\IngredientRows;
use App\Filament\Resources\PreparationReviews\Pages\EditPreparationReview;
use App\Models\Preparation;
use App\Models\User;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A preparation (كريمة تمر) as whoever approves the recipes using it reads and corrects it, a step
 * inside «اعتماد الوصفات»: what is in it and its weight, beside every meal it moves. No list of its
 * own: it is opened from a recipe, or from the notice that it changed.
 *
 * @phpstan-extends Resource<Preparation>
 */
class PreparationReviewResource extends Resource
{
    protected static ?string $model = Preparation::class;

    protected static ?string $slug = 'approvals/preparations';

    protected static bool $shouldRegisterNavigation = false;

    protected static bool $isGloballySearchable = false;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'تحضير';

    /** The right to correct it (PreparationPolicy::review), not to own it: no adding, no deleting. */
    public static function getAuthorizationResponse(string $action, ?Model $record = null): Response
    {
        $user = auth()->user();
        if (! $user instanceof User || $user->isSuperAdmin() || ! $user->approvesRecipes() || ! in_array($action, ['viewAny', 'view', 'update'], true)) {
            return Response::deny();
        }

        return $record === null || $user->can('review', $record) ? Response::allow() : Response::deny();
    }

    /** Those of the clients whose recipes this person approves; any other is not found. */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $query = parent::getEloquentQuery()->whereHas('brand', fn (Builder $brand) => $brand->where('is_platform', false));

        return match (true) {
            ! $user instanceof User || $user->isSuperAdmin() => $query->whereRaw('1 = 0'),
            $user->allows(Access::NUTRITION_APPROVE) => $query,
            default => $query->whereIn('brand_id', $user->reviewedBrandIds()),
        };
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'xl' => 3])
            ->components([
                Group::make([
                    Section::make('شو فيه؟')
                        ->description('الاسم بيعدّله صاحب المطعم، والمكوّنات والوزن فيك تصلّحهن إنت.')
                        ->components([IngredientRows::preparationRepeater()]),
                    Section::make('بعد التحضير')
                        ->components([PreparationResource::weightField()]),
                    PreparationResource::contents(),
                ])->columnSpan(['default' => 1, 'xl' => 2]),
                Section::make('الوجبات اللي فيها هالتحضير')
                    ->description('سعرات الوحدة اللي بتنباع، وبتتغيّر مع كل كمية بتكتبها.')
                    ->components([
                        View::make('filament.resources.preparation-reviews.meals')
                            ->viewData(fn (EditPreparationReview $livewire) => ['meals' => $livewire->impact()]),
                    ])
                    ->columnSpan(1),
            ]);
    }

    public static function getPages(): array
    {
        return ['edit' => EditPreparationReview::route('/{record}')];
    }
}
