@extends('admin.layouts.app')
@php
    $title = 'Курсы в заявке';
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
                        <div class="card-header d-flex align-items-center">
                            <a href="{{ route('admin.application-courses.create') }}" class="btn btn-info">+ Добавить курс</a>
                            <form action="{{ route('admin.application-courses.cache.clear') }}" method="post" class="ml-auto d-flex align-items-center">
                                @csrf
                                <span class="text-muted mr-3">
                                    Кэш: {{ $isCached ? 'сохранён' : 'пуст — соберётся при следующем открытии заявки' }}
                                </span>
                                <button type="submit" class="btn btn-outline-secondary">
                                    <i class="fas fa-sync-alt fa-fw"></i>
                                    Сбросить кэш
                                </button>
                            </form>
                        </div>
                        <div class="card-body">
                            <p class="text-muted">
                                Эти курсы можно выбрать в форме «Оставить заявку» на сайте. Список кэшируется;
                                добавление, правка и включение/отключение сбрасывают кэш сами, кнопка нужна,
                                если данные поменяли мимо админки.
                            </p>
                            @include('admin.partials.errors')
                            @include('admin.application-courses._table')
                        </div>
                        <div class="card-footer clearfix">
                            @if ($courses->hasPages())
                                {{ $courses->links() }}
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
