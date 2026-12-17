import React, {useState, useEffect} from 'react';
import {useTranslation} from 'react-i18next';
import { hasRealEmail } from '@/utils/email';
import { avatarSrc, hasAvatar } from '@/utils/avatar';
import GuestLayout from "@/Layouts/GuestLayout";
import 'tailwindcss/tailwind.css';
import {router, useForm} from '@inertiajs/react';
import {Upload, Button, notification, Input, Modal} from 'antd';
import {DeleteOutlined, UploadOutlined} from '@ant-design/icons';

/** Те же ограничения, что на сервере (User\ProfileUpdateRequest): до 4 МБ, JPG/PNG/WebP. */
const AVATAR_MAX_BYTES = 4 * 1024 * 1024;
const AVATAR_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

const UpdateUser = ({user, roles}) => {
    const {t} = useTranslation();
    const employeeRole = 2;
    const getIpStatusValue = (value) => {
        if (value === 'Нет ИП') {
            return 'no';
        }

        if (value === 'Есть ИП') {
            return 'yes';
        }

        return '';
    };
    const getSearchStatusValue = (value) => {
        if (value === 'Не в активном поиске') {
            return 'no';
        }

        if (value === 'В активном поиске') {
            return 'yes';
        }

        return '';
    };
    const getWorkStatusValue = (value) => {
        if (value === 'Ищет заказы') {
            return 'no';
        }

        if (value === 'Ищет работу') {
            return 'yes';
        }

        return '';
    };

    const {data, setData, post, processing, errors, clearErrors} = useForm({
        name: user.name || '',
        // Заглушку «почты нет» в поле не показываем — пустое поле сохранится как раньше.
        email: hasRealEmail(user.email) ? user.email : '',
        date_of_birth: user.date_of_birth || '',
        phone: user.phone || '',
        ipStatus1: getIpStatusValue(user.ip),
        ipStatus2: getSearchStatusValue(user.status),
        ipStatus3: getWorkStatusValue(user.work_status),
        avatar: null,
        description: user.description || '',
        is_graduate: user.is_graduate,
        password: '',
        password_confirmation: '',
        role_id: user.role_id
    });


    const [avatarPreview, setAvatarPreview] = useState(avatarSrc(user.image_url));
    const [avatarError, setAvatarError] = useState('');

    // Update avatar preview when user.image_url changes
    useEffect(() => {
        setAvatarPreview(avatarSrc(user.image_url));
    }, [user.image_url]);

    useEffect(() => {
        if (data.role_id == employeeRole) {
            setData((prev) => ({
                ...prev,
            }));
        } else {
            setData((prev) => ({
                ...prev,
            }));
        }
    }, [data.role_id]);

    const handleChange = (e) => {
        const {name, value} = e.target;
        const newValue = name === 'age' ? parseInt(value, 10) : value;
        setData(name, newValue);
    };

    const handleAvatarUpload = (file) => {
        // Сразу объясняем, что не так, — до отправки формы.
        if (!AVATAR_TYPES.includes(file.type)) {
            setAvatarError(t('avatar_wrong_type', {ns: 'register'}));
            return false;
        }
        if (file.size > AVATAR_MAX_BYTES) {
            setAvatarError(t('avatar_too_big', {ns: 'register'}));
            return false;
        }

        setAvatarError('');
        clearErrors('avatar');
        setData('avatar', file);
        const reader = new FileReader();
        reader.onload = (e) => setAvatarPreview(e.target.result);
        reader.readAsDataURL(file);
        return false;
    };

    // Фото убирается сразу, без сохранения формы: остаётся стандартная заглушка.
    const confirmDeleteAvatar = () => {
        Modal.confirm({
            title: t('delete_avatar_confirm', {ns: 'register'}),
            okText: t('delete_avatar', {ns: 'register'}),
            okButtonProps: {danger: true},
            cancelText: t('cancel', {ns: 'header'}),
            onOk: () => router.delete(route('avatar.delete'), {
                preserveScroll: true,
                onSuccess: () => notification.success({message: t('avatar_deleted', {ns: 'register'})}),
            }),
        });
    };

    const handleSubmit = (e) => {
        e.preventDefault();

        if (!data.avatar) {
            clearErrors('avatar');
        }

        post('/update', {
            forceFormData: true,
            data,
            onSuccess: () => {
                notification.success({
                    message: t('profile_successfully_updated', {ns: 'register'}),
                });
            },
            onError: (errors) => {
                // Настоящая причина (дата рождения, размер фото, почта…), а не только «ошибка».
                notification.error({
                    message: t('profile_update_error', {ns: 'register'}),
                    description: Object.values(errors)[0],
                });
            }
        });
    };

    return (
        <GuestLayout>
            <div className="grid grid-cols-1 md:grid-cols-7">
                <div className="bg-white col-span-5 rounded-lg p-6">
                    <div className="text-left mb-4">
                        {avatarPreview ? (
                            <img src={avatarPreview} alt="Avatar Preview"
                                 className="w-[150px] h-[150px] object-cover rounded-full border border-gray-300 mx-auto md:mx-0"/>
                        ) : (
                            <div
                                className="w-[150px] h-[150px] rounded-full border border-gray-300 flex items-center justify-center mx-auto md:mx-0">
                                <span className="text-gray-500">{t('no_avatar', {ns: 'register'})}</span>
                            </div>
                        )}
                        <Upload
                            id="avatar"
                            beforeUpload={handleAvatarUpload}
                            showUploadList={false}
                            accept="image/jpeg,image/png,image/webp"
                            className='mt-4 block mx-auto md:mx-0'
                        >
                            <Button icon={<UploadOutlined/>}>{t('upload_button', {ns: 'register'})}</Button>
                        </Upload>
                        {hasAvatar(user.image_url) && !data.avatar && (
                            <Button
                                danger
                                type="link"
                                icon={<DeleteOutlined/>}
                                onClick={confirmDeleteAvatar}
                                className="mt-2 block px-0 mx-auto md:mx-0"
                            >
                                {t('delete_avatar', {ns: 'register'})}
                            </Button>
                        )}
                        {(avatarError || errors.avatar) && (
                            <div className="text-red-500 text-sm mt-1">{avatarError || errors.avatar}</div>
                        )}
                    </div>
                    <form onSubmit={handleSubmit} className="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div className="mb-2">
                            <label className="block text-gray-500 text-sm font-bold mb-2" htmlFor="name">
                                {data.role_id == employeeRole ? t('name_label', {ns: 'register'}) : t('company_name_label', {ns: 'register'})}
                            </label>
                            <input
                                type="text"
                                id="name"
                                name="name"
                                value={data.name}
                                onChange={handleChange}
                                className="appearance-none border rounded w-full border-gray-300 py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline"
                            />
                            {errors.name && <div className="text-red-500 text-sm">{errors.name}</div>}
                        </div>
                        <div className="mb-2">
                            <label className="block text-gray-500 text-sm font-bold mb-2" htmlFor="email">
                                {t('email_optional', {ns: 'register'})}
                            </label>
                            <input
                                type="email"
                                id="email"
                                name="email"
                                value={data.email}
                                onChange={handleChange}
                                className="appearance-none border rounded w-full py-2 px-3 border-gray-300 text-gray-700 leading-tight focus:outline-none focus:shadow-outline"
                            />
                            {errors.email && <div className="text-red-500 text-sm">{errors.email}</div>}
                        </div>
                        {data.role_id == employeeRole && (
                            <>
                                <div className="mb-2">
                                    <label className="block text-gray-500 text-sm font-bold mb-2"
                                           htmlFor="date_of_birth">
                                        {t('date_of_birth', {ns: 'register'})}
                                    </label>
                                    <input
                                        id="date_of_birth"
                                        value={data.date_of_birth}
                                        name="date_of_birth"
                                        type="date"
                                        onChange={handleChange}
                                        className="w-full appearance-none border rounded py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline"
                                    />
                                    {errors.date_of_birth &&
                                        <div className="text-red-500 text-sm">{errors.date_of_birth}</div>}
                                </div>
                                <div className="mb-4">
                                    <label className="block text-gray-500 text-sm font-bold mb-2" htmlFor="ipStatus1">
                                        {t('ipStatus1', {ns: 'register'})}
                                    </label>
                                    <select
                                        id="ipStatus1"
                                        value={data.ipStatus1}
                                        onChange={e => setData('ipStatus1', e.target.value)}
                                        className="appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline"
                                    >
                                        <option value="" disabled>{t('select_option', {ns: 'register'})}</option>
                                        <option value="no">{t('option1', {ns: 'register'})}</option>
                                        <option value="yes">{t('option2', {ns: 'register'})}</option>
                                    </select>
                                    {errors.ipStatus1 && <div className="text-red-500 text-sm">{errors.ipStatus1}</div>}
                                </div>
                                <div className="mb-4">
                                    <label className="block text-gray-500 text-sm font-bold mb-2" htmlFor="ipStatus2">
                                        {t('ipStatus2', {ns: 'register'})}
                                    </label>
                                    <select
                                        id="ipStatus2"
                                        value={data.ipStatus2}
                                        onChange={e => setData('ipStatus2', e.target.value)}
                                        className="appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline"
                                    >
                                        <option value="" disabled>{t('select_option', {ns: 'register'})}</option>
                                        <option value="no">{t('option3', {ns: 'register'})}</option>
                                        <option value="yes">{t('option4', {ns: 'register'})}</option>
                                    </select>
                                    {errors.ipStatus2 && <div className="text-red-500 text-sm">{errors.ipStatus2}</div>}
                                </div>
                                <div className="mb-4">
                                    <label className="block text-gray-500 text-sm font-bold mb-2" htmlFor="ipStatus3">
                                        {t('ipStatus3', {ns: 'register'})}
                                    </label>
                                    <select
                                        id="ipStatus3"
                                        value={data.ipStatus3}
                                        onChange={e => setData('ipStatus3', e.target.value)}
                                        className="appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline"
                                    >
                                        <option value="" disabled>{t('select_option', {ns: 'register'})}</option>
                                        <option value="no">{t('option5', {ns: 'register'})}</option>
                                        <option value="yes">{t('option6', {ns: 'register'})}</option>
                                    </select>
                                    {errors.ipStatus3 && <div className="text-red-500 text-sm">{errors.ipStatus3}</div>}
                                </div>
                            </>
                        )}
                        {data.role_id != employeeRole && (
                            <div className="mb-2 col-span-1 md:col-span-2">
                                <label className="block text-gray-500 text-sm font-bold mb-2" htmlFor="description">
                                    {t('description_label', {ns: 'register'})}
                                </label>
                                <textarea
                                    name='description'
                                    id='description'
                                    value={data.description}
                                    onChange={handleChange}
                                    className="w-full rounded appearance-none border border-gray-300 px-3 py-2 text-gray-700 leading-tight focus:outline-none focus:shadow-outline"
                                />
                                {errors.description && <div className="text-red-500 text-sm">{errors.description}</div>}
                            </div>
                        )}

                        <div className="mb-2">
                            <label className="block text-gray-500 text-sm font-bold mb-2" htmlFor="password">
                                {t('password_label', {ns: 'register'})}
                            </label>
                            <Input.Password
                                id="password"
                                name="password"
                                value={data.password}
                                onChange={handleChange}
                                className="w-full"
                            />
                            {errors.password && <div className="text-red-500 text-sm">{errors.password}</div>}
                        </div>

                        <div className="mb-2">
                            <label className="block text-gray-500 text-sm font-bold mb-2"
                                   htmlFor="password_confirmation">
                                {t('password_confirmation_label', {ns: 'register'})}
                            </label>
                            <Input.Password
                                id="password_confirmation"
                                name="password_confirmation"
                                value={data.password_confirmation}
                                onChange={handleChange}
                                className="w-full"
                            />
                            {errors.password_confirmation &&
                                <div className="text-red-500 text-sm">{errors.password_confirmation}</div>}
                        </div>
                        <div className="mb-4">
                            <label className="block text-gray-500 text-sm font-bold mb-2" htmlFor="role_id">
                                {t('role', {ns: 'register'})}
                            </label>
                            <select
                                id="role_id"
                                value={data.role_id}
                                onChange={e => setData('role_id', e.target.value)}
                                className="appearance-none border rounded w-full py-2 px-3 text-gray-700 leading-tight focus:outline-none focus:shadow-outline"
                            >
                                {Object.entries(roles).map(([value, label]) => (
                                    <option value={value}>{label}</option>
                                ))}
                            </select>
                            {errors.role_id && <div className="text-red-500 text-sm">{errors.role_id}</div>}
                        </div>
                        <div className="flex items-center justify-between col-span-1 md:col-span-2">
                            <button
                                type="submit"
                                className="bg-blue-500 w-full hover:bg-blue-600 transition-all duration-100 text-white font-bold py-2 px-4 rounded-lg focus:outline-none focus:shadow-outline"
                                disabled={processing}
                            >
                                {t('save', {ns: 'register'})}
                            </button>
                        </div>
                    </form>
                </div>
                <div className='md:block hidden col-span-2 border-l border-gray-200 sticky top-0 h-screen'>
                </div>
            </div>
        </GuestLayout>
    );
};

export default UpdateUser;
