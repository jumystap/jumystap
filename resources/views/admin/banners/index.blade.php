@extends('admin.layouts.app')
@php
    $title = 'Баннеры';
@endphp
@section('title', $title)

@push('stylesheets')
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;800&display=swap" rel="stylesheet">
    <style>{!! file_get_contents(resource_path('css/banner.css')) !!}</style>
@endpush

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
                            <a href="{{ route('admin.banners.create') }}" class="btn btn-info">+ Добавить баннер</a>
                            <small class="text-muted ml-3">
                                Баннер собирается в конструкторе (текст, тема, иллюстрация) или загружается готовой картинкой.
                            </small>
                        </div>
                        <div class="card-body">
                            @include('admin.partials.errors')
                            @include('admin.banners._table')
                        </div>
                        <div class="card-footer clearfix">
                            @if ($banners->hasPages())
                                {{ $banners->links() }}
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
