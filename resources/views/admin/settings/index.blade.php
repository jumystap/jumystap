@extends('admin.layouts.app')
@php
    $title = 'Настройки';
@endphp
@section('title', $title)

@section('content')
    <!-- Content Header (Page header) -->
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h1>{{ $title }}</h1>
                </div>
                <div class="col-sm-6">
                    @include('admin.partials.breadcrumbs', [
                        'first' => $title,
                        'active' => 1
                    ])
                </div>
            </div>
        </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">@lang('Баннеры сайта')</h5>
                        </div>
                        <div class="card-body">
                            @include('admin.partials.errors')

                            <form action="{{ route('admin.settings.update') }}" method="post">
                                @csrf
                                @method('PUT')

                                <input type="hidden" name="maintenance_banner" value="0">
                                <div class="form-group">
                                    <div class="custom-control custom-switch">
                                        <input type="checkbox" class="custom-control-input" id="maintenance_banner"
                                               name="maintenance_banner" value="1"
                                               {{ $maintenanceBanner ? 'checked' : '' }}>
                                        <label class="custom-control-label" for="maintenance_banner">
                                            {{ __('Показывать баннер «Технические работы»') }}
                                        </label>
                                    </div>
                                    <small class="form-text text-muted">
                                        {{ __('Баннер отображается на главной странице (десктоп и мобайл).') }}
                                    </small>
                                </div>

                                <button type="submit" class="btn btn-success font-weight-bold">
                                    <i class="fas fa-check-circle fa-fw"></i>
                                    {{ __('Сохранить') }}
                                </button>
                            </form>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0">@lang('Контакты и соцсети')</h5>
                        </div>
                        <div class="card-body">
                            <p class="text-muted">
                                Строки футера (в том числе новые соцсети) — в разделе
                                <a href="{{ route('admin.footer-links.index') }}">«Ссылки в футере»</a>.
                            </p>
                            <form action="{{ route('admin.settings.contacts.update') }}" method="post">
                                @csrf
                                @method('PUT')

                                <div class="form-group">
                                    <label for="telegram_url">{{ __('Telegram-канал с вакансиями') }}</label>
                                    <input type="url" name="telegram_url" id="telegram_url" maxlength="255" placeholder="https://t.me/jumystapjobs"
                                           class="form-control @error('telegram_url') is-invalid @enderror"
                                           value="{{ old('telegram_url', $contacts['telegram_url']) }}">
                                    <small class="form-text text-muted">{{ __('Футер «Получайте вакансии в Telegram!», баннеры главной.') }}</small>
                                    @error('telegram_url')<span class="invalid-feedback">{{ $message }}</span>@enderror
                                </div>
                                <div class="form-group">
                                    <label for="instagram_url">{{ __('Instagram JOLTAP') }}</label>
                                    <input type="url" name="instagram_url" id="instagram_url" maxlength="255" placeholder="https://www.instagram.com/joltap.kz/"
                                           class="form-control @error('instagram_url') is-invalid @enderror"
                                           value="{{ old('instagram_url', $contacts['instagram_url']) }}">
                                    <small class="form-text text-muted">{{ __('Футер, блок соцсетей на главной.') }}</small>
                                    @error('instagram_url')<span class="invalid-feedback">{{ $message }}</span>@enderror
                                </div>
                                <div class="form-group">
                                    <label for="youtube_url">{{ __('YouTube-канал') }}</label>
                                    <input type="url" name="youtube_url" id="youtube_url" maxlength="255" placeholder="https://www.youtube.com/@JOLTAP"
                                           class="form-control @error('youtube_url') is-invalid @enderror"
                                           value="{{ old('youtube_url', $contacts['youtube_url']) }}">
                                    <small class="form-text text-muted">{{ __('Футер.') }}</small>
                                    @error('youtube_url')<span class="invalid-feedback">{{ $message }}</span>@enderror
                                </div>
                                <div class="form-group">
                                    <label for="support_phone">{{ __('Телефон поддержки') }}</label>
                                    <input type="text" name="support_phone" id="support_phone" maxlength="255" placeholder="+7 707 221 31 31"
                                           class="form-control @error('support_phone') is-invalid @enderror"
                                           value="{{ old('support_phone', $contacts['support_phone']) }}">
                                    <small class="form-text text-muted">{{ __('Показывается как есть; из него же собираются звонок и WhatsApp «Тех поддержка» (футер, вход, регистрация, FAQ, резюме, жалоба на мошенников).') }}</small>
                                    @error('support_phone')<span class="invalid-feedback">{{ $message }}</span>@enderror
                                </div>
                                <div class="form-group">
                                    <label for="support_email">{{ __('Email поддержки') }}</label>
                                    <input type="email" name="support_email" id="support_email" maxlength="255" placeholder="janamumkindik@gmail.com"
                                           class="form-control @error('support_email') is-invalid @enderror"
                                           value="{{ old('support_email', $contacts['support_email']) }}">
                                    <small class="form-text text-muted">{{ __('Вход, регистрация, FAQ, формы резюме.') }}</small>
                                    @error('support_email')<span class="invalid-feedback">{{ $message }}</span>@enderror
                                </div>

                                <button type="submit" class="btn btn-success font-weight-bold">
                                    <i class="fas fa-check-circle fa-fw"></i>
                                    {{ __('Сохранить контакты') }}
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
