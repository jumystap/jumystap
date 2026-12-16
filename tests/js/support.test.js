import { describe, expect, it } from 'vitest';
import { DEFAULT_CONTACTS, supportWhatsappLink } from '@/utils/support';

describe('supportWhatsappLink', () => {
    it('собирает ссылку на WhatsApp поддержки со своим текстом', () => {
        const href = supportWhatsappLink({ ...DEFAULT_CONTACTS, whatsappNumber: '77010000000' }, 'Мне не приходит код. +7 701');

        expect(href).toBe('https://wa.me/77010000000?text=%D0%9C%D0%BD%D0%B5%20%D0%BD%D0%B5%20%D0%BF%D1%80%D0%B8%D1%85%D0%BE%D0%B4%D0%B8%D1%82%20%D0%BA%D0%BE%D0%B4.%20%2B7%20701');
    });
});
