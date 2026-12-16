<?php

namespace App\Http\Controllers;

use App\Enums\AnnouncementArchiveReason;
use App\Enums\AnnouncementStatus;
use App\Enums\Roles;
use App\Http\Requests\Announcement\AnnouncementArchiveRequest;
use App\Http\Requests\Announcement\AnnouncementCreateRequest;
use App\Http\Requests\Announcement\AnnouncementRepublishRequest;
use App\Http\Requests\Announcement\AnnouncementUpdateRequest;
use App\Models\Announcement;
use App\Models\AnnouncementAdress;
use App\Models\AnnouncementCondition;
use App\Models\AnnouncementRequirement;
use App\Models\AnnouncementResponsibility;
use App\Models\City;
use App\Models\Industry;
use App\Models\SpecializationCategory;
use App\Models\TelegramAdmin;
use App\Models\User;
use App\Services\AnnouncementService;
use App\Services\BannerService;
use App\Services\Monitoring\ActivityMonitor;
use DefStudio\Telegraph\Facades\Telegraph;
use DefStudio\Telegraph\Keyboard\Button;
use DefStudio\Telegraph\Keyboard\Keyboard;
use Exception;
use Illuminate\Foundation\Application;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

class AnnouncementController extends Controller
{
    protected $announcementService;

    protected $activityMonitor;

    public function __construct(AnnouncementService $announcementService, ActivityMonitor $activityMonitor)
    {
        $this->announcementService = $announcementService;
        $this->activityMonitor = $activityMonitor;
    }

    public function suggest(Request $request): mixed
    {
        $keyword = trim((string) $request->input('q', ''));

        if (mb_strlen($keyword) < 2) {
            return response()->json([]);
        }

        return response()->json($this->announcementService->suggestAnnouncements($keyword));
    }

    public function index(Request $request, BannerService $bannerService): mixed
    {
        $filters = [
            'searchKeyword' => $request->input('searchKeyword'),
            'specializationCategories' => $request->input('specializationCategories'),
            'specializations' => $request->input('specializations'),
            'city' => $request->input('city'),
            'minSalary' => $request->input('minSalary'),
            'isSalary' => $request->input('isSalary'),
            'noExperience' => $request->input('noExperience'),
            'isPermanent' => $request->input('isPermanent', $request->input('is_permanent')),
            'isRemote' => $request->input('isRemote'),
            'paymentType' => $request->input('paymentType', $request->input('payment_type')),
            'publicTime' => $request->input('publicTime'),
            'updatedLast30Days' => $request->input('updatedLast30Days'),
            'sort' => $request->input('sort'),
            // «Рядом»: точка (геолокация или клик по карте) и радиус в км.
            'lat' => $request->input('lat'),
            'lng' => $request->input('lng'),
            'radius' => $request->input('radius'),
        ];

        $announcements = $this->announcementService->getAllActiveAnnouncements($filters)->withQueryString();

        $activeSpecializationIds = Announcement::query()
            ->recentActive()
            ->whereNotNull('specialization_id')
            ->distinct()
            ->pluck('specialization_id')
            ->toArray();

        $specializationCategories = SpecializationCategory::with(['specialization' => function ($query) use ($activeSpecializationIds) {
            $query->whereIn('id', $activeSpecializationIds);
        }])
            ->whereHas('specialization', function ($query) use ($activeSpecializationIds) {
                $query->whereIn('id', $activeSpecializationIds);
            })
            ->get();

        $specializationCategoriesData = [];
        foreach ($specializationCategories as $key => $category) {
            $specializationCategoriesData[$key] = [
                'value' => $category->id,
                'label' => $category->name,
            ];
            foreach ($category['specialization'] as $key2 => $specilzation) {
                $specializationCategoriesData[$key]['specializations'][$key2] = [
                    'value' => $specilzation->id,
                    'label' => $specilzation->name,
                ];
            }
        }
        $specializationCategories = $specializationCategories->toArray();
        //        $cities = Announcement::pluck('city')->unique()->filter();

        return Inertia::render('Announcements', [
            'announcements' => $announcements,
            'specializationCategories' => $specializationCategories,
            'specializationCategoriesData' => $specializationCategoriesData,
            'cities' => City::query()
                ->orderBy('order_id')
                ->whereIn('title', Announcement::query()
                    ->recentActive()
                    ->whereNotNull('city')
                    ->where('city', '!=', '')
                    ->distinct()
                    ->pluck('city')
                    ->toArray())
                ->pluck('title'),
            'nearbyPoints' => $this->announcementService->getNearbyPoints($filters),
            'nearbyRadii' => $this->announcementService->nearbyRadii(),
            'banners' => $bannerService->forPage('announcements'),
        ]);
    }

