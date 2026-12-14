import React from 'react';
import { act, render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('react-i18next', () => ({
    useTranslation: () => ({ t: (key) => key, i18n: { language: 'ru' } }),
}));

// ymaps грузится внешним скриптом — в jsdom его нет; остальные утилиты настоящие.
vi.mock('@/utils/yandexMaps', async (importOriginal) => {
    const actual = await importOriginal();

    return {
        ...actual,
        isYandexMapsConfigured: () => true,
        loadYandexMaps: () => Promise.resolve(globalThis.__ymaps),
    };
});

const { default: NearbyMapFilter } = await import('@/Components/Map/NearbyMapFilter');

/** Минимальный ymaps: собираем метки, круги и обработчик клика по карте. */
function fakeYmaps() {
    const state = { objects: [], clickHandler: null };

    const map = {
        geoObjects: {
            add: (object) => state.objects.push(object),
            remove: (object) => {
                state.objects = state.objects.filter((item) => item !== object);
            },
        },
        events: { add: (name, handler) => { if (name === 'click') state.clickHandler = handler; } },
        behaviors: { disable: vi.fn() },
        setBounds: vi.fn(),
        destroy: vi.fn(),
    };

    state.ymaps = {
        Map: function () { return map; },
        Placemark: function (coords, properties, options) {
            return { type: 'placemark', coords, properties, options };
        },
        Circle: function ([center, radius], properties, options) {
            return { type: 'circle', center, radius, options, geometry: { getBounds: () => [center, center] } };
        },
    };

    return state;
}

const RADII = { radii: [1, 3, 5, 10, 25], default: 5 };

describe('NearbyMapFilter', () => {
    let maps;

    beforeEach(() => {
        maps = fakeYmaps();
        globalThis.__ymaps = maps.ymaps;
    });

    it('свёрнут, пока фильтр не применён, и раскрывается по кнопке', async () => {
        render(<NearbyMapFilter value={null} radii={RADII} onApply={vi.fn()} onReset={vi.fn()} />);

        expect(screen.queryByTestId('nearby-map')).not.toBeInTheDocument();
        await userEvent.click(screen.getByText('nearby_title'));
        expect(screen.getByTestId('nearby-map')).toBeInTheDocument();
        expect(screen.getByText('nearby_show')).toBeDisabled();
    });

    it('точку ставят и переставляют кликом по карте, применяется последняя с радиусом по умолчанию', async () => {
        const onApply = vi.fn();
        render(<NearbyMapFilter value={null} radii={RADII} onApply={onApply} onReset={vi.fn()} />);

        await userEvent.click(screen.getByText('nearby_title'));
        await waitFor(() => expect(maps.clickHandler).toBeTypeOf('function'));
        act(() => maps.clickHandler({ get: () => [51.128249, 71.430712] }));

        await waitFor(() => expect(maps.objects.some((object) => object.type === 'circle')).toBe(true));
        const circle = maps.objects.find((object) => object.type === 'circle');
        expect(circle.radius).toBe(5000);
        // Иначе круг перехватывал бы клики и точку нельзя было бы передвинуть.
        expect(circle.options.interactivityModel).toBe('default#transparent');

        act(() => maps.clickHandler({ get: () => [51.2, 71.5] }));

        await userEvent.click(screen.getByText('nearby_show'));
        expect(onApply).toHaveBeenCalledWith({ lat: 51.2, lng: 71.5, radius: 5 });
    });

    it('кнопка «Моё местоположение» берёт точку из геолокации', async () => {
        const onApply = vi.fn();
        navigator.geolocation = {
            getCurrentPosition: (success) => success({ coords: { latitude: 43.2389, longitude: 76.8897 } }),
        };
        render(<NearbyMapFilter value={null} radii={RADII} onApply={onApply} onReset={vi.fn()} />);

        await userEvent.click(screen.getByText('nearby_title'));
        await userEvent.click(screen.getByText('nearby_my_location'));
        await userEvent.click(screen.getByText('nearby_show'));

        expect(onApply).toHaveBeenCalledWith({ lat: 43.239, lng: 76.89, radius: 5 });
    });

    it('отказ в геолокации предлагает отметить точку на карте', async () => {
        navigator.geolocation = { getCurrentPosition: (success, failure) => failure({ code: 1 }) };
        render(<NearbyMapFilter value={null} radii={RADII} onApply={vi.fn()} onReset={vi.fn()} />);

        await userEvent.click(screen.getByText('nearby_title'));
        await userEvent.click(screen.getByText('nearby_my_location'));

        expect(screen.getByText('nearby_geo_denied')).toBeInTheDocument();
    });

    it('применённый фильтр открыт, показывает метки вакансий с экранированным названием и сбрасывается', async () => {
        const onReset = vi.fn();
        render(
            <NearbyMapFilter
                value={{ lat: 51.128, lng: 71.431, radius: 3 }}
                points={[{ id: 7, title: '<b>Кассир</b>', adress: 'Толе би 48', latitude: 51.13, longitude: 71.39 }]}
                radii={RADII}
                onApply={vi.fn()}
                onReset={onReset}
            />
        );

        await waitFor(() => expect(maps.objects.some((object) => object.properties?.balloonContent)).toBe(true));
        const pin = maps.objects.find((object) => object.properties?.balloonContent);
        expect(pin.coords).toEqual([51.13, 71.39]);
        expect(pin.properties.balloonContent).toContain('href="/announcement/7"');
        expect(pin.properties.balloonContent).toContain('&lt;b&gt;Кассир&lt;/b&gt;');
        expect(maps.objects.find((object) => object.type === 'circle').radius).toBe(3000);

        await userEvent.click(screen.getByText('nearby_reset'));
        expect(onReset).toHaveBeenCalled();
    });
});
