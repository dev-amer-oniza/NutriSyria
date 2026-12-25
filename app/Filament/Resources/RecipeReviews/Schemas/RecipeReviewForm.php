<?php

namespace App\Filament\Resources\RecipeReviews\Schemas;

use App\Filament\Clusters\Brands\Resources\Products\Schemas\ProductForm;
use App\Filament\Resources\RecipeReviews\Pages\EditRecipeReview;
use App\Livewire\ReviewNotesPanel;
use App\Models\Product;
use App\Services\Nutrition\RecipeDiff;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

/**
 * The recipe as it exists on the product's page («٢. شو فيه؟» and «٣. الطبخة», ProductForm), with
 * what the approver needs around it: where it stands, what changed, and the numbers of what is
 * sold moving with every amount they type.
 */
final class RecipeReviewForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'xl' => 3])
            ->components([
                View::make('filament.resources.recipe-reviews.status')
                    ->viewData(fn (EditRecipeReview $livewire) => ['review' => $livewire->review()])
                    ->columnSpanFull(),
                Group::make([
                    Section::make('١. الطبق')
                        ->components([
                            View::make('filament.resources.recipe-reviews.dish')->viewData(fn (Product $record) => ['product' => $record]),
                        ]),
                    ...ProductForm::recipeSteps(),
                    Section::make('التحضيرات اللي فيها')
                        ->description('شي بيعمله المطعم مرة وبيستعمله بأكتر من وجبة.')
                        ->visible(fn (EditRecipeReview $livewire) => $livewire->preparations() !== [])
                        ->components([
                            View::make('filament.resources.recipe-reviews.preparations')
                                ->viewData(fn (Product $record, EditRecipeReview $livewire) => ['preparations' => $livewire->preparations(), 'meal' => $record->id]),
                        ]),
                    Section::make('ملاحظات المراجعة')
                        ->description('إذا في شي لازم يصلّحه المطعم بنفسه.')
                        ->components([
                            Livewire::make(ReviewNotesPanel::class, fn (Product $record) => ['productId' => $record->id]),
                        ]),
                ])->columnSpan(['default' => 1, 'xl' => 2]),
                Section::make(fn (EditRecipeReview $livewire) => self::sold($livewire->preview()))
                    ->components([
                        View::make('filament.resources.recipe-reviews.values')
                            ->viewData(fn (EditRecipeReview $livewire) => ['preview' => $livewire->preview(), 'was' => $livewire->review()->wasKcal]),
                    ])
                    ->columnSpan(1)
                    ->extraAttributes(['class' => 'ns-review-values']),
            ]);
    }

    /**
     * "كيس 100 غ", from what is typed now.
     *
     * @param  array<string, mixed>  $preview
     */
    private static function sold(array $preview): string
    {
        return $preview['unit']->getLabel().($preview['grams'] !== null ? ' '.RecipeDiff::number(round($preview['grams'], 1)).' غ' : '');
    }
}
