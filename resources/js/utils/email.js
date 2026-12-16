/**
 * Почта-заглушка тех, кто её не указал (User::NO_EMAIL на сервере, при регистрации —
 * «<телефон>@noemail.local»). Такую не показываем и не подставляем в формы.
 */
export const hasRealEmail = (email) =>
    Boolean(email) && !String(email).trim().toLowerCase().endsWith('@noemail.local');
