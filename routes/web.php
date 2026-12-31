<?php

use App\Http\Controllers\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Admin\ClosedDateController;
use App\Http\Controllers\Admin\ExpenseCategoryController;
use App\Http\Controllers\Admin\ExpenseController;
use App\Http\Controllers\Admin\GalleryController;
use App\Http\Controllers\Admin\GroundController;
use App\Http\Controllers\Admin\IncomeCategoryController;
use App\Http\Controllers\Admin\IncomeController;
use App\Http\Controllers\Admin\ManageSportsController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\SlotController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// ============ PUBLIC ROUTES ============

// 🛠️ Terminal chara hosting er jonno: ekta secret link khulle cache rebuild hoy (site fast thake).
// .env e DEPLOY_TOKEN=<lomba random string> dile-i chalu, na dile route ta 404. Kaj shesh hole token muche dao.
Route::get('/_deploy/{token}', function (string $token) {
    $secret = (string) config('app.deploy_token');
    abort_if($secret === '' || ! hash_equals($secret, $token), 404);

    $out = [];
    foreach (['optimize:clear', 'optimize', 'view:cache'] as $cmd) {
        \Illuminate\Support\Facades\Artisan::call($cmd);
        $out[] = $cmd . ' OK';
    }
    if (function_exists('opcache_reset')) {
        @opcache_reset();
        $out[] = 'opcache reset';
    }

    return response(implode("\n", $out), 200, ['Content-Type' => 'text/plain']);
})->middleware('throttle:5,1,deploy');

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::post('/visit', [HomeController::class, 'visit'])->middleware('throttle:30,1,visit')->name('visit');   // visitor counter

// 🔍 SEO / brand: Google er jonno logo icon, robots, sitemap
Route::get('/brand/icon/{name}.png', [\App\Http\Controllers\BrandController::class, 'icon'])->whereIn('name', array_map('strval', array_keys(\App\Services\BrandIcons::FILES)))->name('brand.icon');
// browser / phone nije theke ei duita link khoje: client er ekhonkar logo
Route::get('/favicon.ico', [\App\Http\Controllers\BrandController::class, 'icon'])->defaults('name', '48');
Route::get('/apple-touch-icon.png', [\App\Http\Controllers\BrandController::class, 'icon'])->defaults('name', 'apple');
Route::get('/robots.txt', [\App\Http\Controllers\BrandController::class, 'robots']);
Route::get('/sitemap.xml', [\App\Http\Controllers\BrandController::class, 'sitemap']);

Route::get('/gallery', [\App\Http\Controllers\HomeController::class, 'gallery'])->name('gallery');
Route::get('/about', fn () => Inertia::render('About'))->name('about');
Route::get('/contact', fn () => Inertia::render('Contact'))->name('contact');

// ✅ EXISTING route e shudhu ->middleware(...) add kora hoyeche (slot hold check)
Route::post('/booking/quick', [AdminBookingController::class, 'store'])
    ->middleware(['throttle:8,1,book', \App\Http\Middleware\EnsureSlotHold::class])   // fake booking spam atkay
    ->name('booking.quick');

// 💳 bKash / Nagad automatic payment
Route::post('/pay/start', [\App\Http\Controllers\OnlinePaymentController::class, 'start'])->middleware('throttle:8,1,pay')->name('pay.start');
// Client er subscription payment: gateway theke fire ashe (main site e)
Route::get('/billing/{gateway}/callback/{token}', [\App\Http\Controllers\Admin\PlanController::class, 'callback'])
    ->where('gateway', 'bkash|nagad')->middleware('throttle:30,1,billcb')->name('billing.callback');
Route::get('/pay/{gateway}/callback/{token}', [\App\Http\Controllers\OnlinePaymentController::class, 'callback'])
    ->where('gateway', 'bkash|nagad')->middleware('throttle:30,1,paycb')->name('pay.callback');

// ✅ NOTUN — slot hold / release
Route::post('/slots/hold', [HomeController::class, 'holdSlots'])->name('slots.hold')->middleware('throttle:60,1,hold');
Route::post('/slots/release', [HomeController::class, 'releaseSlots'])->name('slots.release')->middleware('throttle:60,1,release');

// 🧾 Booking voucher (print / PDF) — halka server-rendered page, Vue lage na
Route::get('/voucher/{code}', [\App\Http\Controllers\VoucherController::class, 'show'])
    ->where('code', 'BK-[A-Za-z0-9]{10}')
    ->middleware('throttle:30,1,voucher')
    ->name('voucher.show');

// ============ DASHBOARD (Breeze Default) ============
// URL: /dashboard → resources/js/Pages/Dashboard.vue
// Login-এর পরে admin এখানে redirect হবে

Route::get('/dashboard', [DashboardController::class, 'index'])
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

