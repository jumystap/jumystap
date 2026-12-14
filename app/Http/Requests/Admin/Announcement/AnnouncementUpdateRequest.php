<?php

namespace App\Http\Requests\Admin\Announcement;

use App\Enums\AnnouncementStatus;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AnnouncementUpdateRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Блокировка или архив отменяют отложенную публикацию: время из формы (она подставляет
     * сохранённое) не мешает сменить статус.
     */
    protected function prepareForValidation(): void
    {
        $status = AnnouncementStatus::tryFrom((int) $this->input('status'));

        if (in_array($status, [AnnouncementStatus::BLOCKED, AnnouncementStatus::ARCHIVED], true)) {
            $this->merge(['publish_at' => null]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        return [
            'title' => 'required|max:255',
            'status' => 'required|int',
            'publish' => 'nullable',
            'is_top' => 'nullable',
            'is_urgent' => 'nullable',
            'is_permanent' => 'nullable|boolean',
            // Отложенная публикация — только для ещё не опубликованной вакансии.
            'publish_at' => [
                'nullable',
                'date',
                // Только новое время: уже назначенное могло наступить, пока планировщик не отработал.
                Rule::when($this->publishAtChanged(), 'after:now'),
                Rule::prohibitedIf(fn () => $this->route('announcement')?->status === AnnouncementStatus::ACTIVE),
            ],
        ];
    }

    /**
     * @return array
     */
    public function messages()
    {
        return [
            'publish_at.after' => 'Время публикации должно быть в будущем.',
            'publish_at.prohibited' => 'Вакансия уже опубликована.',
        ];
    }

    private function publishAtChanged(): bool
    {
        $stored = $this->route('announcement')?->publish_at;
        $input = $this->input('publish_at');

        if (! $stored || ! is_string($input) || strtotime($input) === false) {
            return true;
        }

        return Carbon::parse($input)->format('Y-m-d H:i') !== $stored->format('Y-m-d H:i');
    }

    /**
     * @return array
     */
    public function attributes()
    {
        return [
            'title' => sprintf('«%s»', trans('Наименование')),
            'status' => sprintf('«%s»', trans('Статус')),
            'publish_at' => sprintf('«%s»', trans('Опубликовать в')),
        ];
    }
}
