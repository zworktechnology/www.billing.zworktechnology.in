<?php

use App\Http\Controllers\Account\ActivityController;
use App\Http\Controllers\Account\AvatarController;
use App\Http\Controllers\Account\ContactController;
use App\Http\Controllers\Account\PasswordController;
use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\SecurityController;
use App\Http\Controllers\Account\SessionController;
use App\Http\Controllers\Account\TwoFactorController;
use App\Http\Controllers\Admin\AccessController;
use App\Http\Controllers\Admin\ApplicationLogController;
use App\Http\Controllers\Admin\BranchController;
use App\Http\Controllers\Admin\FinancialYearController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\WhatsAppLogController;
use App\Http\Controllers\Auth\ActivationController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Banking\BankAccountController;
use App\Http\Controllers\Banking\BankEntryController;
use App\Http\Controllers\Billing\DomainController;
use App\Http\Controllers\Billing\NonTaxInvoiceController;
use App\Http\Controllers\Billing\ProformaController;
use App\Http\Controllers\Billing\ReceiptController;
use App\Http\Controllers\Billing\TaxInvoiceController;
use App\Http\Controllers\BranchSwitchController;
use App\Http\Controllers\Expenses\ExpenseCategoryController;
use App\Http\Controllers\Expenses\ExpenseController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Parties\CustomerController;
use App\Http\Controllers\Parties\VendorController;
use App\Http\Controllers\Reports\AgeingController;
use App\Http\Controllers\Reports\GstController;
use App\Http\Controllers\Reports\LedgerController;
use App\Http\Controllers\Reports\PerformanceController;
use App\Http\Middleware\InsideCustomer;
use App\Models\NonTaxInvoice;
use App\Models\Proforma;
use App\Models\TaxInvoice;
use App\Support\GstSheets;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

Route::redirect('/', '/login');

// SECTION: AUTHENTICATION (guests) — password, then a code (WhatsApp, email or authenticator app)
Route::middleware(['guest', 'prevent-back-history'])->group(function () {
    Route::controller(LoginController::class)->group(function () {
        Route::get('/login', 'showLoginForm')->name('login');
        Route::post('/login', 'login')->middleware('throttle:login')->name('login.attempt');

        Route::get('/login/verify', 'showOtpForm')->name('login.otp');
        Route::post('/login/verify', 'verifyOtp')->middleware('throttle:otp')->name('login.otp.verify');
        Route::post('/login/method', 'chooseMethod')->middleware('throttle:otp')->name('login.otp.method');
        Route::post('/login/resend', 'resendOtp')->middleware('throttle:otp')->name('login.otp.resend');
        Route::post('/login/cancel', 'cancel')->name('login.cancel');
    });

    // SECTION: FORGOT PASSWORD — WhatsApp OTP, then new password
    Route::controller(ForgotPasswordController::class)->prefix('forgot-password')->group(function () {
        Route::get('/', 'showRequestForm')->name('password.request');
        Route::post('/', 'sendCode')->middleware('throttle:forgot-password')->name('password.send');

        Route::get('/verify', 'showVerifyForm')->name('password.verify');
        Route::post('/verify', 'verifyCode')->middleware('throttle:otp')->name('password.verify.submit');
        Route::post('/resend', 'resendCode')->middleware('throttle:otp')->name('password.resend');

        Route::get('/reset', 'showResetForm')->name('password.reset');
        Route::post('/reset', 'reset')->middleware('throttle:account-security')->name('password.update');
        Route::post('/cancel', 'cancel')->name('password.cancel');
    });
});

// SECTION: ACCOUNT ACTIVATION — link sent on WhatsApp from the Access module
Route::middleware(['prevent-back-history'])->controller(ActivationController::class)->group(function () {
    Route::get('/activate/{token}', 'show')->middleware('throttle:activation')->name('activation.show');
    Route::post('/activate/{token}', 'store')->middleware('throttle:activation')->name('activation.store');
});

Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

// SECTION: TEMPORARY PASSWORD MUST BE REPLACED
Route::get('/account/set-password', [PasswordController::class, 'showForced'])
    ->middleware(['auth', 'prevent-back-history'])->name('password.force');

// SECTION: PROFILE PICTURES — outside the group below so browsers may cache them
Route::get('/avatars/{user}', [AvatarController::class, 'show'])->middleware(['auth', 'password.current'])->name('avatar');

