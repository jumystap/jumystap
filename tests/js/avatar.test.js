import { describe, expect, it } from 'vitest';
import { avatarSrc, hasAvatar, DEFAULT_AVATAR_SRC } from '@/utils/avatar';

describe('avatar', () => {
    it('treats the column default, empty and "0" as no photo', () => {
        for (const value of ['/avatars/default.png', '', '0', null, undefined]) {
            expect(hasAvatar(value)).toBe(false);
            expect(avatarSrc(value)).toBe(DEFAULT_AVATAR_SRC);
        }
    });

    it('builds the storage URL for an own photo, also for old paths with a leading slash', () => {
        expect(avatarSrc('avatars/abc.jpg')).toBe('/storage/avatars/abc.jpg');
        expect(avatarSrc('/avatars/profile-2.jpg')).toBe('/storage/avatars/profile-2.jpg');
    });
});
