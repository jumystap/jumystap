<?php

use App\Enums\AnnouncementStatus;
use App\Enums\Roles;
use App\Models\Announcement;
use App\Models\AnnouncementHistory;
use App\Models\TelegramAdmin;
use App\Models\User;
use App\Services\AnnouncementService;
use DefStudio\Telegraph\Facades\Telegraph;
use DefStudio\Telegraph\Models\TelegraphBot;

// Отложенная публикация: модератор принимает вакансию и назначает время (по умолчанию 9 утра),
// до тех пор она на модерации; app:announcements:publish-scheduled выкладывает её раз в минуту.

beforeEach(function () {
    $this->travelTo(now(config('app.timezone'))->setTime(15, 30));
});

function scheduledVacancy(array $attributes = []): Announcement
{
    return Announcement::factory()->create(array_merge(['status' => AnnouncementStatus::ON_MODERATION->value], $attributes));
}

function adminSavesVacancy(Announcement $vacancy, array $override = [])
{
    $admin = User::factory()->role(Roles::ADMIN)->create();

    return test()->actingAs($admin)->put(route('admin.announcements.update', $vacancy), array_merge([
        'title' => $vacancy->title,
        'status' => AnnouncementStatus::ACTIVE->value,
    ], $override));
}

function pressVacancyButton(string $action, int $vacancyId, string $chatId)
{
    return test()->postJson('/telegraph/fake-token/webhook', [
        'update_id' => random_int(1, 999999),
        'callback_query' => [
            'id' => (string) random_int(1, 999999),
            'from' => ['id' => 42, 'is_bot' => false, 'first_name' => 'Айгерим', 'username' => 'aigerim'],
            'message' => [
                'message_id' => 10,
                'date' => now()->timestamp,
                'chat' => ['id' => (int) $chatId, 'type' => 'group', 'title' => 'Модерация'],
                'text' => 'Новое объявление ожидает одобрения',
            ],
            'data' => "action:{$action};id:{$vacancyId}",
        ],
    ]);
}

test('the next morning is today before 9 and tomorrow after', function () {
    $service = app(AnnouncementService::class);

    $this->travelTo(now()->setTime(8, 10));
    expect($service->nextMorningPublication()->format('Y-m-d H:i'))->toBe(now()->format('Y-m-d').' 09:00');

    $this->travelTo(now()->setTime(9, 0));
    expect($service->nextMorningPublication()->format('Y-m-d H:i'))->toBe(now()->addDay()->format('Y-m-d').' 09:00');
});

test('the command publishes only moderated vacancies whose time has come', function () {
    $due = scheduledVacancy(['publish_at' => now()->subMinute(), 'published_at' => null]);
    $later = scheduledVacancy(['publish_at' => now()->addHour()]);
    $unscheduled = scheduledVacancy();
    $blocked = scheduledVacancy(['status' => AnnouncementStatus::BLOCKED->value, 'publish_at' => now()->subMinute()]);

    $this->artisan('app:announcements:publish-scheduled')
        ->expectsOutputToContain('Published announcements: 1')
        ->assertSuccessful();

    $due->refresh();
    expect($due->status)->toBe(AnnouncementStatus::ACTIVE)
        ->and($due->publish_at)->toBeNull()
        ->and($due->published_at)->not->toBeNull()
        ->and(AnnouncementHistory::query()->where('announcement_id', $due->id)->latest('id')->value('status'))
        ->toBe(AnnouncementStatus::ACTIVE)
        ->and($later->fresh()->status)->toBe(AnnouncementStatus::ON_MODERATION)
        ->and($unscheduled->fresh()->status)->toBe(AnnouncementStatus::ON_MODERATION)
        ->and($blocked->fresh()->status)->toBe(AnnouncementStatus::BLOCKED);
});

