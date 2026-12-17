<?php

use App\Http\Controllers\Admin\AdController;
use App\Http\Controllers\Admin\ApplicationCourseController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\BannerController;
use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\Admin\FeedbackApplicationController;
use App\Http\Controllers\Admin\FooterLinkController;
use App\Http\Controllers\Admin\IncidentController;
use App\Http\Controllers\Admin\PlacementSurveyController;
use App\Http\Controllers\Admin\ResumeController;
use App\Http\Controllers\Admin\AnalyticController;
use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\ResponseController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\Admin\HomeController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\AccountController;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\AuditAdminActions;
use Illuminate\Support\Facades\Route;

//Route::get('/admin/login', [AdminController::class, 'login']);
//Route::post('/admin/login', [AdminController::class, 'auth'])->name('admin.login');
//Route::post('/certificates', [CertificateController::class, 'store']);

Route::prefix('admin')->middleware([AdminMiddleware::class, AuditAdminActions::class])->group(function () {
    Route::get('/', [AdminController::class, 'employers'])->name('admin.dashboard');
    Route::get('/employees', [AdminController::class, 'employees'])->name('admin.employees');
    Route::get('/employers', [AdminController::class, 'employers'])->name('admin.employers');
    Route::get('/companies', [AdminController::class, 'componies'])->name('admin.companies');
    Route::get('/certificates', [AdminController::class, 'certificates'])->name('admin.certificates');
    // GET-выход старого React-админа (AdminLayout.jsx ссылается по URL); имя admin.logout занято POST-маршрутом ниже.
    Route::get('/logout', [AdminController::class, 'logout'])->name('admin.logout.legacy');
});

// Authentication Routes...
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});

Route::prefix('admin')->name('admin.')->middleware([AdminMiddleware::class, AuditAdminActions::class])->group(function () {
    Route::group(['prefix' => '/account', 'as' => 'account.'], function () {
        Route::get('/', [AccountController::class, 'index'])->name('index');
        Route::put('/update', [AccountController::class, 'update'])->name('update');
    });
    Route::group(['prefix' => '/settings', 'as' => 'settings.'], function () {
        Route::get('/', [SettingController::class, 'index'])->name('index');
        Route::put('/update', [SettingController::class, 'update'])->name('update');
        Route::put('/contacts', [SettingController::class, 'updateContacts'])->name('contacts.update');
    });
    Route::get('users/search', [UserController::class, 'search'])->name('users.search');
    Route::get('users/info/{user}', [UserController::class, 'info'])->name('users.info');

    Route::get('/index', [HomeController::class, 'index'])->name('index');
    Route::delete('users/{user}/avatar', [UserController::class, 'deleteAvatar'])->name('users.avatar.delete');
    Route::resource('users', UserController::class);
    Route::resource('faqs', FaqController::class)->except(['show']);
    Route::resource('banners', BannerController::class)->except(['show']);
    Route::resource('footer-links', FooterLinkController::class)->except(['show']);
    Route::post('application-courses/cache/clear', [ApplicationCourseController::class, 'clearCache'])
        ->name('application-courses.cache.clear');
    Route::post('application-courses/{application_course}/toggle', [ApplicationCourseController::class, 'toggle'])
        ->name('application-courses.toggle');
    Route::resource('application-courses', ApplicationCourseController::class)->except(['show', 'destroy']);
    Route::get('announcements/archive', [AnnouncementController::class, 'archive'])->name('announcements.archive');
    Route::resource('announcements', AnnouncementController::class);
    Route::resource('certificates', \App\Http\Controllers\Admin\CertificateController::class);
    Route::prefix('analytics')->name('analytics.')->group(function (){
        Route::get('clicks', [AnalyticController::class, 'clicks'])->name('clicks');
    });
    Route::prefix('responses')->name('responses.')->group(function (){
        Route::get('', [ResponseController::class, 'index'])->name('index');
    });

    Route::get('codes', [\App\Http\Controllers\Admin\CodeController::class, 'index'])->name('codes.index');
    Route::get('incidents', [IncidentController::class, 'index'])->name('incidents.index');
    Route::post('incidents/{incident}/status', [IncidentController::class, 'updateStatus'])->name('incidents.status');
    Route::get('audit-log', [AuditLogController::class, 'index'])->name('audit-log.index');
    Route::get('feedback-applications', [FeedbackApplicationController::class, 'index'])
        ->name('feedback-applications.index');
    Route::get('placement-surveys/export', [PlacementSurveyController::class, 'export'])
        ->name('placement-surveys.export');
    Route::get('placement-surveys', [PlacementSurveyController::class, 'index'])
        ->name('placement-surveys.index');

    Route::resource('ads', AdController::class);
    Route::post('ads/{ad}/approve', [AdController::class, 'approve'])->name('ads.approve');
    Route::post('ads/{ad}/reject', [AdController::class, 'reject'])->name('ads.reject');
    Route::post('ads/bulk-action', [AdController::class, 'bulkAction'])->name('ads.bulk-action');
    Route::delete('ads/{ad}/photos/{photo}', [AdController::class, 'deletePhoto'])->name('ads.photos.delete');

    Route::post('resumes/bulk-action', [ResumeController::class, 'bulkAction'])->name('resumes.bulk-action');
    Route::post('resumes/{resume}/approve', [ResumeController::class, 'approve'])->name('resumes.approve');
    Route::post('resumes/{resume}/reject', [ResumeController::class, 'reject'])->name('resumes.reject');
    Route::resource('resumes', ResumeController::class)->only(['index', 'show', 'edit', 'update', 'destroy']);


});
