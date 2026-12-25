{{--
    Over the approvals table when it is opened on one preparation's meals (the owner's decision 9a):
    what changed in it, and one press for them all. $preparation; $changes: ?string; $ready: how many
    of the rows shown can be approved; $all: whether nothing else of it waits; $done: they are all approved; $url: its own page.
--}}
<div class="flex flex-wrap items-center gap-x-4 gap-y-3 m-3 rounded-xl bg-warning-50 px-4 py-3 text-sm leading-7 text-warning-900 dark:bg-warning-400/10 dark:text-warning-100" role="status">
    <p class="min-w-0 flex-1 basis-64">
        <b>الوجبات اللي فيها «{{ $preparation->name }}».</b>
        @if ($changes)
            تغيّر: {{ $changes }}.
        @endif
        @if ($ready === 0)
            {{ $done ? 'كلها معتمدة.' : 'ما في شي منها جاهز للاعتماد هلّق.' }}
        @endif
    </p>
    <div class="flex flex-wrap items-center gap-2">
        @if ($ready > 0)
            <x-filament::button wire:click="approveShown" wire:loading.attr="disabled" wire:target="approveShown" icon="heroicon-o-check-badge">
                {{ $all ? 'اعتمد الكل' : 'اعتمد الجاهزة' }} ({{ $ready }})</x-filament::button>
        @endif
        <x-filament::button tag="a" color="gray" :href="$url">افتح التحضير</x-filament::button>
        <x-filament::button color="gray" wire:click="showAllMeals">اعرض كل الوجبات</x-filament::button>
    </div>
</div>
