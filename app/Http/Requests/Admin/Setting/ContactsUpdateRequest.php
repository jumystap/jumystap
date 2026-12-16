<?php

namespace App\Http\Requests\Admin\Setting;

use App\Enums\Roles;
use Illuminate\Foundation\Http\FormRequest;

class ContactsUpdateRequest extends FormRequest
{
    /** Контакты видны на всём сайте — менять их может только админ. */
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasRole(Roles::ADMIN);
    }

    public function rules(): array
    {
        $url = ['required', 'string', 'max:255', 'url:https,http'];

        return [
            'telegram_url' => $url,
            'instagram_url' => $url,
            'youtube_url' => $url,
            // Из номера собираются tel: и wa.me — нужен полный номер с кодом страны (+7 и 10 цифр).
            'support_phone' => ['required', 'string', 'max:32', 'regex:/^\+?[\d\s()\-]+$/', function ($attribute, $value, $fail) {
                if (strlen(preg_replace('/\D+/', '', (string) $value)) !== 11) {
                    $fail('Номер нужен полностью, с кодом страны: +7 707 221 31 31.');
                }
            }],
            'support_email' => ['required', 'email', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return [
            'telegram_url' => '«Telegram-канал с вакансиями»',
            'instagram_url' => '«Instagram JOLTAP»',
            'youtube_url' => '«YouTube-канал»',
            'support_phone' => '«Телефон поддержки»',
            'support_email' => '«Email поддержки»',
        ];
    }
}
