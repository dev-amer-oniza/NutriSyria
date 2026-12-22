<?php

namespace App\Http\Controllers\Site\Account;

use App\Http\Controllers\Controller;
use App\Services\Daily\DailyLog;
use App\Services\Daily\ProgressView;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** "تقدّمي": a week against the needs of its days (?date= any day of it), and the weighings. */
class ProgressController extends Controller
{
    public function __invoke(Request $request, ProgressView $view): View
    {
        return view('site.pages.account.progress', $view->for($request->user(), DailyLog::dateOf($request->query('date'))));
    }
}
