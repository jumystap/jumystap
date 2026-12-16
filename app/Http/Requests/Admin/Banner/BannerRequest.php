<?php

namespace App\Http\Requests\Admin\Banner;

use App\Enums\BannerAction;
use App\Enums\BannerKind;
use App\Enums\BannerTheme;
use App\Enums\Roles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BannerRequest extends FormRequest
{
    /** До 3 МБ: картинку грузят по мобильному интернету. */
    private const IMAGE_RULES = ['image', 'mimes:jpg,jpeg,png,webp', 'max:3072'];

    public function authorize(): bool
    {
        return (bool) $this->user()?->hasRole(Roles::ADMIN);
    }

    public function rules(): array
    {
        $isConstructor = $this->input('kind') === BannerKind::CONSTRUCTOR->value;
        $isImage = $this->input('kind') === BannerKind::IMAGE->value;
        // Картинку для телефона загружают, только если её ещё нет (при правке — только замена).
        $needsMobileImage = $isImage && ! $this->route('banner')?->image_mobile_ru;
        $color = ['nullable', Rule::requiredIf($this->input('theme') === BannerTheme::CUSTOM->value), 'regex:/^#[0-9a-fA-F]{6}$/'];

        return [
            'title' => ['required', 'string', 'max:255'],
            'kind' => ['required', Rule::enum(BannerKind::class)],

            // Конструктор: казахские тексты необязательны — без них показываются русские.
            'headline_ru' => [Rule::requiredIf($isConstructor), 'nullable', 'string', 'max:160'],
            'headline_kz' => ['nullable', 'string', 'max:160'],
            'text_ru' => ['nullable', 'string', 'max:300'],
            'text_kz' => ['nullable', 'string', 'max:300'],
            'button_ru' => ['nullable', 'string', 'max:60'],
            'button_kz' => ['nullable', 'string', 'max:60'],
            'theme' => [Rule::requiredIf($isConstructor), 'nullable', Rule::enum(BannerTheme::class)],
            'colors' => ['nullable', 'array'],
            ...collect(BannerTheme::COLOR_KEYS)->mapWithKeys(fn ($key) => ["colors.{$key}" => $color])->all(),
            // SVG не принимаем: в нём может быть скрипт, а файл отдаётся с нашего домена.
            'illustration' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],

            // Готовая картинка.
            'image_mobile_ru' => [$needsMobileImage ? 'required' : 'nullable', ...self::IMAGE_RULES],
            'image_mobile_kz' => ['nullable', ...self::IMAGE_RULES],
            'image_desktop_ru' => ['nullable', ...self::IMAGE_RULES],
            'image_desktop_kz' => ['nullable', ...self::IMAGE_RULES],
            'remove_images' => ['nullable', 'array'],
            'remove_images.*' => [Rule::in(['image_mobile_kz', 'image_desktop_ru', 'image_desktop_kz', 'illustration'])],

            'action' => ['required', Rule::enum(BannerAction::class)],
            // Только http(s) или путь на нашем сайте: «javascript:» и подобное не пропускаем.
            'url' => ['nullable', 'required_if:action,'.BannerAction::LINK->value, 'string', 'max:2048', 'regex:#^(https?://|/)#i'],
            'open_in_new_tab' => ['nullable', 'boolean'],
            'show_on_home' => ['nullable', 'boolean'],
            'show_on_announcements' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ];
    }

    public function messages(): array
    {
        return [
            'url.required_if' => 'Укажите ссылку, куда ведёт баннер.',
            'url.regex' => 'Ссылка должна начинаться с https:// или / (страница сайта).',
            'headline_ru.required' => 'Напишите заголовок баннера (на русском).',
            'image_mobile_ru.required' => 'Загрузите картинку для телефона (русская версия).',
            'colors.*.required' => 'Для своих цветов заполните все цвета.',
            'colors.*.regex' => 'Цвет — в формате #rrggbb.',
            'ends_at.after_or_equal' => 'Окончание показа не может быть раньше начала.',
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => '«Название»',
            'headline_ru' => '«Заголовок (рус)»',
            'headline_kz' => '«Заголовок (каз)»',
            'text_ru' => '«Описание (рус)»',
            'text_kz' => '«Описание (каз)»',
            'button_ru' => '«Кнопка (рус)»',
            'button_kz' => '«Кнопка (каз)»',
            'theme' => '«Тема»',
            'illustration' => '«Иллюстрация»',
            'image_mobile_ru' => '«Телефон, русский»',
            'image_mobile_kz' => '«Телефон, казахский»',
            'image_desktop_ru' => '«Компьютер, русский»',
            'image_desktop_kz' => '«Компьютер, казахский»',
            'action' => '«При нажатии»',
            'url' => '«Ссылка»',
            'starts_at' => '«Показывать с»',
            'ends_at' => '«Показывать по»',
        ];
    }
}