test('an admin schedules publication: the vacancy stays on moderation until then', function () {
    $vacancy = scheduledVacancy();

    adminSavesVacancy($vacancy, ['publish_at' => now()->addDay()->format('Y-m-d').'T09:00'])
        ->assertSessionHasNoErrors();

    $vacancy->refresh();
    expect($vacancy->status)->toBe(AnnouncementStatus::ON_MODERATION)
        ->and($vacancy->publish_at->format('Y-m-d H:i'))->toBe(now()->addDay()->format('Y-m-d').' 09:00');

    $this->travelTo(now()->addDay()->setTime(9, 0));
    $this->artisan('app:announcements:publish-scheduled')->assertSuccessful();

    expect($vacancy->fresh()->status)->toBe(AnnouncementStatus::ACTIVE);
});

test('the admin form shows the schedule and the next-morning shortcut', function () {
    $vacancy = scheduledVacancy(['publish_at' => now()->addDay()->setTime(9, 0)]);
    $admin = User::factory()->role(Roles::ADMIN)->create();

    $this->actingAs($admin)->get(route('admin.announcements.edit', $vacancy))
        ->assertOk()
        ->assertSee('name="publish_at"', false)
        ->assertSee(now()->addDay()->format('Y-m-d').'T09:00')
        ->assertSee('id="publish_at_clear"', false);

    $this->actingAs($admin)->get(route('admin.announcements.index'))
        ->assertOk()
        ->assertSee('Публикация '.now()->addDay()->format('d.m.Y').' 09:00');
});

test('without a time an admin still publishes at once and clears an old schedule', function () {
    $vacancy = scheduledVacancy(['publish_at' => now()->addDay()]);

    adminSavesVacancy($vacancy)->assertSessionHasNoErrors();

    $vacancy->refresh();
    expect($vacancy->status)->toBe(AnnouncementStatus::ACTIVE)
        ->and($vacancy->publish_at)->toBeNull();
});

test('a new past time or an already active vacancy cannot be scheduled', function () {
    $vacancy = scheduledVacancy();

    adminSavesVacancy($vacancy, ['publish_at' => now()->subHour()->format('Y-m-d\TH:i')])
        ->assertSessionHasErrors('publish_at');

    $active = scheduledVacancy(['status' => AnnouncementStatus::ACTIVE->value]);
    adminSavesVacancy($active, ['publish_at' => now()->addDay()->format('Y-m-d').'T09:00'])
        ->assertSessionHasErrors('publish_at');

    expect($vacancy->fresh()->publish_at)->toBeNull()
        ->and($active->fresh()->status)->toBe(AnnouncementStatus::ACTIVE);
});

test('blocking a scheduled vacancy works with the time still in the form and cancels it', function () {
    $vacancy = scheduledVacancy(['publish_at' => now()->addDay()->setTime(9, 0)]);

    adminSavesVacancy($vacancy, [
        'status' => AnnouncementStatus::BLOCKED->value,
        'publish_at' => $vacancy->publish_at->format('Y-m-d\TH:i'),
    ])->assertSessionHasNoErrors();

    $vacancy->refresh();
    expect($vacancy->status)->toBe(AnnouncementStatus::BLOCKED)
        ->and($vacancy->publish_at)->toBeNull();
});

test('a schedule whose time has already come can still be saved unchanged', function () {
    // Время наступило, а планировщик ещё не отработал: форма подставляет его как есть.
    $vacancy = scheduledVacancy(['publish_at' => now()->subMinutes(2)]);

    adminSavesVacancy($vacancy, [
        'status' => AnnouncementStatus::ON_MODERATION->value,
        'publish_at' => $vacancy->publish_at->format('Y-m-d\TH:i'),
        'is_top' => 1,
    ])->assertSessionHasNoErrors();

    expect($vacancy->fresh()->is_top)->toBe(1);
    $this->artisan('app:announcements:publish-scheduled')->assertSuccessful();
    expect($vacancy->fresh()->status)->toBe(AnnouncementStatus::ACTIVE);
});

