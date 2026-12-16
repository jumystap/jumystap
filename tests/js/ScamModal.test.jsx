import React from 'react';
import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';

vi.mock('axios');
vi.mock('react-i18next', () => ({
    useTranslation: () => ({ t: (key) => key, i18n: { language: 'ru' } }),
}));

let pageProps = {};
vi.mock('@inertiajs/react', () => ({ usePage: () => ({ props: pageProps }) }));

const { default: ScamModal } = await import('@/Components/ScamModal');

describe('ScamModal', () => {
    it('кроме формы жалобы, предлагает написать в WhatsApp поддержки из настроек админки', () => {
        pageProps = { contacts: { whatsappHref: 'https://wa.me/77010000000?text=hi', whatsappNumber: '77010000000' } };
        render(<ScamModal isOpen onClose={vi.fn()} />);

        const whatsapp = screen.getByRole('link', { name: 'write_whatsapp' });
        expect(whatsapp).toHaveAttribute('href', 'https://wa.me/77010000000?text=hi');
        expect(whatsapp).toHaveAttribute('target', '_blank');
        expect(whatsapp).toHaveAttribute('rel', 'noopener noreferrer');
        expect(screen.getByText('send')).toBeInTheDocument();
    });

    it('без prop contacts берёт номер поддержки по умолчанию', () => {
        pageProps = {};
        render(<ScamModal isOpen onClose={vi.fn()} />);

        const href = screen.getByRole('link', { name: 'write_whatsapp' }).getAttribute('href');
        expect(href).toMatch(/^https:\/\/wa\.me\/77072213131\?text=/);
        expect(decodeURIComponent(href)).toContain('пишу с сайта JUMYSTAP');
    });

    it('закрытое окно ничего не рисует', () => {
        const { container } = render(<ScamModal isOpen={false} onClose={vi.fn()} />);

        expect(container).toBeEmptyDOMElement();
    });
});