// ============ ADMIN ROUTES ============
// Prefix: /admin, Name prefix: admin.

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'admin'])
    ->group(function () {
        // /admin/dashboard → optional (তোমার custom Admin Dashboard সহ sidebar)
        Route::get('/dashboard', fn () => Inertia::render('Admin/Dashboard'))
            ->name('dashboard');

        // Slots
        // 🔑 Nijer password change (admin + manager)
        Route::get('/account', [\App\Http\Controllers\Admin\AccountController::class, 'edit'])->name('account.edit');
        Route::put('/account/profile', [\App\Http\Controllers\Admin\AccountController::class, 'updateProfile'])->middleware('throttle:10,1,profile')->name('account.profile.update');
        Route::post('/account/avatar', [\App\Http\Controllers\Admin\AccountController::class, 'updateAvatar'])->middleware('throttle:10,1,avatar')->name('account.avatar.update');
        Route::delete('/account/avatar', [\App\Http\Controllers\Admin\AccountController::class, 'removeAvatar'])->name('account.avatar.destroy');
        Route::put('/account/password', [\App\Http\Controllers\Admin\AccountController::class, 'update'])
            ->middleware('throttle:6,1,password')->name('account.password.update');

        // Client er nijer subscription (shudhu admin; meyad shesh holeo khole)
        Route::get('/plan', [\App\Http\Controllers\Admin\PlanController::class, 'index'])->name('plan.index');
        Route::post('/plan/pay', [\App\Http\Controllers\Admin\PlanController::class, 'pay'])->middleware('throttle:10,1,planpay')->name('plan.pay');
        Route::post('/plan/online', [\App\Http\Controllers\Admin\PlanController::class, 'online'])->middleware('throttle:8,1,planonline')->name('plan.online');

        Route::get('/slots', [SlotController::class, 'index'])->name('slots.index');
        Route::post('/slots', [SlotController::class, 'store'])->name('slots.store');
        Route::patch('/slots/{slot}', [SlotController::class, 'update'])->name('slots.update');
        Route::delete('/slots/{slot}', [SlotController::class, 'destroy'])->name('slots.destroy');
        Route::delete('/slots/{slot}/permanent-delete', [SlotController::class, 'permanentDelete'])
            ->name('slots.permanent-delete');

            Route::post('/slots/bulk-status', [\App\Http\Controllers\Admin\SlotController::class, 'bulkStatus'])->name('slots.bulk-status');

        // 🔔 Push notification (admin phone / laptop e notun booking alert)
        Route::post('/push/subscribe', [\App\Http\Controllers\Admin\PushController::class, 'subscribe'])->name('push.subscribe');
        Route::post('/push/unsubscribe', [\App\Http\Controllers\Admin\PushController::class, 'unsubscribe'])->name('push.unsubscribe');
        Route::post('/push/test', [\App\Http\Controllers\Admin\PushController::class, 'test'])->middleware('throttle:6,1,push')->name('push.test');

        // Bookings
        Route::get('/bookings', [AdminBookingController::class, 'index'])->name('bookings.index');

        // ✅ NEW — Sidebar badge er jonno pending booking count (multi-hour booking = 1)
        Route::get('/bookings/pending-count', fn () => response()->json([
            'pending' => \App\Services\BookingPushService::pendingCount(),
            'dues'    => \App\Support\Tenancy::can('dues') ? \App\Http\Controllers\Admin\DueController::personCount() : 0,
        ]))
            ->name('bookings.pending-count');

        Route::patch('/bookings/{booking}/status', [AdminBookingController::class, 'updateStatus'])
            ->name('bookings.status');

//Admin Booking Slot
Route::get('/book-slot', [\App\Http\Controllers\Admin\BookingController::class, 'create'])->name('book-slot.create');
Route::post('/book-slot', [\App\Http\Controllers\Admin\BookingController::class, 'storeManual'])->name('book-slot.store');
Route::get('/book-slot/check', [\App\Http\Controllers\Admin\BookingController::class, 'checkDays'])->middleware('throttle:60,1,check')->name('book-slot.check');

        // Income
Route::get('income', [IncomeController::class, 'index'])->name('income.index');
Route::post('income', [IncomeController::class, 'store'])->name('income.store');
Route::put('income/{income}', [IncomeController::class, 'update'])->name('income.update');
Route::delete('income/{income}', [IncomeController::class, 'destroy'])->name('income.destroy');

Route::post('income/categories', [IncomeCategoryController::class, 'store'])->name('income.categories.store');
Route::put('income/categories/{category}', [IncomeCategoryController::class, 'update'])->name('income.categories.update');
Route::delete('income/categories/{category}', [IncomeCategoryController::class, 'destroy'])->name('income.categories.destroy');

//Ground Routes
Route::resource('grounds', GroundController::class)->only(['index', 'store', 'update', 'destroy']);

        // ✅ NEW — Users (admin.users.index / store / update / destroy)
        Route::resource('users', UserController::class)->except(['create', 'show', 'edit']);

        //Gallery

            Route::get('/gallery', [GalleryController::class, 'index'])->name('gallery.index');
    Route::post('/gallery', [GalleryController::class, 'store'])->name('gallery.store');
    Route::put('/gallery/{gallery}', [GalleryController::class, 'update'])->name('gallery.update');
    Route::delete('/gallery/{gallery}', [GalleryController::class, 'destroy'])->name('gallery.destroy');

    
        // Closed Dates
        Route::get('/closed-dates', [ClosedDateController::class, 'index'])->name('closed-dates.index');
        Route::post('/closed-dates', [ClosedDateController::class, 'store'])->name('closed-dates.store');
        Route::delete('/closed-dates/{closedDate}', [ClosedDateController::class, 'destroy'])
            ->name('closed-dates.destroy');



// Expenses
    Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
    Route::put('/expenses/{expense}', [ExpenseController::class, 'update'])->name('expenses.update');
    Route::delete('/expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');

    // Expense Categories
    Route::post('/expenses/categories', [ExpenseCategoryController::class, 'store'])->name('expenses.categories.store');
    Route::put('/expenses/categories/{category}', [ExpenseCategoryController::class, 'update'])->name('expenses.categories.update');
    Route::delete('/expenses/categories/{category}', [ExpenseCategoryController::class, 'destroy'])->name('expenses.categories.destroy');



//Staff
Route::resource('staff', StaffController::class)->except(['create', 'show', 'edit']);

        // 🥤 Shop (paani / cold drinks bikri)
        Route::controller(\App\Http\Controllers\Admin\ShopController::class)->prefix('shop')->name('shop.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/sell', 'sell')->name('sell');
            Route::post('/collect', 'collect')->name('collect');
            Route::delete('/sales/{sale}', 'destroySale')->name('sales.destroy');
            Route::put('/sales/{sale}', 'updateSale')->name('sales.update'); // admin only
            Route::post('/products', 'store')->name('products.store');
            Route::put('/products/{product}', 'update')->name('products.update');
            Route::delete('/products/{product}', 'destroy')->name('products.destroy');
            Route::post('/purchase', 'purchase')->name('purchase');
        });

        // Due (baki taka — confirmed booking)
        Route::get('/dues', [\App\Http\Controllers\Admin\DueController::class, 'index'])->name('dues.index');
        Route::post('/dues/{booking}/collect', [\App\Http\Controllers\Admin\DueController::class, 'collect'])->name('dues.collect');
        Route::put('/dues/{booking}/payment', [\App\Http\Controllers\Admin\DueController::class, 'adjust'])->name('dues.adjust'); // admin only

        // Reports (print-friendly, backend pagination)
        Route::get('/reports', [\App\Http\Controllers\Admin\ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/{type}', [\App\Http\Controllers\Admin\ReportController::class, 'show'])
            ->where('type', 'bookings|income|expenses|daily|monthly|grounds|staff|shop|customers|dues|discounts')->name('reports.show');

        // Settings
        Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
        Route::post('/settings', [SettingController::class, 'update'])->name('settings.update');
        Route::put('/payment-gateways/{gateway}', [\App\Http\Controllers\Admin\PaymentGatewayController::class, 'update'])->name('payment-gateways.update'); // admin only

        // 🏷️ Offers (admin only)
        Route::get('/offers', [\App\Http\Controllers\Admin\OfferController::class, 'index'])->name('offers.index');
        Route::post('/offers', [\App\Http\Controllers\Admin\OfferController::class, 'store'])->name('offers.store');
        Route::put('/offers/{offer}', [\App\Http\Controllers\Admin\OfferController::class, 'update'])->name('offers.update');
        Route::patch('/offers/{offer}/toggle', [\App\Http\Controllers\Admin\OfferController::class, 'toggle'])->name('offers.toggle');
        Route::delete('/offers/{offer}', [\App\Http\Controllers\Admin\OfferController::class, 'destroy'])->name('offers.destroy');

        // 👥 Customers + offer SMS (admin only)
        Route::get('/customers', [\App\Http\Controllers\Admin\CustomerController::class, 'index'])->name('customers.index');
        Route::post('/customers/sms', [\App\Http\Controllers\Admin\CustomerController::class, 'sms'])->middleware('throttle:120,1,sms')->name('customers.sms');

        // SMS (booking confirm hole customer ke)
        Route::get('/sms', [\App\Http\Controllers\Admin\SmsController::class, 'index'])->name('sms.index');
        Route::post('/sms', [\App\Http\Controllers\Admin\SmsController::class, 'update'])->name('sms.update');
        Route::post('/sms/toggle', [\App\Http\Controllers\Admin\SmsController::class, 'toggle'])->name('sms.toggle');
        Route::post('/sms/test',[\App\Http\Controllers\Admin\SmsController::class, 'test'])->name('sms.test');


         Route::get('manage-sports', [ManageSportsController::class, 'index'])->name('manage-sports.index');
    Route::post('manage-sports', [ManageSportsController::class, 'store'])->name('manage-sports.store');
    Route::put('manage-sports/{manageSport}', [ManageSportsController::class, 'update'])->name('manage-sports.update');
    Route::delete('manage-sports/{manageSport}', [ManageSportsController::class, 'destroy'])->name('manage-sports.destroy');
    });
Route::get('/slots', [HomeController::class, 'slots'])->name('slots.byDate');
require __DIR__.'/auth.php';