@php
    /** @var \App\Models\FooterLink|null $link */
    $link = $link ?? null;
@endphp
<div class="card-body">
    <div class="row">
        <div class="col-md-6 form-group">
            <label for="title_ru">{{ __('Название (рус)') }}</label>
            <input type="text" name="title_ru" id="title_ru" maxlength="120"
                   class="form-control @error('title_ru') is-invalid @enderror"
                   value="{{ old('title_ru', $link->title_ru ?? '') }}">
            @error('title_ru')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>
        <div class="col-md-6 form-group">
            <label for="title_kz">{{ __('Название (каз)') }}</label>
            <input type="text" name="title_kz" id="title_kz" maxlength="120"
                   class="form-control @error('title_kz') is-invalid @enderror"
                   value="{{ old('title_kz', $link->title_kz ?? '') }}">
            @error('title_kz')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>
    </div>

    <div class="row">
        <div class="col-md-4 form-group">
            <label for="icon">{{ __('Иконка') }}</label>
            <select name="icon" id="icon" class="form-control @error('icon') is-invalid @enderror">
                @foreach ($icons as $value => $label)
                    <option value="{{ $value }}" @selected(old('icon', $link?->icon?->value) === $value)>{{ $label }}</option>
                @endforeach
            </select>
            @error('icon')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>
        <div class="col-md-8 form-group">
            <label for="url">{{ __('Ссылка') }}</label>
            <input type="text" name="url" id="url" maxlength="2048" placeholder="https://www.tiktok.com/@joltap"
                   class="form-control @error('url') is-invalid @enderror"
                   value="{{ old('url', $link->url ?? '') }}">
            <small class="form-text text-muted">
                Для {{ collect($withContactFallback)->map(fn ($icon) => $icons[$icon])->join(', ', ' и ') }}
                можно оставить пустой — возьмётся из «Настройки» → «Контакты и соцсети».
                Ещё подходит tel:+77072213131 или mailto:почта.
            </small>
            @error('url')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>
    </div>

    <div class="row">
        <div class="col-md-4 form-group">
            <label for="sort_order">{{ __('Порядок') }}</label>
            <input type="number" name="sort_order" id="sort_order" min="0"
                   class="form-control @error('sort_order') is-invalid @enderror"
                   value="{{ old('sort_order', $link->sort_order ?? 0) }}">
            <small class="form-text text-muted">Меньше — выше.</small>
            @error('sort_order')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>
        <div class="col-md-4 form-group">
            <label>{{ __('Статус') }}</label>
            <input type="hidden" name="is_active" value="0">
            <div class="custom-control custom-switch mt-2">
                <input type="checkbox" class="custom-control-input" id="is_active" name="is_active" value="1"
                    @checked(old('is_active', $link->is_active ?? true))>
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