    public function show($id): mixed
    {
        $announcement = $this->announcementService->getAnnouncement($id);
        if (! $announcement) {
            return redirect()->back()->withErrors(['error' => __('messages.announcements.errors.not_found')]);
        }

        if (
            $announcement->status->value === AnnouncementStatus::ACTIVE->value ||
            (Auth::check() && Auth::user()->role_id === Roles::ADMIN->value)
        ) {
            $top_announcement = $this->announcementService->getFeaturedActiveAnnouncement('top', $announcement->id);
            $urgent_announcement = $this->announcementService->getFeaturedActiveAnnouncement('urgent', $announcement->id);
            $more_announcement = $this->announcementService->getAllActiveAnnouncementsWithout($announcement->id, $announcement->specialization_id);

            return Inertia::render('Announcement', [
                'announcement' => $announcement,
                // Неактивную вакансию видит только админ; /connect для неё отдаёт 404.
                'canRespond' => $announcement->status === AnnouncementStatus::ACTIVE,
                'top_announcement' => $top_announcement,
                'urgent_announcement' => $urgent_announcement,
                'more_announcement' => $more_announcement,
            ]);
        }

        return redirect('announcements');
    }

    public function create(): mixed
    {
        if (Auth::user()->role_id != 2) {
            $industries = Industry::all();
            $specializations = SpecializationCategory::with('specialization')->get();

            return Inertia::render('Company/CreateAnnouncement', [
                'industries' => $industries,
                'specializations' => $specializations,
            ]);
        } else {
            return redirect('/');
        }
    }

    public function store(AnnouncementCreateRequest $request)
    {
        $validated = $request->validated();
        $user = Auth::user();
        Log::info('Creating announcement with data:', $validated);

        try {
            $announcement = $this->announcementService->createAnnouncement(array_merge($validated, [
                'user_id' => $user->id,
                'status' => AnnouncementStatus::ON_MODERATION->value,
            ]));

            if (! empty($validated['location'])) {
                foreach ($validated['location'] as $location) {
                    if (blank($location['adress'] ?? null)) {
                        continue;
                    }

                    AnnouncementAdress::create([
                        'announcement_id' => $announcement->id,
                        'adress' => $location['adress'],
                        'latitude' => $location['latitude'] ?? null,
                        'longitude' => $location['longitude'] ?? null,
                    ]);
                }
            }

            if (! empty($validated['responsibility'])) {
                foreach ($validated['responsibility'] as $responsibility) {
                    AnnouncementResponsibility::create([
                        'announcement_id' => $announcement->id,
                        'responsibility' => $responsibility,
                    ]);
                }
            }

            if (! empty($validated['requirement'])) {
                foreach ($validated['requirement'] as $requirement) {
                    AnnouncementRequirement::create([
                        'announcement_id' => $announcement->id,
                        'requirement' => $requirement,
                    ]);
                }
            }

            if (! empty($validated['condition'])) {
                foreach ($validated['condition'] as $requirement) {
                    AnnouncementCondition::create([
                        'announcement_id' => $announcement->id,
                        'condition' => $requirement,
                    ]);
                }
            }

            Log::info('Announcement created successfully', ['announcement' => $announcement]);
            $this->notifyAdmin($announcement, $user);

            return redirect('/profile');
        } catch (Exception $e) {
            Log::error('Error creating announcement', ['exception' => $e]);

            return redirect()->back()->withErrors(['error' => 'An error occurred while creating the announcement'])->withInput();
        }
    }

    public function edit($id): mixed
    {
        $announcement = $this->announcementService->getAnnouncement($id);
        if ($announcement->status === AnnouncementStatus::BLOCKED) {
            return redirect(route('profile'))->withErrors(['error' => __('messages.announcements.errors.does_not_access_to_update')])->withInput();
        }
        $industries = Industry::all();
        $specializations = SpecializationCategory::with('specialization')->get();
        $user = Auth::user();

        if ($user && ($user->id == $announcement->user_id || $user->hasRole(Roles::ADMIN))) {
            // Владельцу номер нужен для префилла формы; по умолчанию он скрыт в модели.
            $announcement->makeVisible('phone');

            return Inertia::render('Company/UpdateAnnouncement', [
                'isAdmin' => $user->role_id === Roles::ADMIN->value,
                'announcement' => $announcement,
                'industries' => $industries,
                'specializations' => $specializations,
            ]);
        } else {
            return redirect('/');
        }
    }

