<?php

use App\Enums\Roles;
use App\Models\Announcement;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

// Чужую вакансию может открыть на редактирование администратор — по роли, а не по почте
// admin@example.com, как было раньше (новый админ с другой почтой не мог, а сохранять мог).

test('an admin with any email opens the edit form of someone else’s vacancy', function () {
    $owner = User::factory()->role(Roles::EMPLOYER)->create();
    $vacancy = Announcement::factory()->create(['user_id' => $owner->id]);
    $admin = User::factory()->role(Roles::ADMIN)->create(['email' => 'second.admin@jumystap.kz']);

    $this->actingAs($admin)
        ->get("/announcements/update/{$vacancy->id}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Company/UpdateAnnouncement')
            ->where('isAdmin', true));
});

test('other users cannot open the edit form of someone else’s vacancy', function (Roles $role) {
    $owner = User::factory()->role(Roles::EMPLOYER)->create();
    $vacancy = Announcement::factory()->create(['user_id' => $owner->id]);
    $stranger = User::factory()->role($role)->create(['email' => 'admin@example.com']);

    $this->actingAs($stranger)
        ->get("/announcements/update/{$vacancy->id}")
        ->assertRedirect();
})->with(['employer' => Roles::EMPLOYER, 'moderator' => Roles::MODERATOR]);

test('pages get the role the edit buttons are shown by', function () {
    $owner = User::factory()->role(Roles::EMPLOYER)->create();
    $vacancy = Announcement::factory()->create(['user_id' => $owner->id]);
    $admin = User::factory()->role(Roles::ADMIN)->create();

    $this->actingAs($admin)
        ->get("/announcement/{$vacancy->id}")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('auth.user.role.name', 'admin'));
});
