{{--
    Where the recipe stands, in one line for whoever approves it, and what their edit will do.
    $review: App\Data\Nutrition\RecipeReview of the saved recipe; $preview: PreviewedRecipe, as typed now;
    $madeTab: what the tab with the restaurant's own in it is called (RecipeSections::madeLabel).
--}}
@php
    use App\Enums\NutritionApprovalStatus as S;
    use App\Services\Nutrition\RecipeDiff;

    $blocker = $preview->blocker(kept: $review->status === S::Approved);
    [$tone, $title, $text] = match (true) {
        $review->status === S::Approved && $blocker !== null => ['danger', $blocker.'.', 'ما بتنحفظ هيك، لأنها معتمدة وظاهرة للناس.'],
        $review->status === S::Approved && $preview->lacksAllergens => ['warning', 'معتمدة وظاهرة للناس، بس مسبّبات الحساسية مو محدّدة.', 'صفحتها بالموقع بتقول «لم نتحقق بعد». اخترها من «مسبّبات الحساسية» واضغط «احفظ».'],
        $review->status === S::Approved => ['success', 'معتمدة وظاهرة للناس.', 'إذا عدّلتها إنت، بتنحسب من جديد وبتضل معتمدة باسمك، وبيوصل الفرق لصاحب المطعم.'],
        $review->status === S::ChangesRequested => ['gray', 'عند المطعم للتعديل.', 'عليها ملاحظة مفتوحة. بيوصلك إشعار لما يعدّلها، أو سكّرها من «ملاحظات المراجعة» واعتمدها إنت.'],
        $blocker !== null => ['danger', $blocker.'.', match (true) {
            $preview->missing !== [] || $preview->lacksAllergens => 'ما بتنعتمد قبل ما ينحل هالشي: عدّلها هون، أو ابعت ملاحظة للمطعم.',
            $preview->wrongMade !== null => 'الغلط بوزن '.($preview->wrongMade['product'] ? 'المنتج اللي جوّاها' : 'التحضير')."، مو بهالوجبة: افتحه من «{$madeTab}».",
            default => 'ما بتنعتمد هيك: راجع الوزن والعدد بـ«الطبخة».',
        }],
        $review->status === S::Changed => ['warning', $review->changes === [] ? 'تغيّرت بعد الاعتماد.' : 'تغيّرت بعد الاعتماد: '.RecipeDiff::text($review->changes, 8).'.', 'مو ظاهرة بالموقع لحد ما تعتمدها.'],
        default => ['warning', 'بانتظار اعتمادك.', 'بتظهر بالموقع أول ما تعتمدها.'],
    };
@endphp
@include('filament.recipe.status')
