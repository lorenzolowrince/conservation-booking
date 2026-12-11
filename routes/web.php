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
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\ConservationAreaController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ProfileController;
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

// Booking (public)
Route::prefix('booking')->name('booking.')->group(function () {
    Route::get('/create', [BookingController::class, 'create'])->name('create');
    Route::get('/availability', [BookingController::class, 'checkAvailability'])->name('availability');
    Route::get('/calendar', [BookingController::class, 'calendar'])->name('calendar')->middleware('throttle:60,1');
    Route::get('/quote', [BookingController::class, 'quote'])->name('quote')->middleware('throttle:60,1');
    Route::post('/store', [BookingController::class, 'store'])->name('store');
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
        Route::post('/', [AdminBookingController::class, 'store'])->name('store');
        Route::get('/import', [AdminBookingController::class, 'importForm'])->name('import.form');
        Route::post('/import', [AdminBookingController::class, 'import'])->name('import');
        Route::get('/import/template', [AdminBookingController::class, 'downloadTemplate'])->name('import.template');
        Route::get('/{booking}', [AdminBookingController::class, 'show'])->name('show');
        Route::get('/{booking}/reschedule', [AdminBookingController::class, 'editReschedule'])->name('reschedule.edit');
        Route::patch('/{booking}/reschedule', [AdminBookingController::class, 'reschedule'])->name('reschedule');
        Route::post('/{booking}/note', [AdminBookingController::class, 'addNote'])->name('note');
        Route::patch('/{booking}/status', [AdminBookingController::class, 'updateStatus'])->name('status')->middleware('role:admin');
        Route::patch('/{booking}/payment', [AdminBookingController::class, 'updatePayment'])->name('payment')->middleware('role:admin');
        Route::patch('/{booking}/assign', [AdminBookingController::class, 'assign'])->name('assign')->middleware('role:admin');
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
