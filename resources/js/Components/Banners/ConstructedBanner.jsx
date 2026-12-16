import React from "react";
import "../../../css/banner.css";

/**
 * «Удалось найти *работу?*» → [{text: "Удалось найти ", accent: false}, {text: "работу?", accent: true}].
 * Тот же разбор — в предпросмотре админки (admin/banners/_form.blade.php).
 */
export const parseHeadline = (headline) =>
    String(headline ?? "")
        .split(/(\*[^*]+\*)/)
        .filter(Boolean)
        .map((part) =>
            part.length > 2 && part.startsWith("*") && part.endsWith("*")
                ? { text: part.slice(1, -1), accent: true }
                : { text: part, accent: false }
        );

/** CSS-переменные баннера из цветов темы (BannerTheme / banners.colors). */
export const bannerStyle = (colors = {}) => ({
    "--jt-banner-bg-from": colors.bg_from,
    "--jt-banner-bg-to": colors.bg_to,
    "--jt-banner-title": colors.title,
    "--jt-banner-accent": colors.accent,
    "--jt-banner-text": colors.text,
    "--jt-banner-button-bg": colors.button_bg,
    "--jt-banner-button-text": colors.button_text,
});

/**
 * Баннер, собранный в конструкторе админки: заголовок, описание, «кнопка» (рисунок — нажимается
 * весь баннер), иллюстрация справа. Вёрстка и размеры — resources/css/banner.css.
 */
export default function ConstructedBanner({ banner, variant = "mobile", language = "ru" }) {
    const content = banner.content?.[language === "kz" ? "kz" : "ru"] ?? banner.content?.ru ?? {};

    return (
        <div className={`jt-banner jt-banner--${variant}`} style={bannerStyle(banner.colors)}>
            <div className="jt-banner__text">
                <p className="jt-banner__headline">
                    {parseHeadline(content.headline).map((part, index) =>
                        part.accent ? (
                            <span key={index} className="jt-banner__accent">{part.text}</span>
                        ) : (
                            <React.Fragment key={index}>{part.text}</React.Fragment>
                        )
                    )}
                </p>
                {content.text && <p className="jt-banner__desc">{content.text}</p>}
                {content.button && <span className="jt-banner__button">{content.button}</span>}
            </div>
            {banner.illustration && (
                <div className="jt-banner__art">
                    <img src={banner.illustration} alt="" draggable={false} />
                </div>
            )}
        </div>
    );
}