    public function update(AnnouncementUpdateRequest $request, $id): Application|Redirector|RedirectResponse
    {
        $validated = $request->validated();

        try {
            $success = $this->announcementService->updateAnnouncement($id, array_merge($validated, [
                'status' => AnnouncementStatus::ON_MODERATION->value,
                // Изменённый текст проверяется заново: прежний таймер публикации отменяется.
                'publish_at' => null,
            ]));

            if ($success) {
                Log::info('Fetching existing related records for announcement', ['announcement_id' => $id]);

                // Delete existing related records
                AnnouncementAdress::where('announcement_id', $id)->delete();
                AnnouncementResponsibility::where('announcement_id', $id)->delete();
                AnnouncementRequirement::where('announcement_id', $id)->delete();
                AnnouncementCondition::where('announcement_id', $id)->delete();

                Log::info('Deleted existing related records');

                // Save new related data
                if (! empty($validated['location'])) {
                    Log::info('Saving new locations', ['locations' => $validated['location']]);
                    foreach ($validated['location'] as $location) {
                        if (blank($location['adress'] ?? null)) {
                            continue;
                        }

                        AnnouncementAdress::create([
                            'announcement_id' => $id,
                            'adress' => $location['adress'],
                            'latitude' => $location['latitude'] ?? null,
                            'longitude' => $location['longitude'] ?? null,
                        ]);
                    }
                }

                if (! empty($validated['responsibility'])) {
                    Log::info('Saving new responsibilities', ['responsibilities' => $validated['responsibility']]);
                    foreach ($validated['responsibility'] as $responsibility) {
                        AnnouncementResponsibility::create([
                            'announcement_id' => $id,
                            'responsibility' => $responsibility['responsibility'], // Access 'responsibility' as a string
                        ]);
                    }
                }

                if (! empty($validated['requirement'])) {
                    Log::info('Saving new requirements', ['requirements' => $validated['requirement']]);
                    foreach ($validated['requirement'] as $requirement) {
                        AnnouncementRequirement::create([
                            'announcement_id' => $id,
                            'requirement' => $requirement['requirement'], // Access 'requirement' as a string
                        ]);
                    }
                }

                if (! empty($validated['condition'])) {
                    Log::info('Saving new conditions', ['conditions' => $validated['condition']]);
                    foreach ($validated['condition'] as $condition) {
                        AnnouncementCondition::create([
                            'announcement_id' => $id,
                            'condition' => $condition['condition'], // Access 'condition' as a string
                        ]);
                    }
                }

                Log::info('All related records saved successfully for announcement', ['announcement_id' => $id]);
                $announcement = Announcement::find($id);
                $user = Auth::user();
                $this->notifyAdmin($announcement, $user);

                return redirect('/profile');
            }

            Log::warning('Update announcement failed', ['announcement_id' => $id]);
            throw new Exception('Failed to update announcement');
        } catch (Exception $e) {
            Log::error('Error updating announcement', ['exception' => $e->getMessage(), 'announcement_id' => $id]);

            return redirect()->back()->withErrors(['error' => 'An error occurred while updating the announcement'])->withInput();
        }
    }

    public function archive(AnnouncementArchiveRequest $request): mixed
    {
        $id = $request->validated('id');
        $reason = $request->validated('reason');

        if ($reason === 'republish') {
            $this->announcementService->updateAnnouncement($id, [
                'status' => AnnouncementStatus::ON_MODERATION->value,
            ]);

            return redirect('/profile');
        }

        $archiveReason = AnnouncementArchiveReason::from((int) $reason);

        $this->announcementService->updateAnnouncement($id, [
            'status' => AnnouncementStatus::ARCHIVED->value,
            'archive_reason' => $archiveReason->value,
            'archived_at' => now(),
        ]);

        return redirect('/profile');
    }

    public function republish(AnnouncementRepublishRequest $request): mixed
    {
        $id = $request->validated('id');
        try {
            $success = $this->announcementService->updateAnnouncement($id, [
                'status' => AnnouncementStatus::ON_MODERATION->value,
            ]);
            if ($success) {
                $announcement = Announcement::find($id);
                $user = Auth::user();
                $this->notifyAdmin($announcement, $user);

                return redirect('/profile');
            }

            throw new Exception('Failed to update announcement');
        } catch (Exception $e) {
            return redirect()->back()->withErrors(['error' => 'An error occurred while updating the announcement'])->withInput();
        }
    }

