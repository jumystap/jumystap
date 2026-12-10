<?php

use App\Enums\AnnouncementStatus;
use App\Enums\Roles;
use App\Models\Announcement;
use App\Models\AnnouncementCondition;
use App\Models\AnnouncementRequirement;
use App\Models\AnnouncementResponsibility;
use App\Models\User;

// Блоки «Требования», «Обязанности», «Условия труда»: до 2500 символов (было 1000).
// Кириллица — лимит в символах, а 2500 символов не поместились бы в старый varchar(2000).

function sectionText(int $length): string
{
    return str_repeat('ж', $length);
}

function sectionCreatePayload(string $text): array
{
    // Ровно то, что шлёт Company/CreateAnnouncement.jsx (удалёнка — без адреса).
    return [
        'type_kz' => 'Бос орын', 'type_ru' => 'Вакансия', 'title' => 'Кассир', 'description' => 'описание',
        'payment_type' => 'Ежемесячная оплата', 'salary_type' => 'min', 'cost_min' => 150000,
        'status' => AnnouncementStatus::ACTIVE->value, 'city' => 'Дистанционное', 'location' => [],
        'specialization_id' => 1, 'education' => 'Не требуется',
        'requirement' => [$text], 'responsibility' => [$text], 'condition' => [$text],
    ];
}

function sectionUpdatePayload(string $text): array
{
    // Ровно то, что шлёт Company/UpdateAnnouncement.jsx: блоки — объекты с полем.
    return array_merge(sectionCreatePayload($text), [
        'requirement' => [['requirement' => $text]],
        'responsibility' => [['responsibility' => $text]],
        'condition' => [['condition' => $text]],
    ]);
}

test('the limit is 2500 characters', function () {
    expect(Announcement::SECTION_MAX_LENGTH)->toBe(2500);
});

test('a vacancy is created with 2500-character sections stored in full', function () {
    $employer = User::factory()->role(Roles::EMPLOYER)->create();
    $text = sectionText(2500);

    $this->actingAs($employer)
        ->post('/announcements/store', sectionCreatePayload($text))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $vacancy = Announcement::query()->where('user_id', $employer->id)->latest('id')->firstOrFail();

    expect(AnnouncementRequirement::where('announcement_id', $vacancy->id)->value('requirement'))->toBe($text)
        ->and(AnnouncementResponsibility::where('announcement_id', $vacancy->id)->value('responsibility'))->toBe($text)
        ->and(AnnouncementCondition::where('announcement_id', $vacancy->id)->value('condition'))->toBe($text);
});

test('creating rejects sections longer than 2500 characters', function () {
    $employer = User::factory()->role(Roles::EMPLOYER)->create();

    $this->actingAs($employer)
        ->post('/announcements/store', sectionCreatePayload(sectionText(2501)))
        ->assertSessionHasErrors(['requirement.0', 'responsibility.0', 'condition.0']);

    expect(Announcement::query()->where('user_id', $employer->id)->exists())->toBeFalse();
});

test('a vacancy is edited with 2500-character sections stored in full', function () {
    $employer = User::factory()->role(Roles::EMPLOYER)->create();
    $vacancy = Announcement::factory()->create(['user_id' => $employer->id]);
    $text = sectionText(2500);

    $this->actingAs($employer)
        ->put("/announcements/{$vacancy->id}", sectionUpdatePayload($text))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(AnnouncementRequirement::where('announcement_id', $vacancy->id)->value('requirement'))->toBe($text)
        ->and(AnnouncementResponsibility::where('announcement_id', $vacancy->id)->value('responsibility'))->toBe($text)
        ->and(AnnouncementCondition::where('announcement_id', $vacancy->id)->value('condition'))->toBe($text);
});

test('editing rejects sections longer than 2500 characters', function () {
    $employer = User::factory()->role(Roles::EMPLOYER)->create();
    $vacancy = Announcement::factory()->create(['user_id' => $employer->id]);

    $this->actingAs($employer)
        ->put("/announcements/{$vacancy->id}", sectionUpdatePayload(sectionText(2501)))
        ->assertSessionHasErrors([
            'requirement.0.requirement',
            'responsibility.0.responsibility',
            'condition.0.condition',
        ]);
});
