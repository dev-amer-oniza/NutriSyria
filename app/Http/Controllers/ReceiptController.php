<?php

namespace App\Http\Controllers;

use App\Models\CalculatorSubscription;
use App\Services\Calculator\CalculatorSubscriptions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A calculator receipt, for the admin's review only (CalculatorSubscriptionPolicy::viewReceipt).
 * The file sits on the private disk; anyone else, or a removed file, gets 404.
 */
class ReceiptController extends Controller
{
    public function show(Request $request, CalculatorSubscription $subscription, CalculatorSubscriptions $subscriptions): StreamedResponse
    {
        abort_unless($request->user()?->can('viewReceipt', $subscription), 404);
        $disk = Storage::disk($subscriptions->disk());
        abort_unless($disk->exists((string) $subscription->receipt_path), 404);

        return $disk->response((string) $subscription->receipt_path, null, [
            'Content-Type' => (string) $subscription->receipt_mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
