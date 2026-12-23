<?php

use App\Http\Controllers\Admin\AccommodationTypeController as AdminAccommodationTypeController;
use App\Http\Controllers\Admin\AccommodationUnitController as AdminAccommodationUnitController;
use App\Http\Controllers\Admin\AccessController as AdminAccessController;
use App\Http\Controllers\Admin\ActivityController as AdminActivityController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\ActivityLogController as AdminActivityLogController;
use App\Http\Controllers\Admin\AreaController as AdminAreaController;
use App\Http\Controllers\Admin\AreaDashboardController as AdminAreaDashboardController;
use App\Http\Controllers\Admin\AreaPhotoController as AdminAreaPhotoController;
use App\Http\Controllers\Admin\DestinationPhotoController as AdminDestinationPhotoController;
use App\Http\Controllers\Admin\OccupancyController as AdminOccupancyController;
use App\Http\Controllers\Admin\AvailabilityBlockController as AdminAvailabilityBlockController;
use App\Http\Controllers\Admin\AvailabilityCalendarController as AdminAvailabilityCalendarController;
use App\Http\Controllers\Admin\BackupController as AdminBackupController;
use App\Http\Controllers\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\EnquiryController as AdminEnquiryController;
use App\Http\Controllers\Admin\GrievanceController as AdminGrievanceController;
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
use App\Http\Controllers\DestinationController;
use App\Http\Controllers\EnquiryController;
use App\Http\Controllers\GrievanceController;
use App\Http\Controllers\PaymentReceiptController;
use App\Http\Controllers\Admin\BookingReceiptController as AdminBookingReceiptController;
use App\Http\Controllers\Admin\BookingGuestController as AdminBookingGuestController;
use App\Http\Controllers\Admin\ChangelogController as AdminChangelogController;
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
Route::get('/destinations', [DestinationController::class, 'index'])->name('destinations.index');
// Kawag Danum Rainforest Lodge is no longer operated by NeoGia (2026-12-16): old links go to the list.
Route::permanentRedirect('/destinations/kawag-danum', '/destinations');
Route::get('/destinations/{key}', [DestinationController::class, 'show'])->name('destinations.show')->where('key', '[a-z0-9-]+');
Route::get('/services', [DestinationController::class, 'services'])->name('services');

// "Plan Your Journey" / "Make an Enquiry" (docs/enquiries.md)
Route::prefix('enquiry')->name('enquiry.')->middleware('system.available:public')->group(function () {
    Route::get('/', [EnquiryController::class, 'create'])->name('create');
    Route::post('/', [EnquiryController::class, 'store'])->name('store')->middleware('throttle:5,1');
    Route::get('/sent', [EnquiryController::class, 'sent'])->name('sent');
});

// Grievance / Complaints (docs/grievances.md)
Route::prefix('complaints')->name('grievance.')->middleware('system.available:public')->group(function () {
    Route::get('/', [GrievanceController::class, 'create'])->name('create');
    Route::post('/', [GrievanceController::class, 'store'])->name('store')->middleware('throttle:5,1');
    Route::get('/submitted', [GrievanceController::class, 'submitted'])->name('submitted');
});
Route::get('/privacy', [GrievanceController::class, 'privacy'])->name('privacy');
Route::view('/filming-photography', 'filming')->name('filming');

// Conservation Areas
Route::prefix('areas')->name('areas.')->group(function () {
    Route::get('/', [ConservationAreaController::class, 'index'])->name('index');
    Route::get('/{slug}', [ConservationAreaController::class, 'show'])->name('show');
});

// Website Visits (docs/website-visits.md): page views from public/v.js.
// No session, cookies or CSRF: nothing is stored on the visitor's device.
Route::post('/v', \App\Http\Controllers\VisitCollectController::class)->name('visits.collect')
    ->withoutMiddleware([
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
        \App\Http\Middleware\EnsureAccountActive::class,
    ]);

// System status, polled by the public site and admin panel (no internal detail).
Route::get('/system-status', SystemStatusPollController::class)->name('system-status')->middleware('throttle:120,1');

