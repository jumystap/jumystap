/**
 * Фото профиля: без своего фото в image_url лежит заглушка «/avatars/default.png» (значение колонки
 * по умолчанию, файла нет), у старых записей — пусто или «0». Тогда показываем стандартную картинку.
 */
export const DEFAULT_AVATAR_SRC = '/images/default-avatar.png';

export const hasAvatar = (imageUrl) =>
    Boolean(imageUrl) && imageUrl !== '0' && !String(imageUrl).endsWith('/default.png');

export const avatarSrc = (imageUrl) =>
    hasAvatar(imageUrl) ? `/storage/${String(imageUrl).replace(/^\/+/, '')}` : DEFAULT_AVATAR_SRC;
