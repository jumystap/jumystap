<?php

namespace App\Services;

use App\Enums\FooterLinkIcon;
use App\Models\FooterLink;
use App\Repositories\FooterLinkRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class FooterLinkService
{
    /** Футер на каждой странице, кэш на проде — в базе: держим список одним ключом. */
    private const CACHE_KEY = 'footer_links';

    public function __construct(
        private readonly FooterLinkRepository $footerLinkRepository,
        private readonly SiteContactsService $siteContactsService,
    ) {}

    public function allForAdmin(): Collection
    {
        return $this->footerLinkRepository->allForAdmin();
    }

    /**
     * Для фронта (общий prop footerLinks). Пустая ссылка у Telegram/WhatsApp/Instagram/YouTube/телефона/
     * почты берётся из «Контактов и соцсетей» — в момент запроса, поэтому их правка сразу видна и в футере.
     *
     * @return array<int, array{id: int, icon: string, title: array{ru: string, kz: string}, url: string, external: bool}>
     */
    public function forFrontend(): array
    {
        try {
            $rows = Cache::rememberForever(self::CACHE_KEY, fn () => $this->footerLinkRepository->active()
                ->map(fn (FooterLink $link) => $link->only(['id', 'title_ru', 'title_kz', 'url']) + ['icon' => $link->icon->value])
                ->all());
        } catch (\Throwable) {
            return [];
        }

        $contacts = $this->siteContactsService->forFrontend();

        return collect($rows)
            ->map(function (array $row) use ($contacts) {
                $icon = FooterLinkIcon::from($row['icon']);
                $url = $row['url'] ?: ($icon->contactKey() ? $contacts[$icon->contactKey()] : null);

                if ($icon === FooterLinkIcon::EMAIL && $url && ! str_starts_with($url, 'mailto:')) {
                    $url = 'mailto:'.$url;
                }

                return $url ? [
                    'id' => $row['id'],
                    'icon' => $icon->value,
                    'title' => ['ru' => $row['title_ru'], 'kz' => $row['title_kz']],
                    'url' => $url,
                    'external' => str_starts_with($url, 'http'),
                ] : null;
            })
            ->filter()
            ->values()
            ->all();
    }

    public function create(array $data): FooterLink
    {
        $link = FooterLink::query()->create($this->normalize($data));
        Cache::forget(self::CACHE_KEY);

        return $link;
    }

    public function update(FooterLink $link, array $data): void
    {
        $link->update($this->normalize($data));
        Cache::forget(self::CACHE_KEY);
    }

    public function delete(FooterLink $link): void
    {
        $link->delete();
        Cache::forget(self::CACHE_KEY);
    }

    private function normalize(array $data): array
    {
        return [
            'title_ru' => trim($data['title_ru']),
            'title_kz' => trim($data['title_kz']),
            'icon' => $data['icon'],
            'url' => filled($data['url'] ?? null) ? trim($data['url']) : null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => ! empty($data['is_active']),
        ];
    }
}
