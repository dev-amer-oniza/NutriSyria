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
<p role="status" @class([
    'rounded-xl px-4 py-3 text-sm leading-7',
    'bg-success-50 text-success-800 dark:bg-success-400/10 dark:text-success-200' => $tone === 'success',
    'bg-warning-50 text-warning-800 dark:bg-warning-400/10 dark:text-warning-200' => $tone === 'warning',
    'bg-danger-50 text-danger-800 dark:bg-danger-400/10 dark:text-danger-200' => $tone === 'danger',
    'bg-gray-100 text-gray-800 dark:bg-white/5 dark:text-gray-200' => $tone === 'gray',
])><b>{{ $title }}</b> {{ $text }}</p>
