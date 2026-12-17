<?php

namespace App\Services;

use App\Enums\ResumeStatus;
use App\Models\Announcement;
use App\Models\City;
use App\Models\Profession\Profession;
use App\Models\User;
use App\Models\UserProfession;
use App\Repositories\UserRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Laravel\Facades\Image;
use Carbon\Carbon;

class UserService
{
    /** Фото профиля показывается кружком ~150px: начинаем с 800px и уменьшаем, пока не влезет в 50 КБ. */
    private const AVATAR_SIZES = [800, 600, 480, 360, 240];

    private const AVATAR_QUALITIES = [85, 75, 65, 55];

    private const AVATAR_MAX_BYTES = 50 * 1024;

    protected $userRepository;

    public function __construct(UserRepository $userRepository)
    {
        $this->userRepository = $userRepository;
    }

    public function getEmployees($filters = [])
    {
        return $this->userRepository->getUsersByRoleName('employee', 10, $filters);
    }


    public function storeUser(array $validatedData)
    {
        // Поле необязательное: без него в запросе ключа нет вовсе, а не null.
        if (! is_null($validatedData['date_of_birth'] ?? null)) {
            $dateOfBirth = Carbon::parse($validatedData['date_of_birth']);
            $validatedData['date_of_birth'] = $dateOfBirth->format('Y-m-d');
            $validatedData['age'] = $dateOfBirth->age;
        }

        $validatedData['password'] = Hash::make($validatedData['password']);
        $validatedData['role_id']  = DB::table('roles')
            ->where('name', $validatedData['role'])
            ->first()
            ->id;

        $user = $this->userRepository->createUser($validatedData);
        $this->getCertificates($user);

        return $user;
    }

