<?php

use App\Http\Controllers\AddressController;
use App\Http\Controllers\AnalyticController;
use App\Http\Controllers\ClientErrorController;
use App\Http\Controllers\AdController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\ApplicationCourseController;
use App\Http\Controllers\FeedbackApplicationController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\PlacementSurveyController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ProfessionController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\FavoriteController;
use App\Http\Controllers\PortfolioController;
use App\Http\Controllers\ResumeController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\UserResumeController;
use Illuminate\Support\Facades\Route;
use DefStudio\Telegraph\Facades\Telegraph;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/terms', [HomeController::class, 'terms']);
Route::get('/employees', [UserController::class, 'index'])->name('employees');
//Route::get('/reviews', [ReviewController::class, 'index']);
//Route::post('/reviews', [ReviewController::class, 'create']);
Route::get('/announcements/suggest', [AnnouncementController::class, 'suggest'])->name('announcements.suggest');
Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements');
Route::get('/announcement/{id}', [AnnouncementController::class, 'show'])->name('announcement');

Route::get('/ads', [AdController::class, 'index'])->name('ads');
Route::get('/ads2', [AdController::class, 'index2'])->name('ads2');
Route::get('/ad/{id}', [AdController::class, 'show'])->name('ad');


Route::get('/profession/{group}', [ProfessionController::class, 'index'])->name('profession');
Route::get('/faq', [HomeController::class, 'faq'])->name('faq');
Route::get('/about', [HomeController::class, 'about'])->name('about');
Route::get('/rate/{employee_id}/{rating}', [UserController::class, 'rate'])->name('rate.user');
Route::post('/send-feedback', [FeedbackController::class, 'sendFeedback']);
Route::post('/send-telegram-feedback', [FeedbackController::class, 'sendTelegramFeedback'])->middleware('throttle:10,1');
Route::post('/feedback-applications', [FeedbackApplicationController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('feedback-applications.store');
Route::get('/application-courses', [ApplicationCourseController::class, 'index'])->name('application-courses.index');
Route::post('/placement-surveys', [PlacementSurveyController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('placement-surveys.store');
// Геокодирование для формы вакансии идёт через бэкенд: ключ может быть
// подключён к «API Геокодера», но не к «JavaScript API». Только для
// авторизованных — иначе это открытый прокси к платному API Яндекса.
Route::middleware('auth')->group(function () {
    Route::get('/address/suggest', [AddressController::class, 'suggest'])
        ->middleware('throttle:120,1')
        ->name('address.suggest');
    Route::get('/address/geocode', [AddressController::class, 'geocode'])
        ->middleware('throttle:60,1')
        ->name('address.geocode');
});
Route::get('/forgot_password', [AuthController::class, 'forgetPassword']);
Route::post('/restore_password', [AuthController::class, 'restorePassword']);

Route::prefix('analytics')->name('analytics.')->group(function (){
    Route::post('click', [AnalyticController::class, 'create'])->name('click.create');
});

// Ошибки JavaScript для бота мониторинга (resources/js/utils/errorReporter.js).
Route::post('/monitoring/client-error', [ClientErrorController::class, 'store'])
    ->middleware('throttle:30,1')
    ->name('monitoring.client-error');

Route::prefix('portfolio')->middleware('auth')->group(function() {
    Route::post('/', [PortfolioController::class, 'store'])->name('portfolio.store');
    Route::delete('/{id}', [PortfolioController::class, 'delete'])->name('portfolio.delete');
});

Route::get('/login', [UserController::class, 'login'])->name('login');
Route::post('/login', [UserController::class, 'auth'])->name('auth');
Route::get('/register', [UserController::class, 'register'])->name('register');
Route::post('/register', [UserController::class, 'store'])->name('store');
Route::post('/logout', [UserController::class, 'logout'])->name('logout');
Route::get('/user/{id}', [UserController::class, 'show'])->name('user');

Route::prefix('resumes')->name('resumes.')->group(function () {
    Route::post('send', [ResumeController::class, 'create'])->name('send')->middleware('auth');
    Route::get('create', [UserResumeController::class, 'create'])->name('create')->middleware('auth');
    Route::post('create', [UserResumeController::class, 'store'])->name('store')->middleware('auth');
    Route::get('update/{id}', [UserResumeController::class, 'edit'])->name('edit')->middleware('auth');
    Route::put('{resume}', [UserResumeController::class, 'update'])->name('update')->middleware('auth');
    Route::get('{id}/share-link', [UserResumeController::class, 'shareLink'])->name('share-link')->middleware('auth');
    Route::get('download/{id}', [UserResumeController::class, 'download'])->name('download');
    Route::get('{id}', [UserResumeController::class, 'show'])->name('show');
    Route::delete('{id}', [UserResumeController::class, 'destroy'])->name('delete')->middleware('auth');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [UserController::class, 'profile'])->name('profile');
    Route::get('/my-responses', [UserController::class, 'responses'])->name('responses');
    Route::get('/employer/responses', [UserController::class, 'myResponses'])->name('employer.responses');
    Route::post('/update', [UserController::class, 'update'])->name('update');
    Route::get('/fav', [FavoriteController::class, 'index']);
    Route::post('/fav/{id}', [FavoriteController::class, 'store'])->name('fav.store');
    Route::delete('/fav/{id}', [FavoriteController::class, 'delete'])->name('fav.delete');
    Route::get('/update', [UserController::class, 'edit'])->name('edit');
    Route::get('/profile/announcement/{id}', [UserController::class, 'myAnnouncement']);
    Route::prefix('announcements')->group(function (){
        Route::get('create', [AnnouncementController::class, 'create']);
        Route::post('store', [AnnouncementController::class, 'store']);
        Route::get('update/{id}', [AnnouncementController::class, 'edit']);
        Route::put('{id}', [AnnouncementController::class, 'update'])->name('announcements.update');
        Route::post('archive', [AnnouncementController::class, 'archive'])->name('archive');
        Route::post('republish', [AnnouncementController::class, 'republish'])->name('republish');
        Route::delete('{id}', [AnnouncementController::class, 'delete'])->name('delete');
    });
    Route::get('/chat', [HomeController::class, 'chat']);
    // POST + CSRF, как у откликов: обращение расходует суточный лимит.
    Route::post('/ad/connect/{ad_id}', [AdController::class, 'connect'])->whereNumber('ad_id')->name('ad.connect');
    // Старый GET-адрес (открытые вкладки, ссылки) ведёт на объявление, обращения не создаёт.
    Route::get('/ad/connect/{ad_id}', fn (string $ad_id) => redirect("/ad/{$ad_id}"))->whereNumber('ad_id');
    // POST + CSRF: отклик расходует суточный лимит, GET-ссылкой это мог бы сделать чужой сайт.
    Route::post('/connect/{announcement_id}', [AnnouncementController::class, 'response'])->whereNumber('announcement_id')->name('announcement.connect');
    // Старый GET-адрес с id соискателя (открытые вкладки, сохранённые ссылки) ведёт на страницу
    // вакансии: откликнуться оттуда можно кнопкой, сам переход по ссылке отклик не создаёт.
    Route::get('/connect/{employee_id}/{announcement_id}', fn (string $employee_id, string $announcement_id) => redirect("/announcement/{$announcement_id}"))->whereNumber('announcement_id');
});


Route::post('/telegram/webhook', function () {
    Telegraph::handleWebhook();
    return response()->json(['status' => 'success']);
});

require __DIR__.'/admin.php';