// Booking (public)
Route::prefix('booking')->name('booking.')->group(function () {
    // Paused (server-side) while a system update or maintenance is under way.
    Route::middleware('system.available:public')->group(function () {
        // The booking form itself: also closed to the public in pre-launch mode
        // (App\Services\PreLaunch). Payment upload stays open for earlier requests.
        Route::middleware('booking.open')->group(function () {
            Route::get('/create', [BookingController::class, 'create'])->name('create');
            Route::get('/availability', [BookingController::class, 'checkAvailability'])->name('availability');
            Route::get('/calendar', [BookingController::class, 'calendar'])->name('calendar')->middleware('throttle:60,1');
            // POST for customised tours: the guest list (names, MyKad / passport) stays out of the URL.
            Route::match(['get', 'post'], '/quote', [BookingController::class, 'quote'])->name('quote')->middleware('throttle:60,1');
            // Copies of the guests' MyKad / passport, uploaded one by one while the form is filled in.
            Route::post('/guest-document', [BookingController::class, 'uploadGuestDocument'])->name('guest-document')->middleware('throttle:240,10');
            Route::post('/store', [BookingController::class, 'store'])->name('store')->middleware('throttle:20,1');
        });

        // Proof of payment (bank transfer / DuitNow QR), checked by staff.
        Route::get('/payment', [PaymentReceiptController::class, 'show'])->name('payment')->middleware('throttle:60,1');
        Route::post('/payment', [PaymentReceiptController::class, 'store'])->name('payment.upload')->middleware('throttle:10,1');
        Route::get('/payment/received', [PaymentReceiptController::class, 'received'])->name('payment.received');
    });
    Route::get('/confirmation/{ref}', [BookingController::class, 'confirmation'])->name('confirmation');
    Route::get('/track', [BookingController::class, 'track'])->name('track')->middleware('throttle:30,1');
});

