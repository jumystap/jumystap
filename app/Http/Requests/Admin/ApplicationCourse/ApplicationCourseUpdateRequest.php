<?php

namespace App\Http\Requests\Admin\ApplicationCourse;

use Illuminate\Foundation\Http\FormRequest;

class ApplicationCourseUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name_ru' => 'required|string|max:255',
            'name_kz' => 'required|string|max:255',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'nullable|boolean',
        ];
    }

    public function attributes(): array
    {
        return [
            'name_ru' => 'Название (рус)',
            'name_kz' => 'Название (каз)',
            'sort_order' => 'Порядок',
        ];
    }
}
