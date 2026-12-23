<?php

use App\Http\Controllers\BrandQrController;
use App\Http\Controllers\FoodExportController;
use App\Http\Controllers\Site\Account\ConsultationController;
use App\Http\Controllers\Site\Account\CriteriaController;
use App\Http\Controllers\Site\Account\DailyController;
use App\Http\Controllers\Site\Account\FoodController;
use App\Http\Controllers\Site\Account\NotificationController;
use App\Http\Controllers\Site\Account\OnboardingController;
use App\Http\Controllers\Site\Account\ProfileController;
use App\Http\Controllers\Site\Account\ProgressController;
use App\Http\Controllers\Site\Auth\EmailVerificationController;
use App\Http\Controllers\Site\Auth\GoogleAuthController;
use App\Http\Controllers\Site\Auth\LoginController;
use App\Http\Controllers\Site\Auth\PasswordResetController;
use App\Http\Controllers\Site\Auth\RegisterController;
use App\Http\Controllers\Site\GoalsController;
use App\Http\Controllers\Site\HomeController;
use App\Http\Controllers\Site\KitchenController;
use App\Http\Controllers\Site\MealController;
use App\Http\Controllers\Site\MethodController;
use App\Http\Controllers\Site\NutritionistController;
use App\Http\Controllers\Site\PartnersController;
use App\Http\Controllers\Site\RestaurantController;
use App\Http\Controllers\Site\SourcesController;
use App\Http\Requests\Profile\ActivityPartRequest;
use App\Http\Requests\Profile\BodyPartRequest;
use Illuminate\Support\Facades\Route;

/*
| Public site. Pages that are not built yet share one placeholder view
| until they get their own controller.
*/
Route::get('/', HomeController::class)->name('home');

