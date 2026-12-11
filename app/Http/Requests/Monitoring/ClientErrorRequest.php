<?php

namespace App\Http\Requests\Monitoring;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Ошибка из браузера (resources/js/utils/errorReporter.js). Размеры полей там же обрезаются.
 */
class ClientErrorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', 'in:error,rejection,inertia_invalid,http'],
            'message' => ['required', 'string', 'max:1000'],
            'source' => ['nullable', 'string', 'max:500'],
            'line' => ['nullable', 'integer'],
            'column' => ['nullable', 'integer'],
            'stack' => ['nullable', 'string', 'max:4000'],
            'url' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
