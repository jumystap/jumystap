<?php

use App\Enums\Roles;
use App\Models\FooterLink;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

// «Ссылки в футере» (/admin/footer-links): строки футера, которые админ добавляет сам.
// Пустая ссылка у Telegram/WhatsApp/Instagram/YouTube/телефона/почты — из «Контактов и соцсетей».

function footerAdmin(Roles $role = Roles::ADMIN): User
{
    return User::factory()->role($role)->create(['email' => fake()->unique()->safeEmail()]);
}

function sharedFooterLinks(): array
{
    $links = [];
    test()->get('/')->assertOk()->assertInertia(function (AssertableInertia $page) use (&$links) {
        $links = $page->toArray()['props']['footerLinks'];
    });

    return $links;
}

function footerLinkPayload(array $override = []): array
{
    return array_merge([
        'title_ru' => 'TikTok JOLTAP',
        'title_kz' => 'TikTok JOLTAP',
        'icon' => 'tiktok',
        'url' => 'https://www.tiktok.com/@joltap',
        'sort_order' => 5,
        'is_active' => '1',
    ], $override);
}

test('after the migration the footer shows the four former lines with links from the contacts', function () {
    $links = sharedFooterLinks();

    expect(array_column($links, 'icon'))->toBe(['telegram', 'whatsapp', 'instagram', 'youtube'])
        ->and(array_column($links, 'url'))->toBe([
            'https://t.me/jumystapjobs',
            'https://wa.me/77072213131?text='.rawurlencode('Здравствуйте, пишу с сайта JUMYSTAP'),
            'https://www.instagram.com/joltap.kz/',
            'https://www.youtube.com/@JOLTAP',
        ])
        ->and($links[0]['title'])->toBe(['ru' => 'Получайте вакансии в Telegram!', 'kz' => 'Хабарламаларды Telegram арқылы қабылдаңыз!'])
        ->and($links[0]['external'])->toBeTrue();
});

test('a new support phone in the contacts also changes the footer WhatsApp line', function () {
    $this->actingAs(footerAdmin())->put(route('admin.settings.contacts.update'), [
        'telegram_url' => 'https://t.me/jumystapjobs',
        'instagram_url' => 'https://www.instagram.com/joltap.kz/',
        'youtube_url' => 'https://www.youtube.com/@JOLTAP',
        'support_phone' => '+7 701 000 11 22',
        'support_email' => 'janamumkindik@gmail.com',
    ])->assertSessionHasNoErrors();

    $whatsapp = collect(sharedFooterLinks())->firstWhere('icon', 'whatsapp');

    expect($whatsapp['url'])->toStartWith('https://wa.me/77010001122?text=');
});

test('an admin adds a new network, it shows up in order; hidden lines do not', function () {
    $admin = footerAdmin();
    $this->actingAs($admin)->get(route('admin.footer-links.create'))->assertOk()->assertSee('TikTok');

    $this->actingAs($admin)->post(route('admin.footer-links.store'), footerLinkPayload())
        ->assertRedirect(route('admin.footer-links.index'))->assertSessionHasNoErrors();
    $this->actingAs($admin)->post(route('admin.footer-links.store'), footerLinkPayload([
        'title_ru' => 'Почта', 'title_kz' => 'Пошта', 'icon' => 'email', 'url' => '', 'sort_order' => 0,
    ]))->assertSessionHasNoErrors();
    FooterLink::query()->where('icon', 'youtube')->update(['is_active' => false]);
    $this->actingAs($admin)->put(route('admin.footer-links.update', FooterLink::query()->where('icon', 'instagram')->sole()), footerLinkPayload([
        'title_ru' => 'Instagram JOLTAP', 'title_kz' => 'Instagram JOLTAP', 'icon' => 'instagram', 'url' => '', 'is_active' => '0',
    ]))->assertSessionHasNoErrors();

    $links = sharedFooterLinks();

    expect(array_column($links, 'icon'))->toBe(['email', 'telegram', 'whatsapp', 'tiktok'])
        ->and($links[0]['url'])->toBe('mailto:janamumkindik@gmail.com')
        ->and($links[0]['external'])->toBeFalse()
        ->and($links[3]['url'])->toBe('https://www.tiktok.com/@joltap');

    $this->actingAs($admin)->get(route('admin.footer-links.index'))->assertOk()->assertSee('TikTok JOLTAP');
});

test('the form needs a link where it cannot be taken from the contacts and rejects unsafe ones', function (array $override, string $field) {
    $this->actingAs(footerAdmin())->post(route('admin.footer-links.store'), footerLinkPayload($override))
        ->assertSessionHasErrors($field);

    expect(FooterLink::query()->count())->toBe(4);
})->with([
    'tiktok without link' => [['url' => ''], 'url'],
    'javascript link' => [['url' => 'javascript:alert(1)'], 'url'],
    'unknown icon' => [['icon' => 'myspace'], 'icon'],
    'no Kazakh title' => [['title_kz' => ''], 'title_kz'],
]);

test('deleting a line removes it from the footer', function () {
    $telegram = FooterLink::query()->where('icon', 'telegram')->sole();

    $this->actingAs(footerAdmin())->delete(route('admin.footer-links.destroy', $telegram))->assertRedirect();

    expect(array_column(sharedFooterLinks(), 'icon'))->not->toContain('telegram');
});

test('moderators cannot manage footer links', function () {
    $moderator = footerAdmin(Roles::MODERATOR);

    $this->actingAs($moderator)->get(route('admin.footer-links.index'))->assertForbidden();
    $this->actingAs($moderator)->post(route('admin.footer-links.store'), footerLinkPayload())->assertForbidden();
    $this->actingAs($moderator)->delete(route('admin.footer-links.destroy', FooterLink::query()->first()))->assertForbidden();

    expect(FooterLink::query()->count())->toBe(4);
});
