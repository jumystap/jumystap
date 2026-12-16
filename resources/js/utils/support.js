import { usePage } from "@inertiajs/react";

/**
 * Запасные значения на случай, если prop contacts не пришёл. Настоящие задаются в админке:
 * «Настройки» → «Контакты и соцсети» (SiteContactsService).
 */
export const DEFAULT_CONTACTS = {
    telegramUrl: "https://t.me/jumystapjobs",
    instagramUrl: "https://www.instagram.com/joltap.kz/",
    youtubeUrl: "https://www.youtube.com/@JOLTAP",
    phone: "+7 707 221 31 31",
    phoneHref: "tel:+77072213131",
    whatsappNumber: "77072213131",
    whatsappHref: "https://wa.me/77072213131?text=%D0%97%D0%B4%D1%80%D0%B0%D0%B2%D1%81%D1%82%D0%B2%D1%83%D0%B9%D1%82%D0%B5%2C%20%D0%BF%D0%B8%D1%88%D1%83%20%D1%81%20%D1%81%D0%B0%D0%B9%D1%82%D0%B0%20JUMYSTAP",
    email: "janamumkindik@gmail.com",
};

/** Телефон, почта и соцсети сайта из общего prop contacts. */
export function useContacts() {
    const contacts = usePage().props?.contacts;

    return { ...DEFAULT_CONTACTS, ...(contacts ?? {}) };
}

/** WhatsApp поддержки со своим текстом первого сообщения. */
export const supportWhatsappLink = (contacts, text) =>
    `https://wa.me/${contacts.whatsappNumber}?text=${encodeURIComponent(text)}`;
