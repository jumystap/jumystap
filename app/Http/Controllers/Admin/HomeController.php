<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Roles;
use App\Helpers\TextHelper;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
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

        // Удалённая работа — отдельной строкой; города, удалённые из справочника (Актобе),
        // всё равно показываются по названию; прочее (свободный текст) — в «Другие города».
        $remoteLabel = 'Удалённая работа';
        $otherLabel  = 'Другие города';
        $cityRows    = $actualAnnouncements()
            ->selectRaw('
                CASE
                    WHEN announcements.work_time = ? OR announcements.city = ? THEN ?
                    WHEN announcements.city IN (SELECT title FROM cities) THEN announcements.city
                    ELSE ?
                END as city_name, count(*) as total
            ', [Announcement::REMOTE_WORK_TIME, Announcement::REMOTE_CITY, $remoteLabel, $otherLabel])
            ->groupBy('city_name')
            ->orderBy('total', 'DESC')
            ->orderBy('city_name')
            ->get();
        $announcementsByCities = $cityRows->whereNotIn('city_name', [$remoteLabel, $otherLabel])
            ->concat($cityRows->where('city_name', $remoteLabel))
            ->concat($cityRows->where('city_name', $otherLabel))
            ->values();

        // Сумма в объявлении: точная — в cost, «от» — в cost_min, «до» — в cost_max, диапазон — в обоих.
        // Нулевые и отрицательные суммы не учитываются; «за смену» — не месячная, в среднюю не входит.
        $positive = fn (string $column) => "CASE WHEN announcements.{$column} > 0 THEN announcements.{$column} END";
        [$cost, $costMin, $costMax] = [$positive('cost'), $positive('cost_min'), $positive('cost_max')];

        $combinedData = $actualAnnouncements()
            ->join('specializations', 'announcements.specialization_id', '=', 'specializations.id')
            ->join('specialization_categories', 'specializations.category_id', '=', 'specialization_categories.id')
            ->select(
                'specialization_categories.name_ru',
                DB::raw('count(announcements.id) as total'),
                DB::raw("
            AVG(
                CASE announcements.salary_type
                    WHEN 'exact' THEN COALESCE({$cost}, {$costMin}, {$costMax})
                    WHEN 'diapason' THEN COALESCE(({$costMin} + {$costMax}) / 2, {$costMin}, {$costMax})
                    WHEN 'min' THEN COALESCE({$costMin}, {$cost})
                    WHEN 'max' THEN COALESCE({$costMax}, {$cost})
                END
            ) as average_salary
        ")
            )
            ->groupBy('specialization_categories.id', 'specialization_categories.name_ru')
            ->orderBy('total', 'DESC')
            ->orderBy('specialization_categories.name_ru')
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
            'activeAnnouncementsCount'    => $actualAnnouncements()->count(),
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
