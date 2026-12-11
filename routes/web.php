<?php

use App\Http\Controllers\Admin\AccommodationTypeController as AdminAccommodationTypeController;
use App\Http\Controllers\Admin\ActivityLogController as AdminActivityLogController;
use App\Http\Controllers\Admin\AreaController as AdminAreaController;
use App\Http\Controllers\Admin\AreaPhotoController as AdminAreaPhotoController;
use App\Http\Controllers\Admin\AvailabilityBlockController as AdminAvailabilityBlockController;
use App\Http\Controllers\Admin\AvailabilityCalendarController as AdminAvailabilityCalendarController;
use App\Http\Controllers\Admin\BackupController as AdminBackupController;
use App\Http\Controllers\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\PackageController as AdminPackageController;
use App\Http\Controllers\Admin\Rates\AddOnController as RatesAddOnController;
use App\Http\Controllers\Admin\Rates\BookingTypeController as RatesBookingTypeController;
use App\Http\Controllers\Admin\Rates\ChargesController as RatesChargesController;
use App\Http\Controllers\Admin\Rates\CustomisedRateController as RatesCustomisedRateController;
use App\Http\Controllers\Admin\Rates\DayVisitRateController as RatesDayVisitRateController;
use App\Http\Controllers\Admin\Rates\PackageComponentController as RatesPackageComponentController;
use App\Http\Controllers\Admin\Rates\PackageItemRateController as RatesPackageItemRateController;
use App\Http\Controllers\Admin\Rates\PackagePriceController as RatesPackagePriceController;
use App\Http\Controllers\Admin\Rates\QuotationController as RatesQuotationController;
use App\Http\Controllers\Admin\Rates\RateCardController as RatesRateCardController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\SystemStatusController as AdminSystemStatusController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\ConservationAreaController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SystemStatusPollController;
use App\Http\Middleware\AdminMiddleware;
use Illuminate\Support\Facades\Route;

// Public routes
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/about', [HomeController::class, 'about'])->name('about');
Route::get('/contact', [HomeController::class, 'contact'])->name('contact');
Route::get('/photo-credits', [HomeController::class, 'credits'])->name('credits');

// Conservation Areas
Route::prefix('areas')->name('areas.')->group(function () {
    Route::get('/', [ConservationAreaController::class, 'index'])->name('index');
    Route::get('/{slug}', [ConservationAreaController::class, 'show'])->name('show');
});

// System status, polled by the public site and admin panel (no internal detail).
Route::get('/system-status', SystemStatusPollController::class)->name('system-status')->middleware('throttle:120,1');

// Booking (public)
Route::prefix('booking')->name('booking.')->group(function () {
    // Paused (server-side) while a system update or maintenance is under way.
    Route::middleware('system.available:public')->group(function () {
        Route::get('/create', [BookingController::class, 'create'])->name('create');
        Route::get('/availability', [BookingController::class, 'checkAvailability'])->name('availability');
        Route::get('/calendar', [BookingController::class, 'calendar'])->name('calendar')->middleware('throttle:60,1');
        Route::get('/quote', [BookingController::class, 'quote'])->name('quote')->middleware('throttle:60,1');
        Route::post('/store', [BookingController::class, 'store'])->name('store');
    });
    Route::get('/confirmation/{ref}', [BookingController::class, 'confirmation'])->name('confirmation');
    Route::get('/track', [BookingController::class, 'track'])->name('track');
});

// Authenticated user routes
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', function () {
        return redirect()->route('booking.my-bookings');
    })->name('dashboard');

    Route::get('/my-bookings', [BookingController::class, 'myBookings'])->name('booking.my-bookings');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Admin routes
