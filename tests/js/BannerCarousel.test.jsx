import React from 'react';
import { act, fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';

// Inertia Link в jsdom не нужен целиком: достаточно обычной ссылки с тем же href.
vi.mock('@inertiajs/react', () => ({
    Link: ({ href, children, ...props }) => <a href={href} data-inertia="true" {...props}>{children}</a>,
}));

const { default: BannerCarousel, bannerImage, canShowBanner } = await import('@/Components/Banners/BannerCarousel');
const { parseHeadline } = await import('@/Components/Banners/ConstructedBanner');

const banner = (id, overrides = {}) => ({
    id,
    title: `Баннер ${id}`,
    kind: 'image',
    action: 'link',
    url: '/announcements',
    newTab: false,
    mobile: { ru: `/storage/banners/${id}-ru.png`, kz: `/storage/banners/${id}-kz.png` },
    desktop: null,
    ...overrides,
});

const slides = () => screen.getAllByRole('img', { hidden: true });

describe('BannerCarousel', () => {
    afterEach(() => vi.useRealTimers());

    it('выбирает картинку по устройству и языку, без картинки для компьютера баннер там не показывается', () => {
        expect(bannerImage(banner(1), 'mobile', 'kz')).toBe('/storage/banners/1-kz.png');
        expect(bannerImage(banner(1), 'mobile', 'ru')).toBe('/storage/banners/1-ru.png');
        expect(bannerImage(banner(1), 'desktop', 'ru')).toBeNull();

        render(<BannerCarousel banners={[banner(1), banner(2, { desktop: { ru: '/d.png', kz: '/d.png' } })]} variant="desktop" />);

        expect(slides()).toHaveLength(1);
        expect(slides()[0]).toHaveAttribute('src', '/d.png');
    });

    it('ничего не рисует, если подходящих баннеров нет', () => {
        const { container } = render(<BannerCarousel banners={[banner(1)]} variant="desktop" />);

        expect(container).toBeEmptyDOMElement();
    });

    it('весь баннер — ссылка: внутренняя через Inertia, внешняя в новой вкладке', () => {
        render(
            <BannerCarousel
                banners={[banner(1), banner(2, { url: 'https://t.me/jumystapjobs', newTab: true })]}
                language="ru"
            />
        );

        const [internal, external] = slides().map((image) => image.closest('a'));
        expect(internal).toHaveAttribute('href', '/announcements');
        expect(internal).toHaveAttribute('data-inertia', 'true');
        expect(external).toHaveAttribute('href', 'https://t.me/jumystapjobs');
        expect(external).toHaveAttribute('target', '_blank');
        expect(external).toHaveAttribute('rel', 'noopener noreferrer');
    });

    it('встроенное действие — кнопка, вызывает onAction', async () => {
        const onAction = vi.fn();
        render(<BannerCarousel banners={[banner(1, { action: 'found_job', url: null })]} onAction={onAction} />);

        await userEvent.click(screen.getByRole('button', { name: 'Баннер 1' }));

        expect(onAction).toHaveBeenCalledWith('found_job');
    });

    it('листается свайпом и сама; свайп не открывает баннер; точек под баннером нет', () => {
        vi.useFakeTimers();
        const onAction = vi.fn();
        const { container } = render(
            <BannerCarousel
                banners={[banner(1, { action: 'scam', url: null }), banner(2), banner(3)]}
                onAction={onAction}
                autoplayMs={1000}
            />
        );
        const track = container.querySelector('.flex.h-full');
        const viewport = track.parentElement;

        expect(screen.queryAllByRole('button', { name: /\/ 3$/ })).toHaveLength(0);

        act(() => vi.advanceTimersByTime(1000));
        expect(track.style.transform).toBe('translateX(-100%)');

        fireEvent.touchStart(viewport, { touches: [{ clientX: 100, clientY: 10 }] });
        fireEvent.touchEnd(viewport, { changedTouches: [{ clientX: 300, clientY: 12 }] });
        // Клик, который браузер шлёт после свайпа, приходится на баннер, где палец начал движение.
        fireEvent.click(screen.getByAltText('Баннер 1').closest('button'));

        expect(track.style.transform).toBe('translateX(-0%)');
        expect(onAction).not.toHaveBeenCalled();
    });

    it('баннер из конструктора рисуется текстом на любом устройстве, выделение — из *звёздочек*', () => {
        const constructed = {
            id: 9,
            title: 'Опрос',
            kind: 'constructor',
            action: 'found_job',
            url: null,
            content: {
                ru: { headline: 'Удалось найти *работу?*', text: 'Расскажите нам', button: 'Пройти опрос' },
                kz: { headline: 'Жұмыс таба *алдыңыз ба?*', text: 'Айтып беріңіз', button: 'Сауалнамадан өту' },
            },
            colors: { bg_from: '#ffffff', bg_to: '#f0fdf4', title: '#111827', accent: '#16a34a', text: '#475467', button_bg: '#16a34a', button_text: '#ffffff' },
            illustration: '/images/banner/response.png',
        };
        const onAction = vi.fn();

        expect(canShowBanner(constructed, 'desktop', 'kz')).toBe(true);

        const { container } = render(<BannerCarousel banners={[constructed]} variant="desktop" language="kz" onAction={onAction} />);
        const root = container.querySelector('.jt-banner--desktop');

        expect(root.querySelector('.jt-banner__headline').textContent).toBe('Жұмыс таба алдыңыз ба?');
        expect(root.querySelector('.jt-banner__accent').textContent).toBe('алдыңыз ба?');
        expect(root.querySelector('.jt-banner__button').textContent).toBe('Сауалнамадан өту');
        expect(root.style.getPropertyValue('--jt-banner-accent')).toBe('#16a34a');
        expect(root.querySelector('.jt-banner__art img')).toHaveAttribute('src', '/images/banner/response.png');

        fireEvent.click(root.closest('button'));
        expect(onAction).toHaveBeenCalledWith('found_job');
    });

    it('разбирает заголовок: несколько выделений, одинокая звёздочка — просто текст, HTML не исполняется', () => {
        expect(parseHeadline('Что *изменилось* после *обучения*?')).toEqual([
            { text: 'Что ', accent: false },
            { text: 'изменилось', accent: true },
            { text: ' после ', accent: false },
            { text: 'обучения', accent: true },
            { text: '?', accent: false },
        ]);
        expect(parseHeadline('Скидка 5* на всё')).toEqual([{ text: 'Скидка 5* на всё', accent: false }]);

        const { container } = render(
            <BannerCarousel
                banners={[{ id: 1, title: 'x', kind: 'constructor', action: 'link', url: '/a', content: { ru: { headline: '<img src=x onerror=alert(1)>' } }, colors: {} }]}
            />
        );
        expect(container.querySelector('.jt-banner__headline img')).toBeNull();
        expect(container.querySelector('.jt-banner__headline').textContent).toBe('<img src=x onerror=alert(1)>');
    });

    it('стрелки «назад» и «вперёд» поверх баннера листают по кругу', () => {
        const { container } = render(<BannerCarousel banners={[banner(1), banner(2), banner(3)]} />);
        const track = container.querySelector('.flex.h-full');

        fireEvent.click(screen.getByRole('button', { name: 'banner_prev' }));
        expect(track.style.transform).toBe('translateX(-200%)');

        fireEvent.click(screen.getByRole('button', { name: 'banner_next' }));
        fireEvent.click(screen.getByRole('button', { name: 'banner_next' }));
        expect(track.style.transform).toBe('translateX(-100%)');
    });

    it('у одного баннера стрелок нет', () => {
        render(<BannerCarousel banners={[banner(1)]} />);

        expect(screen.queryByRole('button', { name: 'banner_next' })).toBeNull();
    });
});
