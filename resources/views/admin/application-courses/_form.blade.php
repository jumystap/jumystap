<div class="card-body">
    <div class="row">
        <div class="col-md-6 form-group">
            <label for="name_ru">{{ __('Название (рус)') }}</label>
            <input type="text" name="name_ru" id="name_ru"
                   class="form-control @error('name_ru') is-invalid @enderror"
                   value="{{ old('name_ru', $course->name_ru ?? '') }}">
            @error('name_ru')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>
        <div class="col-md-6 form-group">
            <label for="name_kz">{{ __('Название (каз)') }}</label>
            <input type="text" name="name_kz" id="name_kz"
                   class="form-control @error('name_kz') is-invalid @enderror"
                   value="{{ old('name_kz', $course->name_kz ?? '') }}">
            @error('name_kz')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>
    </div>

    <div class="row mt-4">
        <div class="col-md-4 form-group">
            <label for="sort_order">{{ __('Порядок') }}</label>
            <input type="number" name="sort_order" id="sort_order" min="0"
                   class="form-control @error('sort_order') is-invalid @enderror"
                   value="{{ old('sort_order', $course->sort_order ?? 0) }}">
            @error('sort_order')<span class="invalid-feedback">{{ $message }}</span>@enderror
        </div>
        <div class="col-md-4 form-group">
            <label>{{ __('Статус') }}</label>
            <input type="hidden" name="is_active" value="0">
            <div class="custom-control custom-switch mt-2">
                <input type="checkbox" class="custom-control-input" id="is_active" name="is_active" value="1"
                       {{ old('is_active', $course->is_active ?? true) ? 'checked' : '' }}>
                <label class="custom-control-label" for="is_active">{{ __('Показывать в заявке') }}</label>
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
