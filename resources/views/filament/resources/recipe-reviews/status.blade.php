{{--
    Where the recipe stands, in one line for whoever approves it, and what their edit will do.
    $review: App\Data\Nutrition\RecipeReview of the saved recipe; $preview: PreviewedRecipe, as typed now.
--}}
@php
    use App\Enums\NutritionApprovalStatus as S;
    use App\Services\Nutrition\RecipeDiff;

    $blocker = $preview->blocker();
    [$tone, $title, $text] = match (true) {
        $review->status === S::Approved && $blocker !== null => ['danger', $blocker.'.', 'ما بتنحفظ هيك، لأنها معتمدة وظاهرة للناس.'],
        $review->status === S::Approved => ['success', 'معتمدة وظاهرة للناس.', 'إذا عدّلتها إنت، بتنحسب من جديد وبتضل معتمدة باسمك، وبيوصل الفرق لصاحب المطعم.'],
        $review->status === S::ChangesRequested => ['gray', 'عند المطعم للتعديل.', 'عليها ملاحظة مفتوحة. بيوصلك إشعار لما يعدّلها، أو سكّرها من «ملاحظات المراجعة» واعتمدها إنت.'],
        $blocker !== null => ['danger', $blocker.'.', match (true) {
            $preview->missing !== [] => 'ما بتنعتمد قبل ما ينحل هالشي: عدّلها هون، أو ابعت ملاحظة للمطعم.',
            $preview->wrongPreparation !== null => 'الغلط بوزن التحضير، مو بهالوجبة: افتحه من «التحضيرات».',
            default => 'ما بتنعتمد هيك: راجع الوزن والعدد بـ«الطبخة».',
        }],
        $review->status === S::Changed => ['warning', $review->changes === [] ? 'تغيّرت بعد الاعتماد.' : 'تغيّرت بعد الاعتماد: '.RecipeDiff::text($review->changes, 8).'.', 'مو ظاهرة بالموقع لحد ما تعتمدها.'],
        default => ['warning', 'بانتظار اعتمادك.', 'بتظهر بالموقع أول ما تعتمدها.'],
    };
@endphp
@include('filament.recipe.status')
