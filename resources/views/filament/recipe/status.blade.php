{{-- Where a recipe stands, in one line. $tone: success, warning, danger or gray; $title; $text. --}}
<p role="status" @class([
    'rounded-xl px-4 py-3 text-sm leading-7',
    'bg-success-50 text-success-800 dark:bg-success-400/10 dark:text-success-200' => $tone === 'success',
    'bg-warning-50 text-warning-800 dark:bg-warning-400/10 dark:text-warning-200' => $tone === 'warning',
    'bg-danger-50 text-danger-800 dark:bg-danger-400/10 dark:text-danger-200' => $tone === 'danger',
    'bg-gray-100 text-gray-800 dark:bg-white/5 dark:text-gray-200' => $tone === 'gray',
])><b>{{ $title }}</b> {{ $text }}</p>
