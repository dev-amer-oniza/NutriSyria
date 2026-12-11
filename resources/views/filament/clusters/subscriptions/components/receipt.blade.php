{{-- A receipt in the admin's modal: the picture itself, or a link for a PDF (private file, ReceiptController). --}}
@php($url = $subscription->receipt_path ? route('receipts.show', $subscription) : null)
<div class="space-y-3">
    @if (! $url)
        <p class="text-sm text-gray-500">انحذف ملف هالإيصال (مضى عليه أكتر من سنة).</p>
    @elseif ($subscription->isPdf())
        <iframe src="{{ $url }}" title="الإيصال" class="h-[60vh] w-full rounded-lg border border-gray-200 dark:border-white/10"></iframe>
        <a href="{{ $url }}" target="_blank" rel="noopener" class="text-sm text-primary-600 underline dark:text-primary-400">افتح الـPDF بصفحة لحالها</a>
    @else
        <a href="{{ $url }}" target="_blank" rel="noopener">
            <img src="{{ $url }}" alt="إيصال الدفع" class="mx-auto max-h-[60vh] rounded-lg border border-gray-200 dark:border-white/10">
        </a>
    @endif
    <p class="text-sm text-gray-600 dark:text-gray-300">وصل {{ $subscription->created_at?->locale('ar')->diffForHumans() }} من {{ $subscription->user->email }}</p>
</div>
