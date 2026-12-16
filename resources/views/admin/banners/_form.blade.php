@php
    /** @var \App\Models\Banner|null $banner */
    $banner = $banner ?? null;
    $kind = old('kind', $banner?->kind?->value ?? 'constructor');
    $theme = old('theme', $banner?->theme?->value ?? 'orange');
    $customColors = old('colors', $banner?->colors ?? \App\Enums\BannerTheme::ORANGE->colors());
    $colorLabels = [
        'bg_from' => 'Фон слева', 'bg_to' => 'Фон справа', 'title' => 'Заголовок', 'accent' => 'Выделение в заголовке',
        'text' => 'Описание', 'button_bg' => 'Кнопка', 'button_text' => 'Текст кнопки',
    ];
    $images = [
        'image_mobile_ru' => ['Телефон, русский', '1080 × 608 (16:9)', true],
        'image_mobile_kz' => ['Телефон, казахский', '1080 × 608 (16:9)', false],
        'image_desktop_ru' => ['Компьютер, русский', '1600 × 533 (3:1)', false],
        'image_desktop_kz' => ['Компьютер, казахский', '1600 × 533 (3:1)', false],
    ];
    $toDatetimeLocal = fn ($value) => $value ? $value->format('Y-m-d\TH:i') : '';
    $illustrationUrl = $bannerService->url($banner?->illustration);
