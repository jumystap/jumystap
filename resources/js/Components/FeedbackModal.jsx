import React, { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import axios from 'axios';
import { notification, Button, Checkbox, ConfigProvider, Spin } from 'antd';
import { loadApplicationCourses } from '@/utils/applicationCourses';

export default function FeedbackModal({ isOpen, onClose }) {
    const { t, i18n } = useTranslation('header');
    const [name, setName] = useState('');
    const [phone, setPhone] = useState('');
    const [loading, setLoading] = useState(false);
    const [selectedProfessions, setSelectedProfessions] = useState([]);
    const [error, setError] = useState('');
    const [courses, setCourses] = useState(null);
    const [coursesError, setCoursesError] = useState(false);

    // Список курсов ведётся в админке («Курсы в заявке») и грузится только при открытии.
    useEffect(() => {
        if (!isOpen) return;

        let cancelled = false;
        setCoursesError(false);

        loadApplicationCourses()
            .then((data) => {
                if (!cancelled) setCourses(data);
            })
            .catch(() => {
                if (!cancelled) setCoursesError(true);
            });

        return () => {
            cancelled = true;
        };
    }, [isOpen]);

    // Значение опции — id курса: при смене языка с открытой модалкой выбор не теряется,
    // а в заявку уходят названия на текущем языке, как и раньше.
    const professions = (courses || []).map((course) => ({
        value: course.id,
        label: i18n.language === 'ru' ? course.name_ru : course.name_kz,
    }));

    useEffect(() => {
        if (!isOpen) return;

        const originalOverflow = document.body.style.overflow;
        const originalTouchAction = document.body.style.touchAction;

        document.body.style.overflow = 'hidden';
        document.body.style.touchAction = 'none';

        return () => {
            document.body.style.overflow = originalOverflow;
            document.body.style.touchAction = originalTouchAction;
        };
    }, [isOpen]);

    if (!isOpen) return null;

    const handleProfessionChange = (checkedValues) => {
        setSelectedProfessions(checkedValues);
        setError('');
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        setLoading(true);

        if (selectedProfessions.length === 0) {
            setLoading(false);
            setError(t('please_select_at_least_one_skill'));
            return;
        }

        try {
            await axios.post('/feedback-applications', {
                name,
                phone,
                skills: professions
                    .filter((option) => selectedProfessions.includes(option.value))
                    .map((option) => option.label)
                    .join(', '),
            });

            setLoading(false);
            setName('');
            setPhone('');
            setSelectedProfessions([]);
            onClose();

            notification.success({
                message: t('success'),
                description: t('your_application_has_been_successfully_submitted'),
            });
        } catch {
            setLoading(false);

            notification.error({
                message: t('application_error'),
            });
        }
    };

    return (
        <div className="fixed inset-0 z-[100] font-regular bg-black/50 flex items-center justify-center p-4">
            <div className="bg-white rounded-lg shadow-lg w-full max-w-md mx-auto max-h-[90vh] flex flex-col overflow-hidden">
                <div className="overflow-y-auto overscroll-contain p-6 pb-24">
                    <div className="mb-4">
                        {t('submit_application', { ns: 'header' })}
                    </div>

                    <form
                        onSubmit={handleSubmit}
                        className="flex flex-col gap-4"
                    >
                        <input
                            type="text"
                            className="w-full p-2 border border-gray-300 rounded-lg"
                            placeholder={t('your_name', { ns: 'header' })}
                            value={name}
                            onChange={(e) => setName(e.target.value)}
                            maxLength={255}
                            required
                        />

                        <input
                            type="tel"
                            className="w-full p-2 border border-gray-300 rounded-lg"
                            placeholder={t('your_phone_number', { ns: 'header' })}
                            value={phone}
                            onChange={(e) => setPhone(e.target.value)}
                            maxLength={50}
                            required
                        />

                        <div>
                            <div className="mb-2 text-gray-500">
                                {t('select_desired_skills', { ns: 'header' })}:
                            </div>

                            <ConfigProvider
                                theme={{
                                    token: {
                                        fontSize: 16,
                                    },
                                }}
                            >
                                <div className="max-h-48 overflow-y-auto overscroll-contain pr-2">
                                    {coursesError ? (
                                        <div className="text-red-500">{t('courses_load_error')}</div>
                                    ) : courses === null ? (
                                        <Spin />
                                    ) : professions.length === 0 ? (
                                        <div className="text-gray-500">{t('no_courses_available')}</div>
                                    ) : (
                                        <Checkbox.Group
                                            options={professions}
                                            value={selectedProfessions}
                                            onChange={handleProfessionChange}
                                            className="checkbox-group-custom flex flex-col"
                                        />
                                    )}
                                </div>
                            </ConfigProvider>

                            {error && (
                                <div className="text-red-500 mt-2">{error}</div>
                            )}
                        </div>

                        <Checkbox className="mt-2" required>
                            {t('confirm_astana_residence', { ns: 'header' })}
                        </Checkbox>

                        <div className="flex justify-end gap-2 mt-4">
                            <Button
                                type="button"
                                className="px-4 py-2 bg-gray-300 rounded-lg"
                                onClick={onClose}
                            >
                                {t('cancel', { ns: 'header' })}
                            </Button>

                            <Button
                                type="primary"
                                htmlType="submit"
                                loading={loading}
                                className="bg-[#F36706] hover:bg-orange-500 text-white rounded-lg"
                            >
                                {t('send', { ns: 'header' })}
                            </Button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    );
}
