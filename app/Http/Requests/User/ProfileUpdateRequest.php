<?php

namespace App\Http\Requests\User;

use App\Enums\Roles;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    /** Заглушка или пусто — «почты нет»: иначе профиль без почты не сохранялся («почта уже занята»). */
    protected function prepareForValidation(): void
    {
        if (User::isNoEmail($this->input('email'))) {
            $this->merge(['email' => null]);
        }
    }

    public function authorize()
    {
        // Authorize the request (e.g., check if user is allowed to update)
        return true; // Adjust based on your authorization logic
    }

    public function rules(): array
    {
        $sixteenYearsAgo = Carbon::today()->subYears(16)->format('d.m.Y');

        $rules = [
            'role_id'               => ['required', Rule::enum(Roles::class)->only([Roles::EMPLOYER, Roles::EMPLOYEE, Roles::COMPANY])],
            // До 4 МБ (фото с телефона), на сервере уменьшается. SVG нельзя — в нём может быть скрипт.
            'avatar'                => 'nullable|file|max:4096|mimes:jpg,jpeg,png,webp',
            'name'                  => 'required|string|max:255',
            // Необязательна. Заглушка «почты нет» общая у тысяч соискателей — её не проверяем на уникальность.
            'email'                 => ['nullable', 'email', 'max:255', 'unique:users,email,' . $this->user()->id],
            'password'              => 'nullable|string|min:8|confirmed',
            'password_confirmation' => 'nullable',
        ];
        if ((int)request('role_id') === Roles::EMPLOYEE->value) {
            $additional = [
                'ipStatus1'     => 'nullable|in:no,yes',
                'ipStatus2'     => 'nullable|in:no,yes',
                'ipStatus3'     => 'nullable|in:no,yes',
                'date_of_birth' => [
                    'required',
                    'date',
                    'before:' . $sixteenYearsAgo,
                ],
            ];
        } else {
            $additional = [
                'description' => 'required|string|max:3000|min:50',
            ];
        }

        return array_merge($rules, $additional);
    }
}
