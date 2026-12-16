import React, { useEffect, useRef, useState } from "react";
import { Link } from "@inertiajs/react";
import { useTranslation } from "react-i18next";
import { IoIosArrowBack, IoIosArrowForward } from "react-icons/io";
import ConstructedBanner from "@/Components/Banners/ConstructedBanner";

/** Пропорции баннера — те же, что в banner.css и подсказке админки: телефон 16:9, компьютер 3:1. */
const ASPECT = { mobile: "16 / 9", desktop: "3 / 1" };

/**
 * Картинка баннера под устройство и язык. Казахскую сервер уже подменил русской, если её нет;
 * без картинки для компьютера баннер на компьютере не показывается.
 */
export const bannerImage = (banner, variant, language) =>
    banner?.[variant]?.[language === "kz" ? "kz" : "ru"] ?? null;

/** Баннер из конструктора рисуется на любом устройстве, готовая картинка — если она есть для него. */
export const canShowBanner = (banner, variant, language) =>
    banner?.kind === "constructor" || Boolean(bannerImage(banner, variant, language));

/**
 * Баннеры из админки: собранные в конструкторе или готовые картинки; нажатие в любом месте —
 * ссылка или встроенное действие (onAction: application / found_job / scam). Листаются сами,
 * свайпом и стрелками по краям.
 */
export default function BannerCarousel({
    banners = [],
    variant = "mobile",
    language = "ru",
    onAction,
    autoplayMs = 6000,
    className = "",
}) {
    const { t } = useTranslation();
    const slides = banners
        .filter((banner) => canShowBanner(banner, variant, language))
        .map((banner) => ({ ...banner, src: bannerImage(banner, variant, language) }));

    const [active, setActive] = useState(0);
    const [paused, setPaused] = useState(false);
    const touchStartRef = useRef(null);
    const swipedRef = useRef(false);

    const count = slides.length;
    const current = count ? active % count : 0;

    // setTimeout, а не setInterval: ручное перелистывание перезапускает отсчёт.
    useEffect(() => {
        if (count <= 1 || paused) {
            return undefined;
        }

        const timer = setTimeout(() => setActive((value) => (value + 1) % count), autoplayMs);

        return () => clearTimeout(timer);
    }, [current, count, paused, autoplayMs]);

    if (!count) {
        return null;
    }

    const go = (index) => setActive(((index % count) + count) % count);

    const handleTouchStart = (event) => {
        const touch = event.touches?.[0];
        touchStartRef.current = touch ? { x: touch.clientX, y: touch.clientY } : null;
        swipedRef.current = false;
    };

    const handleTouchEnd = (event) => {
        const touch = event.changedTouches?.[0];
        const start = touchStartRef.current;
        touchStartRef.current = null;

        if (!touch || !start) return;

        const deltaX = touch.clientX - start.x;
        const deltaY = touch.clientY - start.y;

        if (Math.abs(deltaX) > 50 && Math.abs(deltaX) > Math.abs(deltaY)) {
            swipedRef.current = true;
            go(current + (deltaX < 0 ? 1 : -1));
        }
    };

    // Свайп не должен открывать баннер, под которым начался.
    const handleClickCapture = (event) => {
        if (swipedRef.current) {
            event.preventDefault();
            event.stopPropagation();
            swipedRef.current = false;
        }
    };

    // jt-mobile-icon-btn — исключение из min-height 46px мобильных кнопок (app.css).
    const arrowClassName = (side) =>
        `jt-mobile-icon-btn absolute ${side} top-1/2 z-10 flex -translate-y-1/2 items-center justify-center rounded-full bg-white/80 text-gray-700 shadow-md backdrop-blur transition hover:bg-white ${
            variant === "desktop" ? "h-10 w-10 text-xl" : "h-8 w-8 text-base"
        }`;

    const renderSlide = (banner, index) => {
        const image = banner.kind === "constructor" ? (
            <ConstructedBanner banner={banner} variant={variant} language={language} />
        ) : (
            <img
                src={banner.src}
                alt={banner.title}
                className="block h-full w-full object-cover"
                draggable={false}
            />
        );
        const slideClassName = "block h-full w-full shrink-0 basis-full";
        const hidden = index !== current;

        if (banner.action === "link" && banner.url) {
            const internal = banner.url.startsWith("/") && !banner.url.startsWith("//") && !banner.newTab;

            return internal ? (
                <Link key={banner.id} href={banner.url} className={slideClassName} tabIndex={hidden ? -1 : 0} aria-hidden={hidden}>
                    {image}
                </Link>
            ) : (
                <a
                    key={banner.id}
                    href={banner.url}
                    target={banner.newTab ? "_blank" : undefined}
                    rel={banner.newTab ? "noopener noreferrer" : undefined}
                    className={slideClassName}
                    tabIndex={hidden ? -1 : 0}
                    aria-hidden={hidden}
                >
                    {image}
                </a>
            );
        }

        return (
            <button
                key={banner.id}
                type="button"
                onClick={() => onAction?.(banner.action)}
                className={`${slideClassName} p-0`}
                tabIndex={hidden ? -1 : 0}
                aria-hidden={hidden}
            >
                {image}
            </button>
        );
    };

    return (
        <section
            className={className}
            aria-roledescription="carousel"
            onMouseEnter={() => setPaused(true)}
            onMouseLeave={() => setPaused(false)}
        >
            <div
                className="relative w-full overflow-hidden rounded-[24px] bg-[#eef2f8]"
                style={{ aspectRatio: ASPECT[variant] ?? ASPECT.mobile, touchAction: "pan-y" }}
                onTouchStart={handleTouchStart}
                onTouchEnd={handleTouchEnd}
                onClickCapture={handleClickCapture}
            >
                <div
                    className="flex h-full transition-transform duration-500 ease-out"
                    style={{ transform: `translateX(-${current * 100}%)` }}
                >
                    {slides.map(renderSlide)}
                </div>

                {count > 1 && (
                    <>
                        {/* Поверх баннера, по краям: под баннером стрелки просили убрать (задача «стрелки → слайдер»). */}
                        <button
                            type="button"
                            onClick={() => go(current - 1)}
                            aria-label={t("banner_prev", { ns: "index" })}
                            className={arrowClassName("left-2")}
                        >
                            <IoIosArrowBack />
                        </button>
                        <button
                            type="button"
                            onClick={() => go(current + 1)}
                            aria-label={t("banner_next", { ns: "index" })}
                            className={arrowClassName("right-2")}
                        >
                            <IoIosArrowForward />
                        </button>
                    </>
                )}
            </div>

        </section>
    );
}