test('a vacancy of a blocked or deleted employer is not published on schedule', function () {
    $blockedAuthor = User::factory()->role(Roles::EMPLOYER)->create(['is_blocked' => true]);
    $deletedAuthor = User::factory()->role(Roles::EMPLOYER)->create();
    $ofBlocked = scheduledVacancy(['user_id' => $blockedAuthor->id, 'publish_at' => now()->subMinute()]);
    $ofDeleted = scheduledVacancy(['user_id' => $deletedAuthor->id, 'publish_at' => now()->subMinute()]);
    $deletedAuthor->delete();

    $this->artisan('app:announcements:publish-scheduled')
        ->expectsOutputToContain('Published announcements: 0')
        ->assertSuccessful();

    expect($ofBlocked->fresh()->status)->toBe(AnnouncementStatus::ON_MODERATION)
        ->and($ofDeleted->fresh()->status)->toBe(AnnouncementStatus::ON_MODERATION);
});

test('rejecting or editing a scheduled vacancy cancels its timer', function () {
    $rejected = scheduledVacancy(['publish_at' => now()->addHour()]);
    $rejected->update(['status' => AnnouncementStatus::BLOCKED->value]);
    expect($rejected->fresh()->publish_at)->toBeNull();

    // Работодатель поправил текст — статус уже «На модерации», но таймер всё равно сбрасывается.
    $employer = User::factory()->role(Roles::EMPLOYER)->create();
    $edited = scheduledVacancy(['user_id' => $employer->id, 'publish_at' => now()->addHour()]);

    $this->actingAs($employer)->put("/announcements/{$edited->id}", [
        'type_kz' => 'Бос орын', 'type_ru' => 'Вакансия', 'title' => 'Кассир', 'description' => 'описание',
        'payment_type' => 'Ежемесячная оплата', 'salary_type' => 'min', 'cost_min' => 150000,
        'status' => AnnouncementStatus::ACTIVE->value, 'city' => 'Дистанционное', 'location' => [],
        'specialization_id' => 1, 'education' => 'Не требуется',
        'requirement' => [['requirement' => 'опыт']], 'responsibility' => [['responsibility' => 'касса']],
        'condition' => [['condition' => 'график']],
    ])->assertSessionHasNoErrors();

    expect($edited->fresh()->publish_at)->toBeNull()
        ->and($edited->fresh()->status)->toBe(AnnouncementStatus::ON_MODERATION);
});

test('the Telegram button schedules the vacancy for 9 am, only in the moderation chat', function () {
    TelegraphBot::query()->create(['token' => 'fake-token', 'name' => 'moderation-bot']);
    TelegramAdmin::query()->create(['chat_id' => '-100555', 'name' => 'moderators']);
    Telegraph::fake();
    $vacancy = scheduledVacancy();

    pressVacancyButton('acceptMorning', $vacancy->id, '-100999')->assertSuccessful();
    expect($vacancy->fresh()->publish_at)->toBeNull();

    pressVacancyButton('acceptMorning', $vacancy->id, '-100555')->assertSuccessful();

    $vacancy->refresh();
    expect($vacancy->status)->toBe(AnnouncementStatus::ON_MODERATION)
        ->and($vacancy->publish_at->format('Y-m-d H:i'))->toBe(now()->addDay()->format('Y-m-d').' 09:00');
    Telegraph::assertSent("Объявление ID {$vacancy->id} принято и будет опубликовано", exact: false);
});

test('the Telegram button does not touch a vacancy that was already decided', function () {
    TelegraphBot::query()->create(['token' => 'fake-token', 'name' => 'moderation-bot']);
    TelegramAdmin::query()->create(['chat_id' => '-100555', 'name' => 'moderators']);
    Telegraph::fake();
    $active = scheduledVacancy(['status' => AnnouncementStatus::ACTIVE->value]);

    pressVacancyButton('acceptMorning', $active->id, '-100555')->assertSuccessful();

    expect($active->fresh()->status)->toBe(AnnouncementStatus::ACTIVE)
        ->and($active->fresh()->publish_at)->toBeNull();
});
