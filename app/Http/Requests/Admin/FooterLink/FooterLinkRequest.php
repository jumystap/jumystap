<?php

namespace App\Http\Requests\Admin\FooterLink;

use App\Enums\FooterLinkIcon;
use App\Enums\Roles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FooterLinkRequest extends FormRequest
{
    /** Футер виден на всём сайте — менять может только админ. */
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasRole(Roles::ADMIN);
    }

    public function rules(): array
    {
        return [
            'title_ru' => ['required', 'string', 'max:120'],
            'title_kz' => ['required', 'string', 'max:120'],
            'icon' => ['required', Rule::enum(FooterLinkIcon::class)],
            // Без ссылки — только иконки, у которых она берётся из «Контактов и соцсетей».
            // Схемы — http(s), tel:, mailto: или путь на сайте; «javascript:» не пропускаем.
            'url' => [
                Rule::requiredIf(! in_array($this->input('icon'), FooterLinkIcon::withContactFallback(), true)),
                'nullable', 'string', 'max:2048', 'regex:#^(https?://|tel:|mailto:|/)#i',
            ],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'url.required' => 'Для этой иконки укажите ссылку.',
            'url.regex' => 'Ссылка должна начинаться с https://, tel:, mailto: или / (страница сайта).',
        ];
    }

    public function attributes(): array
    {
        return [
            'title_ru' => '«Название (рус)»',
            'title_kz' => '«Название (каз)»',
            'icon' => '«Иконка»',
            'url' => '«Ссылка»',
        ];
    }
}