    public function delete($id): mixed
    {
        $announcement = $this->announcementService->getAnnouncement($id);
        /** @var User $user */
        $user = Auth::user();

        if ($user && ($user->id === $announcement->user_id || $user->role->name === 'admin')) {
            try {
                $success = $this->announcementService->deleteAnnouncement($id);
                if ($success) {
                    return redirect('/profile')->with('success', 'Announcement deleted successfully');
                }

                throw new Exception('Failed to delete announcement');
            } catch (Exception $e) {
                Log::error('Error deleting announcement', ['exception' => $e]);

                return redirect()->back()->withErrors(['error' => 'An error occurred while deleting the announcement']);
            }
        } else {
            return redirect('profile')->withErrors(['error' => __('messages.announcements.errors.does_not_access_to_delete')]);
        }
    }

    private function notifyAdmin(Announcement $announcement, User $user)
    {
        Log::info('Starting to notify admin about the new announcement.', ['announcement_id' => $announcement->id]);

        $admin = TelegramAdmin::orderBy('id')->first();

        if ($admin) {
            Log::info('Admin selected for notification.', ['admin_id' => $admin->id, 'admin_name' => $admin->name]);

            $message = "<b>Новое объявление ожидает одобрения</b>\n";
            $message .= '<i>Название компании:</i> '.$user->name."\n";
            $message .= '<i>Описание компании:</i> '.$user->description."\n";
            $message .= '<i>Заголовок:</i> '.$announcement->title."\n";
            $message .= '<i>График:</i> '.$announcement->work_time."\n";
            $message .= '<i>Город:</i> '.$announcement->city."\n";
            $message .= '<i>Адрес:</i> '.$announcement->location."\n";
            $message .= '<i>Описание:</i> '.$announcement->description."\n";
            $message .= '<i>Тип оплаты:</i> '.$announcement->payment_type."\n";
            $message .= '<i>Тип зарплаты:</i> '.$announcement->salary_type."\n";
            $message .= '<i>Зарплата:</i> '.$announcement->cost.$announcement->cost_min.$announcement->cost_max."\n";
            $message .= '<i>Номер телефона:</i> '.Auth::user()->phone."\n";
            $message .= 'https://jumystap.kz/announcement/'.$announcement->id."\n";

            try {
                $keyboard = Keyboard::make()
                    ->buttons([
                        Button::make('Принять')
                            ->action('accept')
                            ->param('id', $announcement->id)
                            ->param('chat_id', $admin->chat_id),
                        Button::make('Отклонить')
                            ->action('reject')
                            ->param('id', $announcement->id)
                            ->param('chat_id', $admin->chat_id),
                        Button::make('Принять, выложить в 9:00')
                            ->action('acceptMorning')
                            ->param('id', $announcement->id),
                    ])
                    ->chunk(2);

                Telegraph::chat($admin->chat_id)
                    ->message($message)
                    ->keyboard($keyboard)
                    ->send();

                Log::info('Notification sent successfully to admin.', ['admin_id' => $admin->id]);
            } catch (Exception $e) {
                Log::error('Failed to send notification to admin.', ['admin_id' => $admin->id, 'error' => $e->getMessage()]);

                return;
            }

            //            try {
            //                $admin->delete();
            //                TelegramAdmin::create([
            //                    'chat_id' => $admin->chat_id,
            //                    'name' => $admin->name,
            //                    'username' => $admin->username,
            //                ]);
            //                Log::info('Admin rotation completed.', ['admin_id' => $admin->id]);
            //            } catch (\Exception $e) {
            //                Log::error('Failed to rotate admin.', ['admin_id' => $admin->id, 'error' => $e->getMessage()]);
            //            }
        } else {
            Log::warning('No admin found for notification.');
        }
    }

    public function response(Request $request, int $announcement_id): SymfonyResponse
    {
        try {
            $url = $this->announcementService->respondToAnnouncement((int) $request->user()->id, $announcement_id);
        } catch (TooManyRequestsHttpException $e) {
            $this->activityMonitor->dailyLimitReached($request, 'responses');

            // Из интерфейса (Inertia) — обычная ошибка формы, её показывает уведомление;
            // иначе страница 429 открылась бы во всплывающем окне Inertia.
            if ($request->inertia()) {
                return back()->withErrors(['connect' => $e->getMessage()]);
            }

            throw $e;
        }

        // Inertia::location: для Inertia-запроса — 409 с X-Inertia-Location (клиент сам уйдёт
        // на внешний wa.me), для обычного запроса — редирект.
        return Inertia::location($url);
    }
}