Route::name('site.')->group(function () {
    $soon = [
        'contact' => ['/contact', 'تواصل معنا'],
        'privacy' => ['/privacy', 'سياسة الخصوصية'],
    ];

    foreach ($soon as $name => [$uri, $title]) {
        Route::view($uri, 'site.pages.soon', ['title' => $title])->name($name);
    }

    // "About us": the idea, the team and where the project was presented.
    Route::view('/about', 'site.pages.about')->name('about');

    // "Health goals": what each goal changes in our calculations (HealthGoalGuide).
    Route::get('/goals', GoalsController::class)->name('goals');

    // "Sources": where the food numbers come from, and the rules that are ours.
    Route::get('/sources', SourcesController::class)->name('sources');

    // "How we verify": sources, calculation, review, levels and limits (DataCoverage).
    Route::get('/method', MethodController::class)->name('method');

    // "For restaurants": why and how a restaurant joins.
    Route::get('/for-restaurants', PartnersController::class)->name('partners');

    // The restaurants (active brands), each with its details and menu (RestaurantDirectory).
    // The platform's own dishes (المطبخ السوري).
    Route::get('/syrian-kitchen', KitchenController::class)->name('kitchen');

    Route::get('/restaurants', [RestaurantController::class, 'index'])->name('brands');
    // By id or by its English name (RestaurantSlug); the id address sends on to the name one.
    Route::get('/restaurants/{restaurant}', [RestaurantController::class, 'show'])->where('restaurant', '[a-z0-9-]+')->name('brands.show');
    // The address a restaurant's QR code holds (BrandQr): it sends the scanner on to the page,
    // so printed codes outlive any change to the page's own address.
    Route::get('/r/{restaurant}', [BrandQrController::class, 'scan'])->whereNumber('restaurant')->name('brands.qr');

    // The approved meals, each judged for the signed-in person (MealFitService).
    Route::get('/meals', [MealController::class, 'index'])->name('meals');
    Route::get('/meals/{meal}', [MealController::class, 'show'])->whereNumber('meal')->name('meals.show');

    // The nutritionist directory (only listed profiles: NutritionistProfile::isListed).
    Route::get('/nutritionists', [NutritionistController::class, 'index'])->name('nutritionists');
    Route::get('/nutritionists/{profile}', [NutritionistController::class, 'show'])->whereNumber('profile')->name('nutritionists.show');

    /*
    | Accounts. Form posts are rate limited per visitor (AppServiceProvider); sign-in also
    | locks one email after 5 wrong passwords (LoginRequest), and each code allows 5 tries.
    */
    Route::middleware('guest')->group(function () {
        Route::get('/register', [RegisterController::class, 'create'])->name('register');
        Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:auth-forms');

        Route::get('/login', [LoginController::class, 'create'])->name('login');
        Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:auth-forms');

        Route::get('/verify-email', [EmailVerificationController::class, 'show'])->name('verify');
        Route::post('/verify-email', [EmailVerificationController::class, 'store'])->middleware('throttle:auth-forms');
        Route::post('/verify-email/resend', [EmailVerificationController::class, 'resend'])
            ->middleware('throttle:auth-codes')->name('verify.resend');

        Route::get('/forgot-password', [PasswordResetController::class, 'create'])->name('password.request');
        Route::post('/forgot-password', [PasswordResetController::class, 'sendCode'])->middleware('throttle:auth-codes');
        Route::get('/reset-password', [PasswordResetController::class, 'edit'])->name('password.reset');
        Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:auth-forms');

        // "Continue with Google" (GoogleAuthService); a new brand owner or nutritionist
        // gives a WhatsApp number on one extra page.
        Route::get('/auth/google/redirect', [GoogleAuthController::class, 'redirect'])
            ->middleware('throttle:auth-forms')->name('google.redirect');
        Route::get('/auth/google/callback', [GoogleAuthController::class, 'callback'])
            ->middleware('throttle:auth-forms')->name('google.callback');
    });

    Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

    /*
    | The signed-in person's profile: the three-step set-up, the daily needs it gives, and
    | "my criteria" (config/nutrition_criteria.php, App\Services\Nutrition\Criteria).
    */
    Route::middleware('auth')->group(function () {
        Route::get('/onboarding/done', [OnboardingController::class, 'done'])->name('onboarding.done');
        Route::get('/account/criteria', CriteriaController::class)->name('criteria');

        // "يومي": what the person ate today and what is left (DailyLog), "أكلتها" from a meal's page,
        // and a dish they could not find, sent to the team (FoodRequests).
        Route::get('/account/daily', [DailyController::class, 'show'])->name('daily');
        Route::get('/account/progress', ProgressController::class)->name('progress');
        Route::get('/account/food', [FoodController::class, 'index'])->name('food');
        Route::get('/account/food/{meal}', [FoodController::class, 'meal'])->whereNumber('meal')->name('food.meal');
        Route::post('/meals/{meal}/eaten', [DailyController::class, 'store'])->whereNumber('meal')
            ->middleware('throttle:daily')->name('daily.store');
        Route::get('/account/daily/search', [DailyController::class, 'search'])->middleware('throttle:120,1')->name('daily.search');
        Route::get('/account/daily/{day}/add', [DailyController::class, 'add'])->where('day', '\d{4}-\d{2}-\d{2}')->name('daily.add');
        Route::middleware('throttle:daily')->whereNumber('entry')->group(function () {
            Route::patch('/account/daily/{entry}', [DailyController::class, 'update'])->name('daily.update');
            Route::delete('/account/daily/{entry}', [DailyController::class, 'destroy'])->name('daily.destroy');
            Route::post('/account/daily/{entry}/restore', [DailyController::class, 'restore'])->name('daily.restore');
        });
        Route::post('/account/daily/weight', [DailyController::class, 'weigh'])
            ->middleware('throttle:daily')->name('daily.weight');
        Route::post('/account/daily/goal-weight', [DailyController::class, 'goalWeight'])
            ->middleware(['throttle:daily', 'profile.unlocked'])->name('daily.goal-weight');
        Route::post('/account/daily/request', [DailyController::class, 'requestFood'])
            ->middleware('throttle:auth-forms')->name('daily.request');

        // Everything that changes the profile or criteria is locked while a nutritionist is linked.
        Route::middleware('profile.unlocked')->group(function () {
            Route::get('/onboarding/{step}', [OnboardingController::class, 'show'])->name('onboarding.show');
            Route::post('/onboarding/body', [OnboardingController::class, 'storeBody'])->name('onboarding.body');
            Route::post('/onboarding/activity', [OnboardingController::class, 'storeActivity'])->name('onboarding.activity');
            Route::post('/onboarding/health', [OnboardingController::class, 'storeHealth'])->name('onboarding.health');

            Route::delete('/account/health', [ProfileController::class, 'destroyHealth'])->name('health.destroy');
        });

        // "ملفي" (ProfileView): a question at a time, each change with its "تراجع" (ProfileUndo).
        Route::get('/account/profile', [ProfileController::class, 'show'])->name('profile');
        Route::middleware(['profile.unlocked', 'throttle:daily'])->group(function () {
            Route::post('/account/profile/body/{part}', [ProfileController::class, 'body'])->whereIn('part', array_keys(BodyPartRequest::PARTS))->name('profile.body');
            Route::post('/account/profile/activity/{part}', [ProfileController::class, 'activity'])->whereIn('part', array_keys(ActivityPartRequest::PARTS))->name('profile.activity');
            Route::post('/account/profile/weight', [ProfileController::class, 'weight'])->name('profile.weight');
            Route::post('/account/profile/goal', [ProfileController::class, 'goal'])->name('profile.goal');
            Route::post('/account/profile/allergies', [ProfileController::class, 'allergies'])->name('profile.allergies');
            Route::post('/account/profile/undo', [ProfileController::class, 'undo'])->name('profile.undo');
        });

        // The bell (SiteNotifications): polled by the header, a notice opens its page.
        Route::get('/account/notifications', [NotificationController::class, 'index'])->name('notifications');
        Route::get('/account/notifications/{notification}', [NotificationController::class, 'open'])
            ->whereUuid('notification')->name('notifications.open');
        Route::post('/account/notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read');
        Route::delete('/account/notifications/{notification}', [NotificationController::class, 'destroy'])
            ->whereUuid('notification')->name('notifications.destroy');
        Route::delete('/account/notifications', [NotificationController::class, 'clear'])->name('notifications.clear');

        // Booking a nutritionist (ConsultationService): one request or link at a time.
        Route::get('/nutritionists/{profile}/request', [ConsultationController::class, 'create'])
            ->whereNumber('profile')->name('consultations.create');
        Route::post('/nutritionists/{profile}/request', [ConsultationController::class, 'store'])
            ->whereNumber('profile')->middleware('throttle:auth-forms');
        Route::get('/account/nutritionist', [ConsultationController::class, 'show'])->name('my-nutritionist');
        Route::post('/account/consultations/{consultation}/cancel', [ConsultationController::class, 'cancel'])
            ->whereNumber('consultation')->name('consultations.cancel');
        Route::post('/account/consultations/{consultation}/end', [ConsultationController::class, 'end'])
            ->whereNumber('consultation')->name('consultations.end');
    });
});

