import React from 'react';
import { render, screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import axios from 'axios';

vi.mock('axios');

let language = 'ru';
vi.mock('react-i18next', () => ({
    useTranslation: () => ({ t: (key) => key, i18n: { language } }),
}));

vi.mock('antd', async (importOriginal) => ({
    ...(await importOriginal()),
    notification: { success: vi.fn(), error: vi.fn() },
}));

const COURSES = [
    { id: 3, name_ru: 'Пекарь', name_kz: 'Наубайшы' },
    { id: 7, name_ru: 'Бариста', name_kz: 'Бариста kz' },
];

// Загрузчик курсов запоминает ответ на уровне модуля — каждому тесту нужен свежий модуль.
let FeedbackModal;
beforeEach(async () => {
    language = 'ru';
    vi.resetModules();
    ({ default: FeedbackModal } = await import('@/Components/FeedbackModal'));
});

describe('FeedbackModal', () => {
    it('грузит курсы только при открытии модалки', async () => {
        axios.get.mockResolvedValue({ data: COURSES });

        const { rerender } = render(<FeedbackModal isOpen={false} onClose={() => {}} />);
        expect(axios.get).not.toHaveBeenCalled();

        rerender(<FeedbackModal isOpen onClose={() => {}} />);

        expect(await screen.findByText('Пекарь')).toBeInTheDocument();
        expect(screen.getByText('Бариста')).toBeInTheDocument();
        expect(axios.get).toHaveBeenCalledTimes(1);
        expect(axios.get).toHaveBeenCalledWith('/application-courses');
    });

    it('не запрашивает список повторно при повторном открытии', async () => {
        axios.get.mockResolvedValue({ data: COURSES });

        const { rerender } = render(<FeedbackModal isOpen onClose={() => {}} />);
        await screen.findByText('Пекарь');

        rerender(<FeedbackModal isOpen={false} onClose={() => {}} />);
        rerender(<FeedbackModal isOpen onClose={() => {}} />);
        await screen.findByText('Пекарь');

        expect(axios.get).toHaveBeenCalledTimes(1);
    });

    it('показывает казахские названия на казахском интерфейсе', async () => {
        language = 'kz';
        axios.get.mockResolvedValue({ data: COURSES });

        render(<FeedbackModal isOpen onClose={() => {}} />);

        expect(await screen.findByText('Наубайшы')).toBeInTheDocument();
        expect(screen.queryByText('Пекарь')).not.toBeInTheDocument();
    });

    it('отправляет выбранные курсы названиями в порядке списка', async () => {
        const user = userEvent.setup();
        axios.get.mockResolvedValue({ data: COURSES });
        axios.post.mockResolvedValue({ data: {} });
        const onClose = vi.fn();

        render(<FeedbackModal isOpen onClose={onClose} />);
        await user.click(await screen.findByText('Бариста'));
        await user.click(screen.getByText('Пекарь'));
        await user.type(screen.getByPlaceholderText('your_name'), 'Айгерим');
        await user.type(screen.getByPlaceholderText('your_phone_number'), '77011234567');
        await user.click(screen.getByText('confirm_astana_residence'));
        await user.click(screen.getByRole('button', { name: 'send' }));

        await waitFor(() => expect(axios.post).toHaveBeenCalledWith('/feedback-applications', {
            name: 'Айгерим',
            phone: '77011234567',
            skills: 'Пекарь, Бариста',
        }));
        expect(onClose).toHaveBeenCalled();
    });

    it('сообщает об ошибке загрузки и пробует снова при следующем открытии', async () => {
        axios.get.mockRejectedValueOnce(new Error('network')).mockResolvedValueOnce({ data: COURSES });

        const { rerender } = render(<FeedbackModal isOpen onClose={() => {}} />);
        expect(await screen.findByText('courses_load_error')).toBeInTheDocument();

        rerender(<FeedbackModal isOpen={false} onClose={() => {}} />);
        rerender(<FeedbackModal isOpen onClose={() => {}} />);

        expect(await screen.findByText('Пекарь')).toBeInTheDocument();
        expect(axios.get).toHaveBeenCalledTimes(2);
    });

    it('сообщает, когда открытых курсов нет', async () => {
        axios.get.mockResolvedValue({ data: [] });

        render(<FeedbackModal isOpen onClose={() => {}} />);

        expect(await screen.findByText('no_courses_available')).toBeInTheDocument();
    });
});