Route::prefix('admin')->name('admin.')->middleware(['auth', AdminMiddleware::class])->group(function () {
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');

    Route::get('/access-matrix', [AdminUserController::class, 'matrix'])->name('access-matrix');

    // Bookings
    Route::prefix('bookings')->name('bookings.')->group(function () {
        Route::get('/', [AdminBookingController::class, 'index'])->name('index');
        Route::get('/create', [AdminBookingController::class, 'create'])->name('create');
        Route::get('/import', [AdminBookingController::class, 'importForm'])->name('import.form');
        Route::get('/import/template', [AdminBookingController::class, 'downloadTemplate'])->name('import.template');
        Route::get('/{booking}', [AdminBookingController::class, 'show'])->name('show');
        Route::get('/{booking}/reschedule', [AdminBookingController::class, 'editReschedule'])->name('reschedule.edit');
        Route::post('/{booking}/note', [AdminBookingController::class, 'addNote'])->name('note');

        // Changes that touch bookings or availability: paused during a system
        // update or after a failed one (not during manual maintenance).
        Route::middleware('system.available:admin')->group(function () {
            Route::post('/check', [AdminBookingController::class, 'check'])->name('check');
            Route::post('/', [AdminBookingController::class, 'store'])->name('store');
            Route::post('/import', [AdminBookingController::class, 'import'])->name('import');
            Route::patch('/{booking}/reschedule', [AdminBookingController::class, 'reschedule'])->name('reschedule');
            Route::patch('/{booking}/details', [AdminBookingController::class, 'updateDetails'])->name('details');
            Route::patch('/{booking}/status', [AdminBookingController::class, 'updateStatus'])->name('status')->middleware('role:admin');
            Route::patch('/{booking}/payment', [AdminBookingController::class, 'updatePayment'])->name('payment')->middleware('role:admin');
            Route::patch('/{booking}/assign', [AdminBookingController::class, 'assign'])->name('assign')->middleware('role:admin');
        });
    });

    // System status and maintenance (view: Admin+; controls: Super Admin)
    Route::prefix('system-status')->name('system-status.')->middleware('role:admin')->group(function () {
        Route::get('/', [AdminSystemStatusController::class, 'index'])->name('index');
        Route::middleware('role:super_admin')->group(function () {
            Route::post('/maintenance', [AdminSystemStatusController::class, 'startMaintenance'])->name('maintenance.start');
            Route::delete('/maintenance', [AdminSystemStatusController::class, 'endMaintenance'])->name('maintenance.end');
            Route::post('/restore', [AdminSystemStatusController::class, 'restore'])->name('restore');
        });
    });

    // Availability Calendar (Staff+ -- read-only operational visibility)
    Route::get('/availability-calendar', [AdminAvailabilityCalendarController::class, 'index'])->name('availability-calendar');

    // Management Reporting (Admin+)
    Route::get('/reports', [AdminReportController::class, 'index'])->name('reports.index')->middleware('role:admin');
    Route::get('/reports/export', [AdminReportController::class, 'export'])->name('reports.export')->middleware('role:admin');

    // Audit Log (Admin+)
    Route::get('/activity-log', [AdminActivityLogController::class, 'index'])->name('activity-log.index')->middleware('role:admin');

    // Areas
    Route::prefix('areas')->name('areas.')->group(function () {
        Route::get('/', [AdminAreaController::class, 'index'])->name('index');

        Route::middleware('role:admin')->group(function () {
            Route::get('/create', [AdminAreaController::class, 'create'])->name('create');
            Route::post('/', [AdminAreaController::class, 'store'])->name('store');
        });

        Route::get('/{area}', [AdminAreaController::class, 'show'])->name('show');

        Route::middleware('role:admin')->group(function () {
            Route::get('/{area}/edit', [AdminAreaController::class, 'edit'])->name('edit');
            Route::patch('/{area}', [AdminAreaController::class, 'update'])->name('update');
            Route::delete('/{area}', [AdminAreaController::class, 'destroy'])->name('destroy');

            // Photos
            Route::post('/{area}/cover', [AdminAreaPhotoController::class, 'updateCover'])->name('cover.update');
            Route::delete('/{area}/cover', [AdminAreaPhotoController::class, 'destroyCover'])->name('cover.destroy');
            Route::post('/{area}/gallery', [AdminAreaPhotoController::class, 'storeGallery'])->name('gallery.store');
            Route::patch('/{area}/gallery', [AdminAreaPhotoController::class, 'updateGallery'])->name('gallery.update');
            Route::delete('/{area}/gallery', [AdminAreaPhotoController::class, 'destroyGalleryPhoto'])->name('gallery.destroy');
        });
    });

    // Packages (list viewable by Staff; create/edit/delete requires Admin+)
    Route::resource('packages', AdminPackageController::class)->except(['show'])
        ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'role:admin');

    // Accommodation Types (list viewable by Staff; create/edit/delete requires Admin+)
    Route::resource('accommodation-types', AdminAccommodationTypeController::class)->except(['show'])
        ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'role:admin');

    // Blocked Dates (list viewable by Staff; create/edit/delete requires Admin+)
    Route::resource('blocked-dates', AdminAvailabilityBlockController::class)
        ->except(['show'])
        ->parameters(['blocked-dates' => 'blockedDate'])
        ->middlewareFor(['create', 'store', 'edit', 'update', 'destroy'], 'role:admin');

    // Backup (Admin+ only)
    Route::prefix('backup')->name('backup.')->middleware('role:admin')->group(function () {
        Route::get('/', [AdminBackupController::class, 'index'])->name('index');
        Route::post('/', [AdminBackupController::class, 'create'])->name('create');
        Route::get('/{backup}/download', [AdminBackupController::class, 'download'])->name('download');
        Route::delete('/{backup}', [AdminBackupController::class, 'destroy'])->name('destroy');
    });

    // Visitor Rates (Admin+ only). See docs/visitor-rates.md.
    Route::prefix('rates')->name('rates.')->middleware('role:admin')->group(function () {
        Route::get('/', [RatesRateCardController::class, 'index'])->name('cards.index');
        Route::post('/cards', [RatesRateCardController::class, 'store'])->name('cards.store');
        Route::post('/cards/{rateCard}/clone', [RatesRateCardController::class, 'clone'])->name('cards.clone');
        Route::post('/cards/{rateCard}/activate', [RatesRateCardController::class, 'activate'])->name('cards.activate');
        Route::delete('/cards/{rateCard}', [RatesRateCardController::class, 'destroy'])->name('cards.destroy');

        Route::get('/booking-types', [RatesBookingTypeController::class, 'index'])->name('booking-types.index');
        Route::put('/booking-types', [RatesBookingTypeController::class, 'update'])->name('booking-types.update');

        Route::get('/charges', [RatesChargesController::class, 'edit'])->name('charges.edit');
        Route::put('/charges', [RatesChargesController::class, 'update'])->name('charges.update');

        Route::get('/day-visit', [RatesDayVisitRateController::class, 'index'])->name('day-visit.index');
        Route::put('/day-visit', [RatesDayVisitRateController::class, 'update'])->name('day-visit.update');
        Route::post('/day-visit', [RatesDayVisitRateController::class, 'store'])->name('day-visit.store');
        Route::post('/day-visit/copy', [RatesDayVisitRateController::class, 'copy'])->name('day-visit.copy');
        Route::delete('/day-visit/{dayVisitRate}', [RatesDayVisitRateController::class, 'destroy'])->name('day-visit.destroy');

        Route::get('/package-rates', [RatesPackageItemRateController::class, 'index'])->name('package-rates.index');
        Route::put('/package-rates', [RatesPackageItemRateController::class, 'update'])->name('package-rates.update');
        Route::post('/package-rates', [RatesPackageItemRateController::class, 'store'])->name('package-rates.store');
        Route::post('/package-rates/increase', [RatesPackageItemRateController::class, 'increase'])->name('package-rates.increase');
        Route::delete('/package-rates/{packageItemRate}', [RatesPackageItemRateController::class, 'destroy'])->name('package-rates.destroy');

        Route::get('/package-formula', [RatesPackageComponentController::class, 'index'])->name('package-formula.index');
        Route::put('/package-formula', [RatesPackageComponentController::class, 'update'])->name('package-formula.update');
        Route::post('/package-formula', [RatesPackageComponentController::class, 'store'])->name('package-formula.store');
        Route::delete('/package-formula/{packageComponent}', [RatesPackageComponentController::class, 'destroy'])->name('package-formula.destroy');

        Route::get('/package-prices', [RatesPackagePriceController::class, 'index'])->name('package-prices.index');
        Route::get('/package-prices/export', [RatesPackagePriceController::class, 'export'])->name('package-prices.export');
        Route::post('/package-prices/regenerate', [RatesPackagePriceController::class, 'regenerate'])->name('package-prices.regenerate');
        Route::put('/package-prices/{packagePrice}/override', [RatesPackagePriceController::class, 'override'])->name('package-prices.override');
        Route::delete('/package-prices/{packagePrice}/override', [RatesPackagePriceController::class, 'clearOverride'])->name('package-prices.override.clear');

        Route::get('/add-ons', [RatesAddOnController::class, 'index'])->name('add-ons.index');
        Route::put('/add-ons', [RatesAddOnController::class, 'update'])->name('add-ons.update');
        Route::post('/add-ons', [RatesAddOnController::class, 'store'])->name('add-ons.store');

        Route::get('/customised', [RatesCustomisedRateController::class, 'index'])->name('customised.index');
        Route::put('/customised', [RatesCustomisedRateController::class, 'update'])->name('customised.update');
        Route::post('/customised', [RatesCustomisedRateController::class, 'store'])->name('customised.store');

        Route::resource('quotations', RatesQuotationController::class);
    });

    // Users (Super Admin only)
    Route::prefix('users')->name('users.')->middleware('role:super_admin')->group(function () {
        Route::get('/', [AdminUserController::class, 'index'])->name('index');
        Route::get('/create', [AdminUserController::class, 'create'])->name('create');
        Route::post('/', [AdminUserController::class, 'store'])->name('store');
        Route::get('/{user}/edit', [AdminUserController::class, 'edit'])->name('edit');
        Route::match(['put', 'patch'], '/{user}', [AdminUserController::class, 'update'])->name('update');
        Route::delete('/{user}', [AdminUserController::class, 'destroy'])->name('destroy');
    });
});

require __DIR__.'/auth.php';