// SECTION: SIGNED-IN AREA
Route::middleware(['auth', 'password.current', 'prevent-back-history'])->group(function () {
    Route::get('/home', [HomeController::class, 'index'])->name('home');

    // NOTE: MY ACCOUNT
    Route::post('/branch/switch', BranchSwitchController::class)->middleware('throttle:account-security')->name('branch.switch');

    // SECTION: BILLING
    foreach ([Proforma::class => ProformaController::class, TaxInvoice::class => TaxInvoiceController::class, NonTaxInvoice::class => NonTaxInvoiceController::class] as $model => $controller) {
        $module = $model::MODULE;
        $key = Str::singular(str_replace('-', '_', $module)); // looked up in AppServiceProvider
        $pages = fn () => Route::controller($controller)->group(function () use ($key) {
            Route::get('create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get("{{$key}}", 'show')->name('show');
            Route::get("{{$key}}/edit", 'edit')->name('edit');
            Route::put("{{$key}}", 'update')->name('update');
            Route::patch("{{$key}}/cancel", 'cancel')->name('cancel');
            Route::patch("{{$key}}/restore", 'restore')->name('restore');
            Route::delete("{{$key}}", 'destroy')->name('destroy');
        });

        Route::get($module, [$controller, 'index'])->name("{$module}.index");
        Route::get("{$module}/report", [$controller, 'report'])->name("{$module}.report");
        Route::prefix($module)->name("{$module}.")->group($pages);

        // The same pages, inside a customer's page
        Route::prefix('customers/{party}/'.$model::TAB)->name("customers.{$module}.")->middleware(InsideCustomer::class)->group($pages);
    }

    // Payments from customers
    $receipts = fn () => Route::controller(ReceiptController::class)->group(function () {
        Route::get('create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('{receipt}', 'show')->name('show');
        Route::get('{receipt}/edit', 'edit')->name('edit');
        Route::put('{receipt}', 'update')->name('update');
        Route::patch('{receipt}/cancel', 'cancel')->name('cancel');
        Route::delete('{receipt}', 'destroy')->name('destroy');
    });
    Route::get('payment-receipts', [ReceiptController::class, 'index'])->name('payment-receipts.index');
    Route::get('payment-receipts/report', [ReceiptController::class, 'report'])->name('payment-receipts.report');
    Route::prefix('payment-receipts')->name('payment-receipts.')->group($receipts);
    Route::prefix('customers/{party}/payment-receipts')->name('customers.payment-receipts.')->middleware(InsideCustomer::class)->group($receipts);

    // Domains and servers customers renew every year
    Route::get('domains/{domain}/bill', [DomainController::class, 'bill'])->name('domains.bill');
    Route::post('domains/{domain}/billed', [DomainController::class, 'mark'])->name('domains.mark');
    Route::patch('domains/{domain}/billed/{bill}', [DomainController::class, 'paid'])->name('domains.paid');
    Route::delete('domains/{domain}/billed/{bill}', [DomainController::class, 'unmark'])->name('domains.unmark');
    Route::resource('domains', DomainController::class);

    // The tabs of a customer's or vendor's page
    Route::get('customers/{party}/{tab}', [CustomerController::class, 'show'])->whereIn('tab', array_keys(CustomerController::tabs()))->name('customers.tab');
    Route::get('vendors/{party}/{tab}', [VendorController::class, 'show'])->whereIn('tab', array_keys(VendorController::tabs()))->name('vendors.tab');
    Route::resource('customers', CustomerController::class)->parameters(['customers' => 'party']);
    Route::resource('vendors', VendorController::class)->parameters(['vendors' => 'party']);

    // Reports
    Route::get('performance', [PerformanceController::class, 'index'])->name('performance.index');
    Route::get('gst', [GstController::class, 'index'])->name('gst.index');
    Route::get('gst/filing', [GstController::class, 'edit'])->name('gst.filing');
    Route::post('gst/filing', [GstController::class, 'store'])->name('gst.filing.store');
    Route::delete('gst/filing/{filing}', [GstController::class, 'destroy'])->name('gst.filing.destroy');
    Route::get('gst/excel', [GstController::class, 'excel'])->name('gst.excel');
    Route::get('gst/download/{sheet}', [GstController::class, 'download'])->whereIn('sheet', array_keys(GstSheets::ALL))->name('gst.download');
    Route::get('gst/{tab}', [GstController::class, 'index'])->whereIn('tab', array_keys(GstController::TABS))->name('gst.tab');
    Route::get('ledger', [LedgerController::class, 'index'])->name('ledger.index');
    Route::get('ageing', [AgeingController::class, 'index'])->name('ageing.index');

    // Expenses, and the categories they are sorted into
    Route::get('expenses/report', [ExpenseController::class, 'report'])->name('expenses.report');
    Route::get('expenses/{expense}/file', [ExpenseController::class, 'file'])->name('expenses.file');
    Route::resource('expenses', ExpenseController::class);
    Route::resource('expense-categories', ExpenseCategoryController::class)->parameters(['expense-categories' => 'category'])->only(['index', 'store', 'update', 'destroy']);

    // Bank accounts, and the money going in and out of them
    Route::get('banks/{account}/statement', [BankAccountController::class, 'statement'])->name('banks.statement');
    Route::get('banks/{account}/{tab}', [BankAccountController::class, 'show'])->whereIn('tab', array_keys(BankAccountController::TABS))->name('banks.tab');
    Route::resource('banks', BankAccountController::class)->parameters(['banks' => 'account']);
    Route::resource('bank-entries', BankEntryController::class)->parameters(['bank-entries' => 'entry'])->except(['index', 'show']);

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::resource('branches', BranchController::class)->except('show');
        Route::patch('financial-years/{financial_year}/close', [FinancialYearController::class, 'close'])->name('financial-years.close');
        Route::patch('financial-years/{financial_year}/reopen', [FinancialYearController::class, 'reopen'])->name('financial-years.reopen');
        Route::resource('financial-years', FinancialYearController::class);
        Route::get('roles/permissions', [RoleController::class, 'editMatrix'])->name('roles.matrix');
        Route::put('roles/permissions', [RoleController::class, 'updateMatrix'])->name('roles.matrix.update');
        Route::resource('roles', RoleController::class)->except('show');
        Route::resource('permissions', PermissionController::class)->only(['index', 'store', 'destroy']);
        Route::get('access/username', [AccessController::class, 'username'])->middleware('throttle:60,1')->name('access.username');
        Route::post('access/{user}/resend', [AccessController::class, 'resend'])->middleware('throttle:account-security')->name('access.resend');
        Route::patch('access/{user}/suspend', [AccessController::class, 'suspend'])->name('access.suspend');
        Route::patch('access/{user}/restore', [AccessController::class, 'restore'])->name('access.restore');
        Route::resource('access', AccessController::class)->except('show')->parameters(['access' => 'user']);
        Route::get('logs/whatsapp', [WhatsAppLogController::class, 'index'])->name('logs.whatsapp');
        Route::get('logs/application', [ApplicationLogController::class, 'index'])->name('logs.application');
    });

    Route::prefix('account')->name('account.')->group(function () {
        Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
        Route::put('/profile', [ProfileController::class, 'update'])->middleware('throttle:account-security')->name('profile.update');
        Route::post('/avatar', [AvatarController::class, 'update'])->middleware('throttle:account-security')->name('avatar.update');
        Route::delete('/avatar', [AvatarController::class, 'destroy'])->middleware('throttle:account-security')->name('avatar.destroy');

        Route::get('/security', [SecurityController::class, 'show'])->name('security');
        Route::put('/password', [PasswordController::class, 'update'])->middleware('throttle:account-security')->name('password.update');

        Route::post('/contact/{type}', [ContactController::class, 'request'])->whereIn('type', ContactController::TYPES)->middleware('throttle:account-security')->name('contact.request');
        Route::post('/contact-verify', [ContactController::class, 'verify'])->middleware('throttle:otp')->name('contact.verify');
        Route::post('/contact-resend', [ContactController::class, 'resend'])->middleware('throttle:otp')->name('contact.resend');
        Route::post('/contact-cancel', [ContactController::class, 'cancel'])->name('contact.cancel');

        // Two-factor authentication: methods, main method, recovery codes
        Route::controller(TwoFactorController::class)->prefix('two-factor')->name('two-factor.')->group(function () {
            Route::post('/app/confirm', 'confirmApp')->middleware('throttle:otp')->name('app.confirm');
            Route::post('/app/cancel', 'cancelApp')->name('app.cancel');

            Route::middleware('throttle:account-security')->group(function () {
                Route::post('/app', 'startApp')->name('app.start');
                Route::delete('/app', 'removeApp')->name('app.remove');
                Route::patch('/main', 'main')->name('main');
                Route::patch('/{method}', 'toggle')->whereIn('method', ['whatsapp', 'email'])->name('toggle');
                Route::post('/recovery-codes/view', 'viewRecovery')->name('recovery.view');
                Route::post('/recovery-codes', 'newRecovery')->name('recovery.new');
            });
        });

        Route::get('/sessions', [SessionController::class, 'index'])->name('sessions');
        Route::delete('/sessions/others', [SessionController::class, 'destroyOthers'])->middleware('throttle:account-security')->name('sessions.others');
        Route::delete('/sessions/{key}', [SessionController::class, 'destroy'])->where('key', '[a-f0-9]{16}')->middleware('throttle:account-security')->name('sessions.destroy');

        Route::delete('/trusted-devices', [SessionController::class, 'forgetDevices'])->middleware('throttle:account-security')->name('trusted.forget');
        Route::get('/activity', [ActivityController::class, 'index'])->name('activity');
    });
});
