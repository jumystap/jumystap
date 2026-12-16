@extends('admin.layouts.app')
@php
    $title = 'Ссылки в футере';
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
                            <a href="{{ route('admin.footer-links.create') }}" class="btn btn-info">+ Добавить ссылку</a>
                            <small class="text-muted ml-3">
                                Строки в левой колонке сайта на компьютере, под меню. Пустая ссылка берётся из
                                <a href="{{ route('admin.settings.index') }}">«Настройки» → «Контакты и соцсети»</a>.
                            </small>
                        </div>
                        <div class="card-body">
                            @include('admin.partials.errors')
                            <table class="table table-bordered">
                                <thead>
                                <tr>
                                    <th style="width: 90px;">Порядок</th>
                                    <th style="width: 130px;">Иконка</th>
                                    <th>Название (рус)</th>
                                    <th>Название (каз)</th>
                                    <th>Ссылка</th>
                                    <th style="width: 110px;">Статус</th>
                                    <th style="width: 120px;">Действия</th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse($links as $link)
                                    <tr id="{{ $link->id }}">
                                        <td>{{ $link->sort_order }}</td>
                                        <td>{{ $link->icon->label() }}</td>
                                        <td>{{ $link->title_ru }}</td>
                                        <td>{{ $link->title_kz }}</td>
                                        <td>
                                            @if ($link->url)
                                                {{ \Illuminate\Support\Str::limit($link->url, 60) }}
                                            @else
                                                <span class="text-muted">из «Контактов и соцсетей»</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($link->is_active)
                                                <span class="badge badge-success">Показывается</span>
                                            @else
                                                <span class="badge badge-secondary">Скрыта</span>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="btn-group">
                                                <form action="{{ route('admin.footer-links.destroy', $link) }}" class="d-inline" method="post">
                                                    @csrf
                                                    @method('delete')
                                                    <a href="{{ route('admin.footer-links.edit', $link) }}" class="btn btn-outline-info"><i class="fas fa-pen"></i></a>
                                                    <button type="submit" class="btn btn-outline-danger"
                                                            onclick="return confirm('Удалить ссылку из футера?')">
                                                        <i class="fas fa-trash fa-fw"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center">Ссылок нет — футер пустой</td>
                                    </tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
