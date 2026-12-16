<?php

use App\Enums\Roles;
use App\Models\Setting;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

// «Настройки» → «Контакты и соцсети»: телефон, почта и соцсети сайта; на фронт — общим prop contacts.

function contactsAdmin(Roles $role = Roles::ADMIN): User
{
    return User::factory()->role($role)->create(['email' => fake()->unique()->safeEmail()]);
}

function sharedContacts(): array
{
    $contacts = [];
    test()->get('/')->assertOk()->assertInertia(function (AssertableInertia $page) use (&$contacts) {
        $contacts = $page->toArray()['props']['contacts'];
    });

    return $contacts;
}

function contactsPayload(array $override = []): array
{
    return array_merge([
        'telegram_url' => 'https://t.me/jumystap_new',
        'instagram_url' => 'https://www.instagram.com/joltap.new/',
        'youtube_url' => 'https://www.youtube.com/@JOLTAP_NEW',
        'support_phone' => '+7 (701) 000-11-22',
        'support_email' => 'help@jumystap.kz',
    ], $override);
}

test('the migration stores the current contacts in settings', function () {
    expect(Setting::query()->where('key', 'like', 'contacts.%')->pluck('value', 'key')->all())->toEqualCanonicalizing([
        'contacts.telegram_url' => 'https://t.me/jumystapjobs',
        'contacts.instagram_url' => 'https://www.instagram.com/joltap.kz/',
        'contacts.youtube_url' => 'https://www.youtube.com/@JOLTAP',
        'contacts.support_phone' => '+7 707 221 31 31',
        'contacts.support_email' => 'janamumkindik@gmail.com',
    ]);
});

test('until changed, pages get the current contacts', function () {
    expect(sharedContacts())->toBe([
        'telegramUrl' => 'https://t.me/jumystapjobs',
        'instagramUrl' => 'https://www.instagram.com/joltap.kz/',
        'youtubeUrl' => 'https://www.youtube.com/@JOLTAP',
        'phone' => '+7 707 221 31 31',
        'phoneHref' => 'tel:+77072213131',
        'whatsappNumber' => '77072213131',
        'whatsappHref' => 'https://wa.me/77072213131?text='.rawurlencode('Здравствуйте, пишу с сайта JUMYSTAP'),
        'email' => 'janamumkindik@gmail.com',
    ]);
});

test('an admin changes contacts, the site picks them up, the maintenance switch is untouched', function () {
    Setting::set('maintenance_banner', '1');
    $admin = contactsAdmin();

    $this->actingAs($admin)->get(route('admin.settings.index'))
        ->assertOk()->assertSee('Контакты и соцсети')->assertSee('janamumkindik@gmail.com');

    $this->actingAs($admin)->put(route('admin.settings.contacts.update'), contactsPayload())
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(sharedContacts())->toMatchArray([
        'telegramUrl' => 'https://t.me/jumystap_new',
        'phone' => '+7 (701) 000-11-22',
        'phoneHref' => 'tel:+77010001122',
        'whatsappHref' => 'https://wa.me/77010001122?text='.rawurlencode('Здравствуйте, пишу с сайта JUMYSTAP'),
        'email' => 'help@jumystap.kz',
    ])->and(Setting::getBool('maintenance_banner'))->toBeTrue();
});

test('the contacts form rejects broken values', function (array $override, string $field) {
    $this->actingAs(contactsAdmin())->put(route('admin.settings.contacts.update'), contactsPayload($override))
        ->assertSessionHasErrors($field);

    expect(sharedContacts()['email'])->toBe('janamumkindik@gmail.com');
})->with([
    'not a link' => [['telegram_url' => 't.me/jumystap'], 'telegram_url'],
    'javascript link' => [['instagram_url' => 'javascript:alert(1)'], 'instagram_url'],
    'short phone' => [['support_phone' => '+7 707 221'], 'support_phone'],
    'letters in phone' => [['support_phone' => '+7 707 ABC 31 31'], 'support_phone'],
    'bad email' => [['support_email' => 'help@'], 'support_email'],
    'empty youtube' => [['youtube_url' => ''], 'youtube_url'],
]);

test('moderators cannot change contacts', function () {
    $this->actingAs(contactsAdmin(Roles::MODERATOR))
        ->put(route('admin.settings.contacts.update'), contactsPayload())
        ->assertForbidden();

    expect(sharedContacts()['telegramUrl'])->toBe('https://t.me/jumystapjobs');
});
