import React, { useEffect, useRef, useState } from "react";
import { useTranslation } from "react-i18next";
import { Select } from "antd";
import { CiLocationOn } from "react-icons/ci";
import { MdMyLocation } from "react-icons/md";
import {
    centerForCity,
    escapeHtml,
    isYandexMapsConfigured,
    loadYandexMaps,
    roundCoord,
    toYandexLang,
} from "@/utils/yandexMaps";

/**
 * Фильтр «Работа рядом» в разделе «Найти работу»: точка (геолокация или клик по карте) и радиус.
 * Применённый фильтр приходит в value, метки вакансий в радиусе — в points (с сервера, по всем
 * страницам выдачи, а не только по текущей).
 */
export default function NearbyMapFilter({ value, points = [], radii, city, onApply, onReset }) {
    const { t, i18n } = useTranslation();
    const radiusOptions = radii?.radii ?? [1, 3, 5, 10, 25];
    const defaultRadius = radii?.default ?? 5;

    const [open, setOpen] = useState(Boolean(value));
    const [point, setPoint] = useState(value ? [value.lat, value.lng] : null);
    const [radius, setRadius] = useState(value?.radius ?? defaultRadius);
    const [locating, setLocating] = useState(false);
    const [geoError, setGeoError] = useState('');
    const [mapFailed, setMapFailed] = useState(!isYandexMapsConfigured());

    const containerRef = useRef(null);
    const mapRef = useRef(null);
    const ymapsRef = useRef(null);
    const pointLayerRef = useRef(null);

    // Фильтр применили или сбросили (в том числе общей кнопкой «Сбросить»).
    useEffect(() => {
        setPoint(value ? [value.lat, value.lng] : null);
        setRadius(value?.radius ?? defaultRadius);
        if (value) setOpen(true);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [value?.lat, value?.lng, value?.radius]);

    const pointsKey = points.map((item) => `${item.id}:${item.latitude},${item.longitude}`).join('|');

    // Карта с метками вакансий; пересобирается, когда меняется выдача.
    useEffect(() => {
        if (!open || !isYandexMapsConfigured()) {
            return undefined;
        }

        let cancelled = false;

        loadYandexMaps(toYandexLang(i18n.language))
            .then((ymaps) => {
                if (cancelled || !containerRef.current) return;

                ymapsRef.current = ymaps;
                const map = new ymaps.Map(
                    containerRef.current,
                    { center: point ?? centerForCity(city), zoom: 12, controls: ['zoomControl'] },
                    { suppressMapOpenBlock: true }
                );
                mapRef.current = map;
                map.behaviors.disable('scrollZoom');

                map.events.add('click', (event) => {
                    setGeoError('');
                    setPoint(event.get('coords'));
                });

                points.forEach((item) => {
                    map.geoObjects.add(new ymaps.Placemark(
                        [item.latitude, item.longitude],
                        {
                            hintContent: escapeHtml(item.title),
                            balloonContent: `<a href="/announcement/${Number(item.id)}"><b>${escapeHtml(item.title)}</b></a><br>${escapeHtml(item.adress)}`,
                        },
                        { preset: 'islands#blueDotIcon' }
                    ));
                });

                drawPoint();
            })
            .catch(() => {
                if (!cancelled) setMapFailed(true);
            });

        return () => {
            cancelled = true;
            mapRef.current?.destroy();
            mapRef.current = null;
            pointLayerRef.current = null;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [open, pointsKey, i18n.language]);

    // Точка и круг радиуса — отдельно от меток, чтобы не пересоздавать карту на каждый клик.
    useEffect(() => {
        drawPoint();
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [point?.[0], point?.[1], radius]);

    function drawPoint() {
        const ymaps = ymapsRef.current;
        const map = mapRef.current;

        if (!ymaps || !map) return;

        if (pointLayerRef.current) {
            pointLayerRef.current.forEach((object) => map.geoObjects.remove(object));
        }
        pointLayerRef.current = null;

        if (!point) return;

        // Прозрачные для событий: круг занимает почти всю карту, и иначе клик внутри него
        // не доходил бы до карты — точку нельзя было бы передвинуть.
        const circle = new ymaps.Circle([point, radius * 1000], {}, {
            fillColor: '#3b82f622',
            strokeColor: '#3b82f6',
            strokeWidth: 2,
            interactivityModel: 'default#transparent',
        });
        const marker = new ymaps.Placemark(point, {}, {
            preset: 'islands#redCircleDotIcon',
            interactivityModel: 'default#transparent',
        });

        map.geoObjects.add(circle);
        map.geoObjects.add(marker);
        pointLayerRef.current = [circle, marker];
        map.setBounds(circle.geometry.getBounds(), { checkZoomRange: true, zoomMargin: 20 });
    }

    const locate = () => {
        setGeoError('');

        if (!navigator.geolocation) {
            setGeoError(t('nearby_geo_unavailable', { ns: 'announcements' }));
            return;
        }

        setLocating(true);
        navigator.geolocation.getCurrentPosition(
            (position) => {
                setLocating(false);
                setPoint([position.coords.latitude, position.coords.longitude]);
            },
            () => {
                setLocating(false);
                setGeoError(t('nearby_geo_denied', { ns: 'announcements' }));
            },
            { enableHighAccuracy: false, timeout: 10000, maximumAge: 300000 }
        );
    };

    const apply = () => {
        if (!point) return;

        onApply({ lat: roundCoord(point[0]), lng: roundCoord(point[1]), radius });
    };

    return (
        <div className="md:mx-5 mx-3 mt-3 rounded-lg border border-gray-200">
            <button
                type="button"
                onClick={() => setOpen(!open)}
                className={`flex w-full items-center gap-x-2 px-4 py-3 text-left font-semibold ${value ? 'text-blue-600' : 'text-gray-700'}`}
                aria-expanded={open}
            >
                <CiLocationOn className="text-xl" />
                <span>{t('nearby_title', { ns: 'announcements' })}</span>
                {value && (
                    <span className="ml-auto rounded-full bg-blue-50 px-3 py-1 text-xs text-blue-600">
                        {t('nearby_within', { ns: 'announcements', count: value.radius })}
                    </span>
                )}
            </button>

            {open && (
                <div className="border-t border-gray-200 p-4">
                    <div className="text-sm text-gray-500">{t('nearby_hint', { ns: 'announcements' })}</div>

                    <div className="mt-3 flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            onClick={locate}
                            disabled={locating}
                            className="inline-flex items-center gap-x-2 rounded-lg border-2 border-blue-500 px-4 py-2 text-sm font-semibold text-blue-500 disabled:opacity-60"
                        >
                            <MdMyLocation />
                            {locating ? t('nearby_locating', { ns: 'announcements' }) : t('nearby_my_location', { ns: 'announcements' })}
                        </button>
                        <span className="text-sm text-gray-500">{t('nearby_radius', { ns: 'announcements' })}</span>
                        <Select
                            value={radius}
                            onChange={setRadius}
                            className="w-28"
                            aria-label={t('nearby_radius', { ns: 'announcements' })}
                            options={radiusOptions.map((km) => ({ value: km, label: `${km} км` }))}
                        />
                    </div>

                    {geoError && <div className="mt-2 text-sm text-red-500">{geoError}</div>}

                    {mapFailed ? (
                        <div className="mt-3 rounded-lg border border-dashed border-gray-300 p-3 text-sm text-gray-500">
                            {t('nearby_map_unavailable', { ns: 'announcements' })}
                        </div>
                    ) : (
                        <div
                            ref={containerRef}
                            data-testid="nearby-map"
                            className="mt-3 h-[280px] w-full overflow-hidden rounded-lg border border-gray-200 md:h-[360px]"
                        />
                    )}

                    <div className="mt-2 text-xs text-gray-400">{t('nearby_note', { ns: 'announcements' })}</div>

                    <div className="mt-3 flex gap-2">
                        <button
                            type="button"
                            onClick={apply}
                            disabled={!point}
                            className="rounded-lg bg-blue-500 px-5 py-2 font-semibold text-white disabled:opacity-50"
                        >
                            {t('nearby_show', { ns: 'announcements' })}
                        </button>
                        {value && (
                            <button
                                type="button"
                                onClick={onReset}
                                className="rounded-lg border border-gray-300 px-5 py-2 font-semibold text-gray-600"
                            >
                                {t('nearby_reset', { ns: 'announcements' })}
                            </button>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
