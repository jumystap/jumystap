<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Roles;
use App\Helpers\TextHelper;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\City;
use App\Models\Response;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HomeController extends Controller
{
    public function index(Request $request): Factory|View|Application
    {
        $search = $request->get('search', [
            'start_date' => null,
            'end_date'   => null,
        ]);

        $startDate = $search['start_date'] ? Carbon::parse($search['start_date'])->startOfDay() : null;
        $endDate   = $search['end_date'] ? Carbon::parse($search['end_date'])->endOfDay() : null;

        $excludedRoles = [Roles::ADMIN->value, Roles::MODERATOR->value];
        $employerRoles = [Roles::COMPANY->value, Roles::EMPLOYER->value];
        $employeeQuery = User::query()->where('role_id', Roles::EMPLOYEE->value);

        // Универсальный callback для фильтрации по дате
        $filterByDate = function ($query) use ($startDate, $endDate) {
            if ($startDate) {
                $query->where($query->qualifyColumn('created_at'), '>=', $startDate);
            }
            if ($endDate) {
                $query->where($query->qualifyColumn('created_at'), '<=', $endDate);
            }
        };

        // Таблицы считают только актуальные вакансии — те же, что видит сайт (recentActive),
        // созданные в выбранном периоде.
        $actualAnnouncements = fn () => Announcement::query()->recentActive()->tap($filterByDate);

        $announcementsByCities = $actualAnnouncements()
            ->select('city', DB::raw('count(*) as total'))
            ->whereIn('city', City::query()->pluck('title'))
            ->groupBy('city')
            ->orderBy('total', 'DESC')
            ->get();

        // Точная зарплата хранится в cost, диапазон — в cost_min/cost_max.
        $combinedData = $actualAnnouncements()
            ->join('specializations', 'announcements.specialization_id', '=', 'specializations.id')
            ->join('specialization_categories', 'specializations.category_id', '=', 'specialization_categories.id')
            ->select(
                'specialization_categories.name_ru',
                DB::raw('count(announcements.id) as total'),
                DB::raw("
            AVG(
                CASE
                    WHEN announcements.salary_type NOT IN ('diapason', 'exact') THEN NULL
                    WHEN announcements.salary_type = 'exact' AND announcements.cost IS NOT NULL THEN announcements.cost
                    WHEN announcements.cost_min IS NOT NULL AND announcements.cost_max IS NOT NULL THEN (announcements.cost_min + announcements.cost_max) / 2
                    WHEN announcements.cost_min IS NOT NULL THEN announcements.cost_min
                    WHEN announcements.cost_max IS NOT NULL THEN announcements.cost_max
                END
            ) as average_salary
        ")
            )
            ->groupBy('specialization_categories.id', 'specialization_categories.name_ru')
            ->orderBy('total', 'DESC')
            ->get()
            ->map(fn ($item) => [
                'name'           => $item->name_ru,
                'total'          => $item->total,
                'average_salary' => $item->average_salary !== null
                    ? TextHelper::numberFormat(round($item->average_salary))
                    : '—',
            ]);

        $data = [
            'usersCount'            => User::whereNotIn('role_id', $excludedRoles)->tap($filterByDate)->count(),
            'allEmployersCount'     => User::whereIn('role_id', $employerRoles)->tap($filterByDate)->count(),
            //            'employerCount'                  => User::where('role_id', Roles::EMPLOYER->value)->tap($filterByDate)->count(),
            //            'companyCount'                   => User::where('role_id', Roles::COMPANY->value)->tap($filterByDate)->count(),
            'allEmployeesCount'     => (clone $employeeQuery)->tap($filterByDate)->count(),
            'graduatesCount'        => (clone $employeeQuery)->where('is_graduate', true)->tap($filterByDate)->count(),
            //            'nonGraduatesCount'              => (clone $employeeQuery)->where('is_graduate', false)->tap($filterByDate)->count(),
            'registeredTodayCount'  => User::whereNotIn('role_id', $excludedRoles)
                ->whereDate('created_at', today())
                ->count(),
            'announcementsCount'    => Announcement::query()
                ->tap($filterByDate)->count(),
            'announcementsTodayCount' => Announcement::query()
                ->whereDate('created_at', today())
                ->count(),
            'activeAnnouncementsCount'    => Announcement::query()
                ->recentActive()
                ->tap($filterByDate)
                ->count(),
            'responsesCount'        => Response::whereNotNull('announcement_id')->tap($filterByDate)->count(),
            'responsesTodayCount'   => Response::whereNotNull('announcement_id')
                ->whereDate('created_at', today())
                ->count(),
            'announcementsByCities' => $announcementsByCities,
            'combinedData'          => $combinedData
        ];

        session()->flash('success', __('Страница успешно загружена!'));
        return view('admin.home', compact('data', 'search'));
    }

}