    public function getCertificates(User $user): void
    {
        // Certificate enrichment via the Bitrix CRM is optional. A slow or
        // unreachable CRM (cURL timeouts / DNS failures) must never break — or
        // roll back — user registration, so every failure is swallowed here.
        try {
            $response = Http::connectTimeout(3)
                ->timeout(6)
                ->get(config('services.bitrix.uri') . 'crm.duplicate.findbycomm?type=PHONE&entity_type=CONTACT&values[]=' . $user->phone);

            if ($response->successful()) {
                $data = $response->json();
                if (!empty($data['result']['CONTACT'])) {
                    $contactId = $data['result']['CONTACT'][0];
                    $this->assignCertificate('work', $contactId, $user);
                    $this->assignCertificate('digital', $contactId, $user);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('CRM certificate lookup failed during registration', [
                'user_id' => $user->id,
                'error'   => $e->getMessage(),
            ]);
        }
    }

    protected function assignCertificate(string $type, int $contactId, User $user): void
    {
        $professionMap = [
            "Швея 3-го разряда"                                          => 1,
            "Модельер-конструктор"                                       => 2,
            "Бариста"                                                    => 3,
            "Продавец-кассир"                                            => 4,
            "Основы розничной торговли"                                  => 4,
            "Основы изготовления корпусной мебели"                       => 5,
            "Сборка корпусной мебели"                                    => 5,
            "Ремонт обуви и изготовление ключей"                         => 6,
            "Электрогазосварщик 3-го разряда"                            => 7,
            "Учет и налогообложение малого бизнеса"                      => 8,
            "SMM для микробизнеса"                                       => 9,
            "Мобилограф"                                                 => 10,
            "Таргетолог"                                                 => 11,
            "Графический дизайнер"                                       => 12,
            "Видеомонтаж"                                                => 13,
            "Веб-дизайн + Создание и разработка сайта"                   => 14,
            "Маркетплейс"                                                => 15,
            "Основы торговли на Wildberries"                             => 15,
            "Базовые цифровые навыки"                                    => 16,
            "Контент-криэйтор"                                           => 17,
            "Торговля на Kaspi-магазине"                                 => 18,
            "Автоспециалист по замене масла и автошин"                   => 19,
            "Специалист по замене масла и автошин"                       => 19,
            "Маляр по полимерно-порошковой покраске"                     => 20,
            "Основы дизайна интерьера жилых помещений"                   => 21,
            "Менеджер по продажам"                                       => 22,
            "Пекарь"                                                     => 23,
            "Электромонтажник 2-го разряда"                              => 24,
            "Искусственный интеллект для торговли и бизнеса"             => 25,
            "Разработка сайтов"                                          => 26,
            "Графический дизайн"                                         => 27,
            "Универсальный сотрудник общепита (официант, администратор)" => 28,
        ];

        $baseUri = config('services.bitrix.uri');
        $path    = $type == 'digital' ? "digital_certificates.certificates.list?contact_id={$contactId}" : "working_certificates.certificates.list?contact_id={$contactId}";

        $response = Http::get($baseUri . $path);
        if ($response->successful()) {
            $data = $response->json();
            if (!empty($data['result'])) {
                foreach ($data['result'] as $certificate) {
                    $professionId = $professionMap[$this->cleanString($certificate['PROFESSION']['NAME_RU'])] ?? null;
                    if (!$professionId) {
                        continue;
                    }
                    $params = [
                        'type'               => $type,
                        'bitrix_id'          => $certificate['ID'],
                        'user_id'            => $user->id,
                        'profession_id'      => $professionId,
                        'certificate_number' => $certificate['NUMBER'],
                        'certificate_link'   => $certificate['LINK'],
                    ];
                    UserProfession::query()
                        ->updateOrCreate(
                            [
                                'user_id'            => $user->id,
                                'profession_id'      => $professionId,
                                'certificate_number' => $certificate['NUMBER'],
                            ],
                            $params
                        );
                    $user->update(['is_graduate' => 1]);
                }
            }
        }
    }

    private function cleanString($str): string
    {
        // Удаление неразрывных пробелов (включая \u{A0})
        $str = preg_replace('/\x{00A0}/u', ' ', $str);

        // Замена множественных пробелов на один
        $str = preg_replace('/\s+/u', ' ', $str);

        // Обрезка пробелов по краям
        return trim($str);
    }

    /**
     * Check if the user already has the profession with the given certificate.
     *
     * @param int $user_id
     * @param string $certificate_number
     * @param int $profession_id
     * @return bool
     */
    protected function hasUserProfession($user_id, $certificate_number, $profession_id)
    {
        return DB::table('user_professions')
            ->where('user_id', $user_id)
            ->where('certificate_number', $certificate_number)
            ->where('profession_id', $profession_id)
            ->exists();
    }

    public function updateUser($user, array $validatedData)
    {
        $oldAvatar = $user->image_url;

        if (isset($validatedData['avatar'])) {
            $validatedData['image_url'] = $this->storeAvatar($validatedData['avatar']);
        }
        if (!empty($validatedData['password'])) {
            $validatedData['password'] = Hash::make($validatedData['password']);
        } else {
            unset($validatedData['password']);
        }

        $this->userRepository->updateUser($user, $validatedData);

        // Старое фото — только после сохранения: при ошибке профиль не остался бы без фото.
        if (isset($validatedData['image_url'])) {
            $this->deleteAvatarFile($oldAvatar);
        }

        if (isset($validatedData['professions_ids']) && isset($validatedData['certificate_numbers'])) {
            $this->userRepository->deleteUserProfessions($user->id);
            foreach ($validatedData['professions_ids'] as $index => $profession_id) {
                $this->userRepository->addUserProfession(
                    $user->id,
                    $profession_id,
                    $validatedData['certificate_numbers'][$index] ?? null
                );
            }
        }

        return $user;
    }

    /** Убрать фото профиля: остаётся стандартная заглушка, файл удаляется с сервера. */
    public function deleteAvatar(User $user): void
    {
        $avatar = $user->image_url;

        if (User::isDefaultAvatar($avatar)) {
            return;
        }

        $this->userRepository->updateUser($user, ['image_url' => User::DEFAULT_AVATAR]);
        $this->deleteAvatarFile($avatar);
    }

    /**
     * Уменьшает и пересжимает фото до 50 КБ: сначала снижает качество, потом размер (WebP, если GD
     * собран с ним, иначе JPEG; прозрачный фон PNG становится белым). Фото, которое GD не смог
     * прочитать (HEIC и т. п.), — понятная ошибка в форме, а не «Произошла ошибка при обновлении профиля».
     */
    protected function storeAvatar(UploadedFile $file): string
    {
        try {
            $image = Image::read($file);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['avatar' => __('validation.custom.avatar.mimes')]);
        }

        $extension = function_exists('imagewebp') ? 'webp' : 'jpg';

        foreach (self::AVATAR_SIZES as $size) {
            $image->scaleDown(width: $size, height: $size);

            foreach (self::AVATAR_QUALITIES as $quality) {
                $contents = (string) ($extension === 'webp' ? $image->toWebp($quality) : $image->toJpeg($quality));

                if (strlen($contents) <= self::AVATAR_MAX_BYTES) {
                    break 2;
                }
            }
        }

        $path = 'avatars/'.Str::random(40).'.'.$extension;
        Storage::disk('public')->put($path, $contents);

        return $path;
    }

    /** Заглушку не трогаем — это не загрузка пользователя. */
    private function deleteAvatarFile(?string $path): void
    {
        if (! User::isDefaultAvatar($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    public function determineUserStatuses(array $validated): array
    {
        $mappings = [
            'ipStatus1' => [
                'no'  => ['ip' => 'Нет ИП', 'ip_kz' => 'ЖК жоқ'],
                'yes' => ['ip' => 'Есть ИП', 'ip_kz' => 'ЖК бар'],
            ],
            'ipStatus2' => [
                'no'  => ['status' => 'Не в активном поиске', 'status_kz' => 'Жұмыс іздеп жүрген жоқпын'],
                'yes' => ['status' => 'В активном поиске', 'status_kz' => 'Жұмыс іздеп жүрмін'],
            ],
            'ipStatus3' => [
                'no'  => ['work_status' => 'Ищет заказы', 'work_status_kz' => 'Тапсырыс орындаушы'],
                'yes' => ['work_status' => 'Ищет работу', 'work_status_kz' => 'Мен тұрақты жұмыс іздеймін'],
            ],
        ];

        $statuses = [];
        foreach ($mappings as $field => $values) {
            $selectedValue = $validated[$field] ?? null;
            if (isset($values[$selectedValue])) {
                $statuses = array_merge($statuses, $values[$selectedValue]);
            }
        }

        return $statuses;
    }

    public function getAllProfessions()
    {
        return Profession::query()
            ->select('id', 'name_ru', 'name_kz')
            ->orderBy('name_ru')
            ->get();
    }

    public function getEmployeeCities()
    {
        return City::query()
            ->orderBy('order_id')
            ->whereIn('title', DB::table('user_resumes')
                ->where('status', ResumeStatus::ACTIVE->value)
                ->whereNotNull('city')
                ->where('city', '!=', '')
                ->distinct()
                ->pluck('city')
                ->toArray())
            ->pluck('title');
    }

    public function getUserWithProfessionsAndPortfolio($userId)
    {
        return $this->userRepository->findUserById($userId);
    }

    public function getUserProfessions($userId)
    {
        return $this->userRepository->getUserWithProfessions($userId);
    }

    public function getUserProfessionIds($userId)
    {
        return $this->userRepository->getUserProfessionIds($userId);
    }

    public function getUsersByProfessionIds($professionIds)
    {
        return $this->userRepository->findUsersByProfessionIds($professionIds);
    }

    public function getLatestAnnouncements($limit = 6)
    {
        return Announcement::take($limit)->get();
    }

    public function rateUser($userId, $rating)
    {
        $user = $this->userRepository->findUserById($userId);

        if ($user) {
            $calculated_rating = ($user->rating + $rating) / ($user->rating_count + 1);

            $this->userRepository->updateUser($user, [
                'rating'       => $calculated_rating,
                'rating_count' => $user->rating_count + 1,
            ]);

            return $user;
        }

        throw new \Exception("User not found");
    }
}
