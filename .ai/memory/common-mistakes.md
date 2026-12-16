# Memory: Common mistakes (чего избегать)

Типовые ошибки при работе с этим проектом. Дополняй по мере обнаружения.

- ❌ **Писать логику/запросы в контроллере.** Логика → Service, запросы → Repository.
- ❌ **Вводить Resources/Policies/Events/DTO/Actions.** Их в проекте нет; используй принятые паттерны.
- ❌ **Добавлять строку в одну локаль.** Нужны и `public/locales/ru`, и `public/locales/kz`,
  плюс регистрация namespace в `ns` (`resources/js/i18n.js`).
- ❌ **Редактировать старые миграции.** Только новые миграции; старые трогать нельзя.
- ❌ **Полагаться на sqlite по умолчанию.** Рабочая СУБД — MySQL из `.env`.
- ❌ **Менять Blade-экран как React (и наоборот).** Сначала определить тип админ-экрана.
- ❌ **Магические строки статусов/ролей.** Только enums (`AdStatus`, `Roles`, ...).
- ❌ **Обращаться к `name_ru` напрямую**, когда есть локализованный `$model->name` (Multilingual).
- ❌ **Подмешивать новые UI-библиотеки.** Использовать уже принятые (antd/tailwind/headless/lucide).
- ❌ **Реальные вызовы внешних API в тестах** (Bitrix/SMSC/Gender) — мокать.
- ❌ **Коммитить секреты** (`SMSC_*`, `BITRIX_URI`, `GENDER_API_*`, `APP_KEY`).
- ❌ **Копировать опечатки в именах** (`Adress`, `Equimpments`) в новые сущности (существующие — не
  переименовывать).
- ❌ **Повторять имя маршрута или оставлять маршрут без `->name()` внутри группы с `name('x.')`.**
  Безымянный маршрут в такой группе получает имя `x.` — это тоже дубль. С дублем
  `route:cache` падает; в `docker/entrypoint.sh` он не фатален (`|| true`), поэтому на проде
  кэш маршрутов молча пропадёт. Ловит `tests/Feature/RouteNamesTest.php`.
- ❌ **Хранить «да/нет» строкой (varchar) и слать его в Inertia-props.** В JS строка `"0"` истинна,
  поэтому `{value ? 'Да' : 'Нет'}` врёт для всех, кто ответил «нет», а PHP (PDF, админ-Blade)
  в том же месте показывает правильно — отсюда «в админке одно, на сайте другое». Колонка должна
  быть `boolean` + каст в модели. Было с `user_resumes.ip_status` (1048 резюме), см.
  `2026_11_23_000000_change_ip_status_to_boolean_on_user_resumes_table`. Меняя тип на boolean,
  проверь формы: AntD Select хранит значения строками `'0'/'1'`, `true.toString()` их не выберет.

- **`timestamp NOT NULL` без default в миграции** (2026-12-14). На проде MySQL с
  `explicit_defaults_for_timestamp=OFF` и строгим режимом: вторая такая колонка получает `0000-00-00`
  и `CREATE TABLE` падает (1067), а локально и в тестах всё проходит. Пиши `->useCurrent()` или
  `->nullable()`; новые миграции перед деплоем гоняй на чистой базе после
  `SET GLOBAL explicit_defaults_for_timestamp=0` (и верни `=1`).

## Команды в контейнере от root ломают storage (2026-12-17)
`docker compose exec app …` по умолчанию идёт от root. Artisan-команды, которые пишут в `storage/`
(tinker с рендером шаблонов, `view:cache`, миграции с файлами), оставляют файлы root, и сайт падает:
`file_put_contents(storage/framework/views/…): Permission denied` (php-fpm работает от www-data).
Запускать с `-u www-data`; починка — `docker compose exec -T app chown -R www-data:www-data storage bootstrap/cache`.

