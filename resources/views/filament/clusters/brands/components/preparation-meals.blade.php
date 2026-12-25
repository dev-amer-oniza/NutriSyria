{{--
    Where a preparation is used, for its restaurant: what is on the menu with it, and what waits for
    approval after a change. $menu, $waiting: names; $nutritionist: ?string; $approver: bool.
--}}
@php
    use App\Support\ArabicCount;
@endphp
<div class="flex flex-col gap-2 text-sm leading-7">
    @if ($waiting !== [])
        <p role="status" class="rounded-xl bg-warning-50 px-4 py-3 text-warning-800 dark:bg-warning-400/10 dark:text-warning-200">
            <b>{{ ArabicCount::names($waiting) }}</b>:
            {{ $nutritionist ? "عند أخصائي التغذية: {$nutritionist}." : 'عند مراجع الوصفات.' }} {{ count($waiting) === 1 ? 'بتطلع' : 'بيطلعوا' }} بالمنيو بعد الاعتماد.</p>
    @endif
    @if ($menu !== [])
        <p class="rounded-xl bg-gray-100 px-4 py-3 text-gray-800 dark:bg-white/5 dark:text-gray-200">
            مستعمل {{ count($menu) > 2 ? 'بـ' : 'ب' }}{{ ArabicCount::meals(count($menu)) }} بالمنيو: <b>{{ ArabicCount::names($menu) }}</b>.
            {{ $approver ? 'إذا عدّلته إنت، بتنحسب من جديد وبتضل معتمدة.' : 'إذا غيّرت المكوّنات أو الوزن، '.(count($menu) === 1 ? 'منسألك قبل ما تنشال من المنيو.' : 'منسألك قبل ما ينشالوا من المنيو.') }}</p>
    @endif
    @if ($menu === [] && $waiting === [])
        <p class="rounded-xl bg-gray-100 px-4 py-3 text-gray-800 dark:bg-white/5 dark:text-gray-200">مو مستعمل بأي وجبة بالمنيو هلّق. بتختاره بوصفة المنتج متل أي مكوّن.</p>
    @endif
</div>
