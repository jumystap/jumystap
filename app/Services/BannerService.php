<?php

namespace App\Services;

use App\Enums\BannerAction;
use App\Enums\BannerKind;
use App\Enums\BannerTheme;
use App\Models\Banner;
use App\Repositories\BannerRepository;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Laravel\Facades\Image;

class BannerService
{
    private const DISK = 'public';

    private const DIRECTORY = 'banners';

    /**
     * Наибольший размер загрузки [ширина, высота]: больше на баннере не видно, а лишние мегабайты
     * тормозили бы карусель на мобильном интернете. Меньшие картинки не растягиваем.
     */
    private const MAX_SIZE = [
        'illustration' => [800, 800],
        'image_mobile_ru' => [1080, 1080],
        'image_mobile_kz' => [1080, 1080],
        'image_desktop_ru' => [1600, 1600],
        'image_desktop_kz' => [1600, 1600],
    ];

    /** Тип по содержимому файла → расширение для запасного пути (загрузка, которую GD не прочёл). */
    private const EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function __construct(private readonly BannerRepository $bannerRepository) {}

    public function paginateForAdmin(): LengthAwarePaginator
    {
        return $this->bannerRepository->paginateForAdmin();
    }

    /**
     * Баннеры страницы для фронта. Конструктор: казахские тексты необязательны — без них русские.
     * Картинка: без казахской — русская, без картинки для компьютера баннер там не показывается.
     *
     * @return array<int, array<string, mixed>>
     */
    public function forPage(string $placement): array
    {
        return $this->bannerRepository->visibleOn($placement)
            ->map(fn (Banner $banner) => [
                'id' => $banner->id,
                'title' => $banner->title,
                'kind' => $banner->kind->value,
                'action' => $banner->action->value,
                'url' => $banner->action === BannerAction::LINK ? $banner->url : null,
                'newTab' => $banner->action === BannerAction::LINK && $banner->open_in_new_tab,
            ] + ($banner->kind === BannerKind::CONSTRUCTOR ? $this->constructorPayload($banner) : $this->imagePayload($banner)))
            ->values()
            ->all();
    }

    /** То же, что видит сайт, — для предпросмотра в админке. */
    public function constructorPayload(Banner $banner): array
    {
        $content = [];

        foreach (['ru', 'kz'] as $lang) {
            foreach (['headline', 'text', 'button'] as $field) {
                $content[$lang][$field] = $banner->{"{$field}_{$lang}"} ?: $banner->{"{$field}_ru"};
            }
        }

        return [
            'content' => $content,
            'colors' => $banner->resolvedColors(),
            'illustration' => $this->url($banner->illustration),
        ];
    }

    private function imagePayload(Banner $banner): array
    {
        return [
            'mobile' => [
                'ru' => $this->url($banner->image_mobile_ru),
                'kz' => $this->url($banner->image_mobile_kz ?? $banner->image_mobile_ru),
            ],
            'desktop' => $banner->image_desktop_ru || $banner->image_desktop_kz ? [
                'ru' => $this->url($banner->image_desktop_ru),
                'kz' => $this->url($banner->image_desktop_kz ?? $banner->image_desktop_ru),
            ] : null,
        ];
    }

    /**
     * @param  array<string, UploadedFile>  $files  новые файлы по полям Banner::FILE_FIELDS
     */
    public function create(array $data, array $files): Banner
    {
        $stored = $this->storeFiles($files);

        try {
            return Banner::query()->create(array_merge($this->normalize($data), $stored));
        } catch (\Throwable $e) {
            Storage::disk(self::DISK)->delete(array_values($stored));

            throw $e;
        }
    }

    /**
     * @param  array<string, UploadedFile>  $files  новые файлы — заменяют прежние
     * @param  array<int, string>  $remove  необязательные файлы, которые убрать
     */
    public function update(Banner $banner, array $data, array $files, array $remove = []): Banner
    {
        $stored = $this->storeFiles($files);
        $obsolete = [];

        foreach (Banner::FILE_FIELDS as $field) {
            $replaced = array_key_exists($field, $stored);
            // Русскую картинку для телефона убрать нельзя — только заменить.
            $removed = $field !== 'image_mobile_ru' && in_array($field, $remove, true) && ! $replaced;

            if (($replaced || $removed) && $banner->{$field}) {
                $obsolete[] = $banner->{$field};
            }

            if ($removed) {
                $stored[$field] = null;
            }
        }

        try {
            DB::transaction(fn () => $banner->update(array_merge($this->normalize($data), $stored)));
        } catch (\Throwable $e) {
            Storage::disk(self::DISK)->delete(array_values(array_filter($stored)));

            throw $e;
        }

        // Старые файлы — только после сохранения: иначе при ошибке баннер остался бы без картинки.
        $this->deleteFiles($obsolete);

        return $banner;
    }

