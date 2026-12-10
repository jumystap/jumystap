@extends('admin.layouts.app')
@php
    $title = 'Изменить курс';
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
                        'first' => 'Курсы в заявке',
                        'first_link' => route('admin.application-courses.index'),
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
                    <div class="card">
                        <div class="card-body">
                            @include('admin.partials.errors')
                            <form action="{{ route('admin.application-courses.update', $course) }}" method="post">
                                @csrf
                                @method('put')
                                @include('admin.application-courses._form')
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
