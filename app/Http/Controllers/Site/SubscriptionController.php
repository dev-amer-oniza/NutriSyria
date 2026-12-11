<?php

namespace App\Http\Controllers\Site;

use App\Exceptions\SubscriptionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Calculator\ReceiptRequest;
use App\Services\Calculator\CalculatorSubscriptions;
use App\Services\Calculator\PaymentSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** "اشتراك الحاسبة": how to pay on Sham Cash, and the receipt upload (CalculatorSubscriptions). */
class SubscriptionController extends Controller
{
    public function show(Request $request, CalculatorSubscriptions $subscriptions, PaymentSettings $payment): View
    {
        return view('site.pages.subscribe', [
            'state' => $subscriptions->state($request->user()),
            'payment' => $payment->get(),
        ]);
    }

    public function store(ReceiptRequest $request, CalculatorSubscriptions $subscriptions): RedirectResponse
    {
        try {
            $subscriptions->submit($request->user(), $request->file('receipt'));
        } catch (SubscriptionRefused $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('site.calculator.subscribe')
            ->with('status', 'وصلنا إيصالك. منفعّلك خلال دقائق، وبيوصلك إشعار.');
    }
}
