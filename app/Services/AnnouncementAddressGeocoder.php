<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\AnnouncementAdress;
use Closure;
use Illuminate\Support\Collection;

/**
 * Проставляет координаты адресам вакансий, созданных до 2 октября 2026, когда точка на карте ещё
 * не была обязательной. Без них такие вакансии не попадают в фильтр «Рядом».
 */
class AnnouncementAddressGeocoder
{
    /**
     * Точные объекты. Улицу, район и город не берём: метка в центре улицы или города дала бы
     * «работу рядом» за несколько километров от настоящего места.
     */
    private const PRECISE_KINDS = ['house', 'entrance', 'metro', 'airport', 'railway_station', 'station', 'other'];

    public function __construct(private readonly YandexGeocoderService $geocoder) {}

    /**
     * Адреса актуальных вакансий без точки, которые ещё не пробовали (удалёнка и пустые — мимо).
     * Вакансия, вернувшаяся из архива без правок, попадёт сюда снова: её адреса не пробовали,
     * пока она была неактивна.
     */
    public function pending(int $limit): Collection
    {
        return AnnouncementAdress::query()
            ->whereNull('latitude')
            ->whereNull('geocode_attempted_at')
            ->where('adress', '!=', '')
            ->whereIn('announcement_id', Announcement::query()
                ->recentActive()
                ->whereNotNull('city')
                ->whereNotIn('city', ['', Announcement::REMOTE_CITY])
                // Не whereNot(remote()): при пустом графике NOT(NULL) отбросил бы вакансию.
                ->where(fn ($query) => $query->whereNull('work_time')->orWhere('work_time', '!=', Announcement::REMOTE_WORK_TIME))
                ->select('id'))
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Геокодирует адреса по одному и отмечает каждый как опробованный — найденный или нет.
     * $report получает (адрес, результат|null, причина пропуска). Возвращает false, если геокодер
     * перестал отвечать (лимит, ключ): дальше нет смысла жечь запросы, а текущий адрес остаётся
     * неотмеченным и уйдёт в следующий запуск.
     */
    public function geocode(Collection $addresses, bool $dryRun, Closure $report): bool
    {
        $cities = Announcement::query()
            ->whereIn('id', $addresses->pluck('announcement_id')->unique())
            ->pluck('city', 'id');

        foreach ($addresses as $address) {
            $city = trim((string) $cities[$address->announcement_id]);
            $results = $this->geocoder->search("{$city}, {$address->adress}", null, 'ru_RU', 1);

            if ($results === null) {
                return false;
            }

            $result = $results[0] ?? null;
            $reason = match (true) {
                $result === null => 'не найден',
                ! in_array($result['kind'], self::PRECISE_KINDS, true) => "неточно ({$result['kind']})",
                // Город в запросе геокодер может проигнорировать и найти одноимённую улицу в другом.
                ! str_contains(mb_strtolower($result['full']), mb_strtolower($city)) => "другой город: {$result['full']}",
                default => null,
            };

            if (! $dryRun) {
                $address->update($reason === null
                    ? ['latitude' => $result['latitude'], 'longitude' => $result['longitude'], 'geocode_attempted_at' => now()]
                    : ['geocode_attempted_at' => now()]);
            }

            $report($address, $reason === null ? $result : null, $reason);
        }

        return true;
    }
}