// A restaurant's QR code and its printable card, for whoever runs it (BrandPolicy::qr; 404 otherwise).
Route::middleware(['web', 'auth'])->whereNumber('brand')->group(function () {
    Route::get('/admin-files/brands/{brand}/qr.svg', [BrandQrController::class, 'download'])->name('brands.qr.svg');
    Route::get('/admin-files/brands/{brand}/qr-card', [BrandQrController::class, 'card'])->name('brands.qr.card');
});

// Every food with its source, form, portions and nutrients, as an Excel file (FoodPolicy::export; 404 otherwise).
Route::get('/admin-files/foods.xlsx', FoodExportController::class)->middleware(['web', 'auth'])->name('foods.export');

Route::get('/admin/import-templates/{type}', function (string $type) {
    $templates = [
        'records' => ['food_id', 'food_name_ar', 'food_name_en', 'category_path', 'food_form_code', 'data_source_code', 'external_ref', 'notes'],
        'nutrient_values' => ['data_source_code', 'external_ref', 'nutrient_code', 'amount_per_100g', 'unit', 'value_qualifier', 'method', 'confidence_level', 'sample_count', 'min_amount', 'max_amount', 'notes'],
        'portions' => ['data_source_code', 'external_ref', 'measure_unit_label', 'amount', 'gram_weight', 'description', 'basis'],
    ];

    abort_unless(isset($templates[$type]), 404);

    $csv = "\xEF\xBB\xBF".implode(',', $templates[$type])."\r\n";

    return response($csv, 200, [
        'Content-Type' => 'text/csv; charset=UTF-8',
        'Content-Disposition' => "attachment; filename={$type}.csv",
    ]);
})->middleware('web')->name('import.template');