@endphp
<div class="card-body">
    <div class="form-group">
        <label for="title">{{ __('Название') }}</label>
        <input type="text" name="title" id="title" maxlength="255"
               class="form-control @error('title') is-invalid @enderror"
               value="{{ old('title', $banner->title ?? '') }}">
        <small class="form-text text-muted">Для списка в админке и подпись для незрячих. Коротко, о чём баннер.</small>
        @error('title')<span class="invalid-feedback">{{ $message }}</span>@enderror
    </div>

    <div class="form-group">
        <label class="d-block">{{ __('Как сделан баннер') }}</label>
        <div class="btn-group btn-group-toggle" data-toggle="buttons">
            <label class="btn btn-outline-primary @if($kind === 'constructor') active @endif">
                <input type="radio" name="kind" value="constructor" @checked($kind === 'constructor')> Конструктор
            </label>
            <label class="btn btn-outline-primary @if($kind === 'image') active @endif">
                <input type="radio" name="kind" value="image" @checked($kind === 'image')> Готовая картинка
            </label>
        </div>
        <small class="form-text text-muted">Конструктор — текст, тема и иллюстрация, сайт рисует баннер сам. Готовая картинка — от дизайнера.</small>
    </div>

    {{-- Конструктор --}}
    <div data-banner-kind="constructor">
        <div class="row">
            <div class="col-lg-6">
                <div class="row">
                    <div class="col-md-6 form-group">
                        <label for="headline_ru">{{ __('Заголовок (рус)') }} <span class="text-danger">*</span></label>
                        <input type="text" name="headline_ru" id="headline_ru" maxlength="160" data-preview
                               class="form-control @error('headline_ru') is-invalid @enderror"
                               value="{{ old('headline_ru', $banner->headline_ru ?? '') }}" placeholder="Удалось найти *работу?*">
                        @error('headline_ru')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="headline_kz">{{ __('Заголовок (каз)') }}</label>
                        <input type="text" name="headline_kz" id="headline_kz" maxlength="160" data-preview
                               class="form-control @error('headline_kz') is-invalid @enderror"
                               value="{{ old('headline_kz', $banner->headline_kz ?? '') }}">
                        @error('headline_kz')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                    <div class="col-12"><small class="form-text text-muted mt-n2 mb-2">Слова в *звёздочках* выделяются цветом. Пустые казахские поля — показывается русский текст.</small></div>
                    <div class="col-md-6 form-group">
                        <label for="text_ru">{{ __('Описание (рус)') }}</label>
                        <textarea name="text_ru" id="text_ru" rows="2" maxlength="300" data-preview
                                  class="form-control @error('text_ru') is-invalid @enderror">{{ old('text_ru', $banner->text_ru ?? '') }}</textarea>
                        @error('text_ru')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="text_kz">{{ __('Описание (каз)') }}</label>
                        <textarea name="text_kz" id="text_kz" rows="2" maxlength="300" data-preview
                                  class="form-control @error('text_kz') is-invalid @enderror">{{ old('text_kz', $banner->text_kz ?? '') }}</textarea>
                        @error('text_kz')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="button_ru">{{ __('Кнопка (рус)') }}</label>
                        <input type="text" name="button_ru" id="button_ru" maxlength="60" data-preview
                               class="form-control @error('button_ru') is-invalid @enderror"
                               value="{{ old('button_ru', $banner->button_ru ?? '') }}" placeholder="Пройти опрос">
                        @error('button_ru')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                    <div class="col-md-6 form-group">
                        <label for="button_kz">{{ __('Кнопка (каз)') }}</label>
                        <input type="text" name="button_kz" id="button_kz" maxlength="60" data-preview
                               class="form-control @error('button_kz') is-invalid @enderror"
                               value="{{ old('button_kz', $banner->button_kz ?? '') }}">
                        @error('button_kz')<span class="invalid-feedback">{{ $message }}</span>@enderror
                    </div>
                    <div class="col-12"><small class="form-text text-muted mt-n2 mb-2">Кнопка — только рисунок: нажимается весь баннер. Без текста кнопки не будет.</small></div>
                </div>

                <div class="form-group">
                    <label for="theme">{{ __('Тема') }}</label>
                    <select name="theme" id="theme" data-preview class="form-control @error('theme') is-invalid @enderror">
                        @foreach ($themes as $value => $label)
                            <option value="{{ $value }}" @selected($theme === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('theme')<span class="invalid-feedback">{{ $message }}</span>@enderror
                </div>
                <div class="row" id="banner-custom-colors">
                    @foreach ($colorLabels as $key => $label)
                        <div class="col-6 col-md-3 form-group">
                            <label for="color_{{ $key }}" class="small">{{ $label }}</label>
                            <input type="color" name="colors[{{ $key }}]" id="color_{{ $key }}" data-preview
                                   class="form-control form-control-sm @error('colors.'.$key) is-invalid @enderror"
                                   value="{{ $customColors[$key] ?? '#000000' }}">
                            @error('colors.'.$key)<span class="invalid-feedback">{{ $message }}</span>@enderror
                        </div>
                    @endforeach
                </div>

                <div class="form-group">
                    <label for="illustration">{{ __('Иллюстрация справа') }}</label>
                    <input type="file" name="illustration" id="illustration" accept="image/png,image/webp,image/jpeg"
                           class="form-control-file @error('illustration') is-invalid @enderror">
                    <small class="form-text text-muted">
                        Лучше PNG или WebP с прозрачным фоном, до 3 МБ. Необязательно.
                        @if ($banner?->illustration) Выберите файл, чтобы заменить текущую. @endif
                    </small>
                    @if ($banner?->illustration)
                        <div class="custom-control custom-checkbox mt-1">
                            <input type="checkbox" class="custom-control-input" id="remove_illustration" name="remove_images[]" value="illustration">
                            <label class="custom-control-label" for="remove_illustration">Убрать иллюстрацию</label>
                        </div>
                    @endif
                    @error('illustration')<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
                </div>
            </div>

            <div class="col-lg-6">
                <div class="d-flex align-items-center mb-2">
                    <strong>Предпросмотр</strong>
                    <div class="btn-group btn-group-sm ml-3" id="banner-preview-lang">
                        <button type="button" class="btn btn-outline-secondary active" data-lang="ru">RU</button>
                        <button type="button" class="btn btn-outline-secondary" data-lang="kz">KZ</button>
                    </div>
                </div>
                <div class="text-muted small mb-1">Телефон</div>
                <div style="max-width: 380px; border-radius: 24px; overflow: hidden;" id="banner-preview-mobile"></div>
                <div class="text-muted small mt-3 mb-1">Компьютер</div>
                <div style="max-width: 640px; border-radius: 16px; overflow: hidden;" id="banner-preview-desktop"></div>
            </div>
        </div>
    </div>

    {{-- Готовая картинка --}}
    <div data-banner-kind="image">
        <p class="text-muted mb-2">
            Баннер — готовая картинка целиком, с текстом. JPG, PNG или WebP, до 3 МБ.
            Без казахской версии показывается русская. Без картинки для компьютера баннер на компьютере не показывается.
        </p>
        <div class="row">
            @foreach ($images as $field => [$label, $size, $required])
                <div class="col-md-6 form-group">
                    <label for="{{ $field }}">{{ $label }} @if($required)<span class="text-danger">*</span>@endif</label>
                    @if ($banner?->{$field})
                        <div class="mb-2">
                            <img src="{{ $bannerService->url($banner->{$field}) }}" alt="" style="max-width: 100%; max-height: 160px; border-radius: 6px;">
                        </div>
                    @endif
                    <input type="file" name="{{ $field }}" id="{{ $field }}" accept="image/jpeg,image/png,image/webp"
                           class="form-control-file @error($field) is-invalid @enderror">
                    <small class="form-text text-muted">
                        Размер {{ $size }}.
                        @if ($banner?->{$field}) Выберите файл, чтобы заменить текущую. @endif
                    </small>
                    @if (! $required && $banner?->{$field})
                        <div class="custom-control custom-checkbox mt-1">
                            <input type="checkbox" class="custom-control-input" id="remove_{{ $field }}" name="remove_images[]" value="{{ $field }}">
                            <label class="custom-control-label" for="remove_{{ $field }}">Убрать эту картинку</label>
                        </div>
                    @endif
                    @error($field)<span class="invalid-feedback d-block">{{ $message }}</span>@enderror
                </div>
            @endforeach
        </div>
    </div>

    <h5 class="mt-4">При нажатии на баннер</h5>
    <div class="row">
        <div class="col-md-6 form-group">
            <label for="action">{{ __('Действие') }}</label>
            <select name="action" id="action" class="form-control @error('action') is-invalid @enderror">
                @foreach ($actions as $value => $label)
                    <option value="{{ $value }}" @selected(old('action', $banner?->action?->value ?? 'link') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('action')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>
        <div class="col-md-6 form-group" id="banner-url-group">
            <label for="url">{{ __('Ссылка') }}</label>
            <input type="text" name="url" id="url" maxlength="2048" placeholder="https://t.me/jumystapjobs или /announcements"
                   class="form-control @error('url') is-invalid @enderror"
                   value="{{ old('url', $banner->url ?? '') }}">
            @error('url')<span class="invalid-feedback">{{ $message }}</span>@enderror
            <input type="hidden" name="open_in_new_tab" value="0">
            <div class="custom-control custom-checkbox mt-2">
                <input type="checkbox" class="custom-control-input" id="open_in_new_tab" name="open_in_new_tab" value="1"
                    @checked(old('open_in_new_tab', $banner->open_in_new_tab ?? false))>
                <label class="custom-control-label" for="open_in_new_tab">Открывать в новой вкладке (для внешних сайтов)</label>
            </div>
        </div>
    </div>

    <h5 class="mt-4">Где и когда показывать</h5>
    <div class="row">
        <div class="col-md-4 form-group">
            <input type="hidden" name="show_on_home" value="0">
            <div class="custom-control custom-checkbox">
                <input type="checkbox" class="custom-control-input" id="show_on_home" name="show_on_home" value="1"
                    @checked(old('show_on_home', $banner->show_on_home ?? true))>
                <label class="custom-control-label" for="show_on_home">Главная</label>
            </div>
            <input type="hidden" name="show_on_announcements" value="0">
            <div class="custom-control custom-checkbox">
                <input type="checkbox" class="custom-control-input" id="show_on_announcements" name="show_on_announcements" value="1"
                    @checked(old('show_on_announcements', $banner->show_on_announcements ?? false))>
                <label class="custom-control-label" for="show_on_announcements">«Найти работу» (только на компьютере)</label>
            </div>
        </div>
        <div class="col-md-4 form-group">
            <label for="starts_at">{{ __('Показывать с') }}</label>
            <input type="datetime-local" name="starts_at" id="starts_at"
                   class="form-control @error('starts_at') is-invalid @enderror"
                   value="{{ old('starts_at', $toDatetimeLocal($banner?->starts_at)) }}">
            @error('starts_at')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>
        <div class="col-md-4 form-group">
            <label for="ends_at">{{ __('Показывать по') }}</label>
            <input type="datetime-local" name="ends_at" id="ends_at"
                   class="form-control @error('ends_at') is-invalid @enderror"
                   value="{{ old('ends_at', $toDatetimeLocal($banner?->ends_at)) }}">
            <small class="form-text text-muted">Пусто — без ограничения. Время — Алматы.</small>
            @error('ends_at')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>
    </div>

    <div class="row">
        <div class="col-md-4 form-group">
            <label for="sort_order">{{ __('Порядок') }}</label>
            <input type="number" name="sort_order" id="sort_order" min="0"
                   class="form-control @error('sort_order') is-invalid @enderror"
                   value="{{ old('sort_order', $banner->sort_order ?? 0) }}">
            <small class="form-text text-muted">Меньше — раньше в карусели.</small>
            @error('sort_order')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>
        <div class="col-md-4 form-group">
            <label>{{ __('Статус') }}</label>
            <input type="hidden" name="is_active" value="0">
            <div class="custom-control custom-switch mt-2">
                <input type="checkbox" class="custom-control-input" id="is_active" name="is_active" value="1"
                    @checked(old('is_active', $banner->is_active ?? true))>
                <label class="custom-control-label" for="is_active">{{ __('Показывать на сайте') }}</label>
            </div>
        </div>
    </div>
</div>
<div class="card-footer">
    <button type="submit" class="btn btn-success font-weight-bold float-right">
        <i class="fas fa-check-circle fa-fw"></i>
        {{ __('Сохранить') }}
    </button>
</div>

@push('stylesheets')
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800&display=swap" rel="stylesheet">
    {{-- Та же вёрстка, что на сайте: предпросмотр выглядит как настоящий баннер. --}}
    <style>{!! file_get_contents(resource_path('css/banner.css')) !!}</style>
@endpush

@push('scripts')
    <script>
        (function () {
            var presets = @json($themePresets);
            var colorKeys = @json(\App\Enums\BannerTheme::COLOR_KEYS);
            var illustrationUrl = @json($illustrationUrl);
            var lang = 'ru';
            var byId = function (id) { return document.getElementById(id); };

            // Ссылка нужна только для «Переход по ссылке».
            var action = byId('action');
            var urlGroup = byId('banner-url-group');
            var syncAction = function () { urlGroup.style.display = action.value === 'link' ? '' : 'none'; };
            action.addEventListener('change', syncAction);
            syncAction();

            // Конструктор или готовая картинка — видна только своя часть формы.
            var kindInputs = document.querySelectorAll('input[name="kind"]');
            var syncKind = function () {
                var kind = document.querySelector('input[name="kind"]:checked').value;
                document.querySelectorAll('[data-banner-kind]').forEach(function (section) {
                    section.style.display = section.getAttribute('data-banner-kind') === kind ? '' : 'none';
                });
            };
            kindInputs.forEach(function (input) { input.addEventListener('change', syncKind); });
            syncKind();

            var theme = byId('theme');
            var syncTheme = function () { byId('banner-custom-colors').style.display = theme.value === 'custom' ? '' : 'none'; };
            // При переходе на «Свои цвета» начинаем с цветов выбранной до этого темы.
            var previousTheme = theme.value;
            theme.addEventListener('change', function () {
                if (theme.value === 'custom' && presets[previousTheme]) {
                    colorKeys.forEach(function (key) { byId('color_' + key).value = presets[previousTheme][key]; });
                }
                previousTheme = theme.value;
                syncTheme();
            });
            syncTheme();

            var currentColors = function () {
                if (theme.value !== 'custom') return presets[theme.value];
                var colors = {};
                colorKeys.forEach(function (key) { colors[key] = byId('color_' + key).value; });
                return colors;
            };

            // Пустое казахское поле — как на сайте: показывается русский текст.
            var text = function (field) {
                var own = (byId(field + '_' + lang).value || '').trim();
                return own || (byId(field + '_ru').value || '').trim();
            };

            var element = function (tag, className, content) {
                var node = document.createElement(tag);
                node.className = className;
                if (content) node.textContent = content;
                return node;
            };

            // Та же разметка, что в ConstructedBanner.jsx: «*слово*» — выделение цветом.
            var render = function (container, variant) {
                var colors = currentColors();
                var banner = element('div', 'jt-banner jt-banner--' + variant);
                banner.style.cssText = [
                    '--jt-banner-bg-from:' + colors.bg_from, '--jt-banner-bg-to:' + colors.bg_to,
                    '--jt-banner-title:' + colors.title, '--jt-banner-accent:' + colors.accent,
                    '--jt-banner-text:' + colors.text, '--jt-banner-button-bg:' + colors.button_bg,
                    '--jt-banner-button-text:' + colors.button_text,
                ].join(';');

                var body = element('div', 'jt-banner__text');
                var headline = element('p', 'jt-banner__headline');
                text('headline').split(/(\*[^*]+\*)/).filter(Boolean).forEach(function (part) {
                    if (part.length > 2 && part.charAt(0) === '*' && part.charAt(part.length - 1) === '*') {
                        headline.appendChild(element('span', 'jt-banner__accent', part.slice(1, -1)));
                    } else {
                        headline.appendChild(document.createTextNode(part));
                    }
                });
                body.appendChild(headline);
                if (text('text')) body.appendChild(element('p', 'jt-banner__desc', text('text')));
                if (text('button')) body.appendChild(element('span', 'jt-banner__button', text('button')));
                banner.appendChild(body);

                var removeIllustration = byId('remove_illustration');
                if (illustrationUrl && !(removeIllustration && removeIllustration.checked)) {
                    var art = element('div', 'jt-banner__art');
                    var image = document.createElement('img');
                    image.src = illustrationUrl;
                    image.alt = '';
                    art.appendChild(image);
                    banner.appendChild(art);
                }

                container.replaceChildren(banner);
            };

            var renderAll = function () {
                render(byId('banner-preview-mobile'), 'mobile');
                render(byId('banner-preview-desktop'), 'desktop');
            };

            byId('illustration').addEventListener('change', function (event) {
                var file = event.target.files[0];
                if (file) illustrationUrl = URL.createObjectURL(file);
                renderAll();
            });
            if (byId('remove_illustration')) byId('remove_illustration').addEventListener('change', renderAll);

            document.querySelectorAll('[data-preview]').forEach(function (field) {
                field.addEventListener('input', renderAll);
                field.addEventListener('change', renderAll);
            });

            document.querySelectorAll('#banner-preview-lang [data-lang]').forEach(function (button) {
                button.addEventListener('click', function () {
                    lang = button.getAttribute('data-lang');
                    document.querySelectorAll('#banner-preview-lang [data-lang]').forEach(function (other) {
                        other.classList.toggle('active', other === button);
                    });
                    renderAll();
                });
            });

            renderAll();
        })();
    </script>
@endpush