    public function delete(Banner $banner): void
    {
        $files = array_values(array_filter($banner->only(Banner::FILE_FIELDS)));

        $banner->delete();
        $this->deleteFiles($files);
    }

    /** «/images/…» — статичная картинка сайта (стартовые баннеры), остальное — файл на диске public. */
    public function url(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return str_starts_with($path, '/') ? $path : Storage::disk(self::DISK)->url($path);
    }

    /** Статичные картинки сайта не удаляем — это не загрузки. */
    private function deleteFiles(array $paths): void
    {
        Storage::disk(self::DISK)->delete(array_values(array_filter($paths, fn ($path) => $path && ! str_starts_with($path, '/'))));
    }

    private function storeFiles(array $files): array
    {
        $stored = [];

        foreach (Banner::FILE_FIELDS as $field) {
            if (($files[$field] ?? null) instanceof UploadedFile) {
                [$contents, $extension] = $this->optimize($files[$field], $field);
                $path = self::DIRECTORY.'/'.Str::random(40).'.'.$extension;
                Storage::disk(self::DISK)->put($path, $contents);
                $stored[$field] = $path;
            }
        }

        return $stored;
    }

    /**
     * Уменьшает и пересжимает загрузку. WebP — если GD собран с ним (в Docker-образе — нет),
     * иначе PNG для иллюстрации (прозрачный фон) и JPEG для готовой картинки.
     *
     * @return array{0: string, 1: string} содержимое и расширение
     */
    private function optimize(UploadedFile $file, string $field): array
    {
        [$width, $height] = self::MAX_SIZE[$field];

        try {
            $image = Image::read($file)->scaleDown(width: $width, height: $height);
        } catch (\Throwable) {
            // GD без WebP не читает и WebP-загрузку: сохраняем как есть — валидация уже пропустила
            // только jpg/png/webp до 3 МБ. Расширение — по содержимому и только из разрешённых, не из
            // имени, присланного браузером: иначе «x.php» сохранился бы как .php и nginx отдал бы его
            // на выполнение.
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());

            return [$file->get(), self::EXTENSIONS[$mime] ?? 'img'];
        }

        if (function_exists('imagewebp')) {
            return [(string) $image->toWebp(85), 'webp'];
        }

        return $field === 'illustration'
            ? [(string) $image->toPng(), 'png']
            : [(string) $image->toJpeg(85), 'jpg'];
    }

    private function normalize(array $data): array
    {
        $isLink = ($data['action'] ?? null) === BannerAction::LINK->value;
        $theme = $data['theme'] ?? BannerTheme::ORANGE->value;
        $text = fn (string $key) => filled($data[$key] ?? null) ? trim($data[$key]) : null;

        return [
            'title' => $data['title'],
            'kind' => $data['kind'],
            'headline_ru' => $text('headline_ru'),
            'headline_kz' => $text('headline_kz'),
            'text_ru' => $text('text_ru'),
            'text_kz' => $text('text_kz'),
            'button_ru' => $text('button_ru'),
            'button_kz' => $text('button_kz'),
            'theme' => $theme,
            // Свои цвета храним только у темы «Свои цвета», чтобы не путать с цветами темы.
            'colors' => $theme === BannerTheme::CUSTOM->value
                ? array_map('strtolower', array_intersect_key($data['colors'] ?? [], array_flip(BannerTheme::COLOR_KEYS)))
                : null,
            'action' => $data['action'],
            // Ссылка нужна только переходу; у встроенных действий не храним, чтобы не путать.
            'url' => $isLink ? $data['url'] : null,
            'open_in_new_tab' => $isLink && ! empty($data['open_in_new_tab']),
            'show_on_home' => ! empty($data['show_on_home']),
            'show_on_announcements' => ! empty($data['show_on_announcements']),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => ! empty($data['is_active']),
            // Из datetime-local («2026-12-20T09:00»), время — по APP_TIMEZONE.
            'starts_at' => filled($data['starts_at'] ?? null) ? Carbon::parse($data['starts_at']) : null,
            'ends_at' => filled($data['ends_at'] ?? null) ? Carbon::parse($data['ends_at']) : null,
        ];
    }
}