// Authenticated user routes
Route::middleware(['auth', 'verified'])->group(function () {
    // After sign-in: staff go to the admin dashboard, guests to their bookings.
    Route::get('/dashboard', function () {
        // People limited to some areas land on their area's workspace.
        return auth()->user()->canAccessAdminPanel()
            ? redirect(\App\Support\Workspace::home(auth()->user()))
            : redirect()->route('booking.my-bookings');
    })->name('dashboard');

    Route::get('/my-bookings', [BookingController::class, 'myBookings'])->name('booking.my-bookings');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Admin routes
//
// Every route names the permission it needs ("module.action"). Where the
// route carries a record ({booking}, {area}, {package}...), the permission is
// checked against that record's conservation area, so changing an ID in the
// URL to another area's record is refused with 403. See docs/access-control.md.
Route::prefix('admin')->name('admin.')->middleware(['auth', AdminMiddleware::class])->group(function () {
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
    // "My area workspace" (docs/area-workspace.md): the area last opened, or a list to choose from.
    Route::get('/workspace', function () {
        $area = \App\Support\Workspace::current(auth()->user());

        return $area ? redirect()->route('admin.areas.dashboard', $area)
            : (auth()->user()->can('areas.view') ? redirect()->route('admin.areas.index') : redirect()->route('admin.dashboard'));
    })->name('workspace');

    Route::get('/access-matrix', [AdminUserController::class, 'matrix'])->name('access-matrix')->middleware('can:users.view');
    Route::put('/access-matrix', [AdminAccessController::class, 'updateRoles'])->name('access-matrix.update')->middleware('can:users.edit');
    Route::get('/area-access', [AdminAccessController::class, 'areas'])->name('area-access')->middleware('can:users.view');
    Route::put('/area-access', [AdminAccessController::class, 'updateAreas'])->name('area-access.update')->middleware('can:users.edit');
    Route::get('/rooms', [AdminAccommodationUnitController::class, 'overview'])->name('rooms.overview')->middleware('can:units.view');
    Route::get('/payments', [AdminPaymentController::class, 'index'])->name('payments.index')->middleware('can:payments.view');

    // Grievance / Complaints (docs/grievances.md). Each action also checks the
    // complaint's area in the controller (complaints with no area need All areas).
    Route::prefix('grievances')->name('grievances.')->group(function () {
        Route::get('/', [AdminGrievanceController::class, 'index'])->name('index')->middleware('can:grievances.view');
        Route::get('/{grievance}', [AdminGrievanceController::class, 'show'])->name('show')->middleware('can:grievances.view');
        Route::get('/{grievance}/attachments/{attachment}', [AdminGrievanceController::class, 'attachment'])->name('attachment')->middleware('can:grievances.view');
        Route::patch('/{grievance}/status', [AdminGrievanceController::class, 'status'])->name('status')->middleware('can:grievances.edit');
        Route::post('/{grievance}/remarks', [AdminGrievanceController::class, 'remark'])->name('remark')->middleware('can:grievances.edit');
        Route::post('/{grievance}/assign', [AdminGrievanceController::class, 'assign'])->name('assign')->middleware('can:grievances.approve');
        Route::post('/{grievance}/resolve', [AdminGrievanceController::class, 'resolve'])->name('resolve')->middleware('can:grievances.approve');
    });

    // Enquiries from the website (docs/enquiries.md)
    Route::prefix('enquiries')->name('enquiries.')->group(function () {
        Route::get('/', [AdminEnquiryController::class, 'index'])->name('index')->middleware('can:enquiries.view');
        Route::get('/{enquiry}', [AdminEnquiryController::class, 'show'])->name('show')->middleware('can:enquiries.view');
        Route::patch('/{enquiry}', [AdminEnquiryController::class, 'update'])->name('update')->middleware('can:enquiries.edit');
        Route::delete('/{enquiry}', [AdminEnquiryController::class, 'destroy'])->name('destroy')->middleware('can:enquiries.delete');
    });

    // Bookings
    Route::prefix('bookings')->name('bookings.')->group(function () {
        Route::get('/', [AdminBookingController::class, 'index'])->name('index')->middleware('can:bookings.view');
        Route::get('/create', [AdminBookingController::class, 'create'])->name('create')->middleware('can:bookings.create');
        Route::get('/import', [AdminBookingController::class, 'importForm'])->name('import.form')->middleware('can:bookings.create');
        Route::get('/import/template', [AdminBookingController::class, 'downloadTemplate'])->name('import.template')->middleware('can:bookings.create');
        Route::get('/export', [AdminBookingController::class, 'export'])->name('export')->middleware('can:bookings.export');
        Route::get('/{booking}', [AdminBookingController::class, 'show'])->name('show')->middleware('can:bookings.view,booking');
        Route::get('/{booking}/receipt', [AdminBookingReceiptController::class, 'show'])->name('receipt')->middleware('can:bookings.view,booking');
        Route::get('/{booking}/guests/{guest}/document', [AdminBookingGuestController::class, 'document'])->name('guests.document')->middleware('can:bookings.view,booking')->scopeBindings();
        Route::get('/{booking}/reschedule', [AdminBookingController::class, 'editReschedule'])->name('reschedule.edit')->middleware('can:bookings.edit,booking');
        Route::post('/{booking}/note', [AdminBookingController::class, 'addNote'])->name('note')->middleware('can:bookings.edit,booking');

        // Changes that touch availability or money are refused while the
        // system is being updated or is in maintenance.
        Route::middleware('system.available:admin')->group(function () {
            Route::post('/check', [AdminBookingController::class, 'check'])->name('check')->middleware('can:bookings.create');
            Route::post('/', [AdminBookingController::class, 'store'])->name('store')->middleware('can:bookings.create');
            Route::post('/import', [AdminBookingController::class, 'import'])->name('import')->middleware('can:bookings.create');
            Route::patch('/{booking}/reschedule', [AdminBookingController::class, 'reschedule'])->name('reschedule')->middleware('can:bookings.edit,booking');
            Route::patch('/{booking}/details', [AdminBookingController::class, 'updateDetails'])->name('details')->middleware('can:bookings.edit,booking');
            Route::patch('/{booking}/status', [AdminBookingController::class, 'updateStatus'])->name('status')->middleware('can:bookings.approve,booking');
            Route::post('/bulk-confirm', [AdminBookingController::class, 'bulkConfirm'])->name('bulk-confirm')->middleware('can:payments.approve');
            Route::post('/{booking}/receipt', [AdminBookingReceiptController::class, 'store'])->name('receipt.store')->middleware('can:payments.edit,booking');
            Route::delete('/{booking}/receipt', [AdminBookingReceiptController::class, 'destroy'])->name('receipt.destroy')->middleware('can:payments.edit,booking');
            Route::post('/{booking}/confirm-payment', [AdminBookingReceiptController::class, 'confirm'])->name('confirm-payment')->middleware('can:payments.approve,booking');
            Route::post('/{booking}/payments', [AdminPaymentController::class, 'store'])->name('payments.store')->middleware('can:payments.edit,booking');
            Route::patch('/{booking}/payments/{payment}/void', [AdminPaymentController::class, 'void'])->name('payments.void')->middleware('can:payments.edit,booking')->scopeBindings();
            Route::put('/{booking}/rooms', [AdminBookingController::class, 'assignRooms'])->name('rooms')->middleware('can:bookings.edit,booking');
            Route::patch('/{booking}/assign', [AdminBookingController::class, 'assign'])->name('assign')->middleware('can:bookings.approve,booking');
        });
    });

    // System status (settings): maintenance mode and recovery
    Route::prefix('system-status')->name('system-status.')->group(function () {
        Route::get('/', [AdminSystemStatusController::class, 'index'])->name('index')->middleware('can:settings.view');
        Route::middleware('can:settings.edit')->group(function () {
            Route::post('/maintenance', [AdminSystemStatusController::class, 'startMaintenance'])->name('maintenance.start');
            Route::delete('/maintenance', [AdminSystemStatusController::class, 'endMaintenance'])->name('maintenance.end');
            Route::post('/restore', [AdminSystemStatusController::class, 'restore'])->name('restore');
            Route::put('/prelaunch', [AdminSystemStatusController::class, 'enablePreLaunch'])->name('prelaunch.enable');
            Route::delete('/prelaunch', [AdminSystemStatusController::class, 'disablePreLaunch'])->name('prelaunch.disable');
        });
    });

    // Availability calendar
    Route::get('/availability-calendar', [AdminAvailabilityCalendarController::class, 'index'])->name('availability-calendar')->middleware('can:availability.view');

    // Website Visits (docs/website-visits.md)
    Route::get('/visits', [\App\Http\Controllers\Admin\VisitController::class, 'index'])->name('visits.index')->middleware('can:visits.view');
    Route::get('/visits/live', [\App\Http\Controllers\Admin\VisitController::class, 'live'])->name('visits.live')->middleware(['can:visits.view', 'throttle:60,1']);
    Route::get('/visits/export', [\App\Http\Controllers\Admin\VisitController::class, 'export'])->name('visits.export')->middleware('can:visits.export');
    Route::put('/visits/public-counter', [\App\Http\Controllers\Admin\VisitController::class, 'publicCounter'])->name('visits.public-counter')->middleware('can:settings.edit');
    Route::put('/visits/monthly-report', [\App\Http\Controllers\Admin\VisitController::class, 'monthlyReport'])->name('visits.monthly-report')->middleware('can:settings.edit');

    // Reports
    Route::get('/reports', [AdminReportController::class, 'index'])->name('reports.index')->middleware('can:reports.view');
    Route::get('/reports/export', [AdminReportController::class, 'export'])->name('reports.export')->middleware('can:reports.export');
    // Occupancy & Forecasting (docs/occupancy-forecasting.md): figures limited to the user's areas.
    Route::get('/occupancy', [AdminOccupancyController::class, 'index'])->name('occupancy.index')->middleware('can:reports.view');
    Route::get('/occupancy/export', [AdminOccupancyController::class, 'export'])->name('occupancy.export')->middleware('can:reports.export');
    Route::post('/occupancy/settings', [AdminOccupancyController::class, 'updateSettings'])->name('occupancy.settings')->middleware('can:settings.edit');

    // Activity log (audit trail)
    // System Changelog
    Route::prefix('changelog')->name('changelog.')->group(function () {
        Route::get('/', [AdminChangelogController::class, 'index'])->name('index')->middleware('can:changelog.view');
        Route::get('/export/{format}', [AdminChangelogController::class, 'export'])->name('export')->middleware('can:changelog.view')->where('format', 'xlsx|pdf');
        Route::post('/', [AdminChangelogController::class, 'store'])->name('store')->middleware('can:changelog.edit');
        Route::patch('/{entry}', [AdminChangelogController::class, 'update'])->name('update')->middleware('can:changelog.edit');
        Route::delete('/{entry}', [AdminChangelogController::class, 'destroy'])->name('destroy')->middleware('can:changelog.edit');
    });

    Route::get('/activity-log', [AdminActivityLogController::class, 'index'])->name('activity-log.index')->middleware('can:audit.view');

    // Conservation areas, their cover photo and gallery
    Route::prefix('areas')->name('areas.')->group(function () {
        Route::get('/', [AdminAreaController::class, 'index'])->name('index')->middleware('can:areas.view');
        Route::get('/create', [AdminAreaController::class, 'create'])->name('create')->middleware('can:areas.create');
        Route::post('/', [AdminAreaController::class, 'store'])->name('store')->middleware('can:areas.create');

        Route::get('/{area}', [AdminAreaController::class, 'show'])->name('show')->middleware('can:areas.view,area');
        Route::get('/{area}/dashboard', [AdminAreaDashboardController::class, 'show'])->name('dashboard')->middleware('can:areas.view,area');
        Route::get('/{area}/edit', [AdminAreaController::class, 'edit'])->name('edit')->middleware('can:areas.edit,area');
        Route::patch('/{area}', [AdminAreaController::class, 'update'])->name('update')->middleware('can:areas.edit,area');
        Route::delete('/{area}', [AdminAreaController::class, 'destroy'])->name('destroy')->middleware('can:areas.delete,area');

        Route::post('/{area}/cover', [AdminAreaPhotoController::class, 'updateCover'])->name('cover.update')->middleware('can:galleries.edit,area');
        Route::delete('/{area}/cover', [AdminAreaPhotoController::class, 'destroyCover'])->name('cover.destroy')->middleware('can:galleries.delete,area');
        Route::post('/{area}/gallery', [AdminAreaPhotoController::class, 'storeGallery'])->name('gallery.store')->middleware('can:galleries.create,area');
        Route::patch('/{area}/gallery', [AdminAreaPhotoController::class, 'updateGallery'])->name('gallery.update')->middleware('can:galleries.edit,area');
        Route::delete('/{area}/gallery', [AdminAreaPhotoController::class, 'destroyGalleryPhoto'])->name('gallery.destroy')->middleware('can:galleries.delete,area');
    });

    // Photos of destinations that are not a conservation area (e.g. Community-Based Tourism).
    // Changing one also needs "All areas"; the controller checks that.
    Route::prefix('destination-photos')->name('destination-photos.')->group(function () {
        Route::get('/', [AdminDestinationPhotoController::class, 'index'])->name('index')->middleware('can:galleries.view');
        Route::post('/{destination}', [AdminDestinationPhotoController::class, 'update'])->name('update')->middleware('can:galleries.edit');
        Route::delete('/{destination}', [AdminDestinationPhotoController::class, 'destroy'])->name('destroy')->middleware('can:galleries.delete');
    });

    // Packages, accommodation types and blocked dates. Lists are filtered to
    // the user's areas; a record from another area is refused.
    Route::resource('packages', AdminPackageController::class)->except(['show'])
        ->middlewareFor('index', 'can:packages.view')
        ->middlewareFor(['create', 'store'], 'can:packages.create')
        ->middlewareFor(['edit', 'update'], 'can:packages.edit,package')
        ->middlewareFor('destroy', 'can:packages.delete,package');

    Route::resource('activities', AdminActivityController::class)->except(['show'])
        ->middlewareFor('index', 'can:activities.view')
        ->middlewareFor(['create', 'store'], 'can:activities.create')
        ->middlewareFor(['edit', 'update'], 'can:activities.edit,activity')
        ->middlewareFor('destroy', 'can:activities.delete,activity');

    Route::resource('accommodation-types', AdminAccommodationTypeController::class)->except(['show'])
        ->middlewareFor('index', 'can:accommodation.view')
        ->middlewareFor(['create', 'store'], 'can:accommodation.create')
        ->middlewareFor(['edit', 'update'], 'can:accommodation.edit,accommodation_type')
        ->middlewareFor('destroy', 'can:accommodation.delete,accommodation_type');

    // Named rooms of an accommodation type.
    Route::get('/accommodation-types/{accommodation_type}/rooms', [AdminAccommodationUnitController::class, 'index'])->name('rooms.index')->middleware('can:units.view,accommodation_type');
    Route::post('/accommodation-types/{accommodation_type}/rooms', [AdminAccommodationUnitController::class, 'store'])->name('rooms.store')->middleware('can:units.create,accommodation_type');
    Route::patch('/accommodation-types/{accommodation_type}/units', [AdminAccommodationUnitController::class, 'matchCount'])->name('rooms.match-count')->middleware('can:accommodation.edit,accommodation_type');
    Route::patch('/rooms/{unit}', [AdminAccommodationUnitController::class, 'update'])->name('rooms.update')->middleware('can:units.edit,unit');
    Route::delete('/rooms/{unit}', [AdminAccommodationUnitController::class, 'destroy'])->name('rooms.destroy')->middleware('can:units.delete,unit');

    Route::resource('blocked-dates', AdminAvailabilityBlockController::class)
        ->except(['show'])
        ->parameters(['blocked-dates' => 'blockedDate'])
        ->middlewareFor('index', 'can:availability.view')
        ->middlewareFor(['create', 'store'], 'can:availability.create')
        ->middlewareFor(['edit', 'update'], 'can:availability.edit,blockedDate')
        ->middlewareFor('destroy', 'can:availability.delete,blockedDate');

    // Database backups (settings)
    Route::prefix('backup')->name('backup.')->group(function () {
        Route::get('/', [AdminBackupController::class, 'index'])->name('index')->middleware('can:settings.view');
        Route::post('/', [AdminBackupController::class, 'create'])->name('create')->middleware('can:settings.edit');
        Route::get('/{backup}/download', [AdminBackupController::class, 'download'])->name('download')->middleware('can:settings.edit');
        Route::delete('/{backup}', [AdminBackupController::class, 'destroy'])->name('destroy')->middleware('can:settings.edit');
    });

    // Visitor rates: one set of prices for every area. Reading needs
    // rates.view and any change rates.edit (including activating a draft card).
    // Changing prices on the active card itself needs rates.approve.
    Route::prefix('rates')->name('rates.')->middleware('can.module:rates')->group(function () {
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
        Route::put('/customised/settings', [RatesCustomisedRateController::class, 'settings'])->name('customised.settings');
        Route::post('/customised/copy', [RatesCustomisedRateController::class, 'copy'])->name('customised.copy');
        Route::post('/customised/visitor-types', [RatesCustomisedRateController::class, 'storeVisitorType'])->name('customised.visitor-types.store');
        Route::put('/customised/visitor-types', [RatesCustomisedRateController::class, 'updateVisitorTypes'])->name('customised.visitor-types.update');
    });

    // Quotations belong to an area, so they have their own permission.
    Route::prefix('rates')->name('rates.')->group(function () {
        Route::resource('quotations', RatesQuotationController::class)
            ->middlewareFor('index', 'can:quotations.view')
            ->middlewareFor(['create', 'store'], 'can:quotations.create')
            ->middlewareFor('show', 'can:quotations.view,quotation')
            ->middlewareFor(['edit', 'update'], 'can:quotations.edit,quotation')
            ->middlewareFor('destroy', 'can:quotations.delete,quotation');
    });

    // Users, roles, area assignments and permissions
    Route::prefix('users')->name('users.')->group(function () {
        Route::get('/', [AdminUserController::class, 'index'])->name('index')->middleware('can:users.view');
        Route::get('/create', [AdminUserController::class, 'create'])->name('create')->middleware('can:users.create');
        Route::post('/', [AdminUserController::class, 'store'])->name('store')->middleware('can:users.create');
        Route::get('/{user}/edit', [AdminUserController::class, 'edit'])->name('edit')->middleware('can:users.edit');
        Route::match(['put', 'patch'], '/{user}', [AdminUserController::class, 'update'])->name('update')->middleware('can:users.edit');
        Route::patch('/{user}/active', [AdminUserController::class, 'toggleActive'])->name('toggle-active')->middleware('can:users.edit');
        Route::delete('/{user}', [AdminUserController::class, 'destroy'])->name('destroy')->middleware('can:users.delete');
    });
});

require __DIR__.'/auth.php';
