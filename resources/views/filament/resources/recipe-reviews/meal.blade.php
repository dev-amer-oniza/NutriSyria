{{--
    The meal's cell in the approvals table: its name with what is sold (كيس 100 غ), then the one
    thing to know before approving: what is missing or impossible, what changed since the last
    approval, or the note its restaurant has to answer; on an approved one, that its allergens were
    never chosen. What is in it is on its own page, behind
    «الوصفة». $review: App\Data\Nutrition\RecipeReview; $client: its restaurant, or null.
--}}
@php
    use App\Services\Nutrition\RecipeDiff;

    $product = $getRecord();
    $blocker = $review->status->needsReview() ? $review->blocker() : null;
    // "300 غ" never breaks between the number and its unit.
    $kept = fn (string $text): string => (string) preg_replace('/(?<=\d) (?=\S)/u', "\u{A0}", $text);
@endphp
<div class="ns-reviews-meal">
    <p class="font-bold text-gray-950 dark:text-white">
        {{ $product->name }}
        <span class="ms-1 whitespace-nowrap text-sm font-semibold text-primary-700 dark:text-primary-300">{{ $review->size() }}</span>
    </p>
    @if ($client)
        <p class="text-sm leading-6 text-gray-600 dark:text-gray-400">{{ $client }}</p>
    @endif
    @if ($blocker)
        <p class="text-sm font-semibold leading-6 text-danger-700 dark:text-danger-400">{{ $kept($blocker) }}</p>
    @elseif ($review->status === \App\Enums\NutritionApprovalStatus::Approved && $review->lacksAllergens())
        <p class="text-sm font-semibold leading-6 text-warning-700 dark:text-warning-400">مسبّبات الحساسية مو محدّدة</p>
    @elseif ($review->note !== null)
        <p class="text-sm leading-6 text-gray-600 dark:text-gray-400">عند المطعم. الملاحظة: {{ mb_strimwidth($review->note, 0, 120, '…') }}</p>
    @endif
    @if ($review->status === \App\Enums\NutritionApprovalStatus::Changed)
        <p class="text-sm font-semibold leading-6 text-warning-700 dark:text-warning-400">
            {{ $review->changes === [] ? 'تغيّرت الوصفة بعد الاعتماد' : $kept('تغيّرت: '.RecipeDiff::text($review->changes, 3)) }}
        </p>
    @endif
</div>
