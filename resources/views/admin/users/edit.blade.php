@extends('admin.layouts.app')
@php
    $title = 'Изменить Пользователя';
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
                                'first' => 'Пользователи',
                                'first_link' => route('admin.users.index'),
                                'second' => $title,
                                'active' => 2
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
                    <!-- Default box -->
                    <div class="card">
                        <div class="card-header">
                            <a href="{{ route('admin.users.create') }}" class="btn btn-info">+ Добавить</a>
                        </div>
                        <!-- /.card-header -->
                        <div class="card-body">
                            @include('admin.partials.errors')
                            {{-- Фото профиля: поддержка может убрать его по просьбе пользователя. Отдельная форма — вложенные нельзя. --}}
                            @php($hasAvatar = ! \App\Models\User::isDefaultAvatar($user->image_url))
                            <div class="d-flex align-items-center mb-4">
                                <img src="{{ $hasAvatar ? asset('storage/'.ltrim($user->image_url, '/')) : asset('images/default-avatar.png') }}"
                                     alt="" style="width: 96px; height: 96px; object-fit: cover; border-radius: 50%; border: 1px solid #dee2e6;">
                                @if ($hasAvatar)
                                    <form action="{{ route('admin.users.avatar.delete', $user) }}" method="post" class="ml-3">
                                        @csrf
                                        @method('delete')
                                        <button type="submit" class="btn btn-outline-danger btn-sm"
                                                onclick="return confirm('Удалить фото профиля пользователя?')">
                                            <i class="fas fa-trash fa-fw"></i> {{ __('Удалить фото') }}
                                        </button>
                                    </form>
                                @else
                                    <span class="ml-3 text-muted">{{ __('Фото не загружено') }}</span>
                                @endif
                            </div>
                            <form action="{{ route('admin.users.update', $user) }}" method="post" enctype="multipart/form-data">
                                @csrf
                                @method('put')
                                @include('admin.users._form')

                            </form>
                        </div>
                    </div>
                </div>
                <!-- /.card -->
            </div>
        </div>

    </section>

@endsection

