@extends('admin.layouts.app')
@php
    $title = 'Журнал действий';
    $tz = config('app.timezone');
@endphp
@section('title', $title)

@section('content')
    <section class="content-header">
        <div class="container-fluid">
            <div class="row mb-2">
                <div class="col-sm-6">
                    <h1>{{ $title }}</h1>
                </div>
                <div class="col-sm-6">
                    @include('admin.partials.breadcrumbs', ['first' => $title, 'active' => 1])
                </div>
            </div>
        </div>
    </section>

    <section class="content">
        <div class="container-fluid">
            <div class="row">
                <div class="col-12">
                    <div class="card">
                        <div class="card-header">
                            <p class="text-muted mb-2">
                                Входы в админку, все изменения и просмотр чувствительных страниц (коды подтверждения,
                                выгрузки). Пароли не сохраняются — вместо них «***». Подозрительное бот присылает в Telegram.
                            </p>
                            <form method="get" class="form-inline">
                                <input type="number" name="user_id" class="form-control mr-2 mb-1" placeholder="ID пользователя"
                                       value="{{ $filters['user_id'] ?? '' }}">
                                <input type="text" name="action" class="form-control mr-2 mb-1" placeholder="Действие, напр. users.destroy"
                                       value="{{ $filters['action'] ?? '' }}">
                                <input type="date" name="start_date" class="form-control mr-2 mb-1" value="{{ $filters['start_date'] ?? '' }}">
                                <input type="date" name="end_date" class="form-control mr-2 mb-1" value="{{ $filters['end_date'] ?? '' }}">
                                <button type="submit" class="btn btn-primary mr-2 mb-1">Показать</button>
                                <a href="{{ route('admin.audit-log.index') }}" class="btn btn-outline-secondary mb-1">Сбросить</a>
                            </form>
                        </div>
                        <div class="card-body">
                            @include('admin.partials.errors')
                            <table class="table table-bordered table-sm">
                                <thead>
                                <tr>
                                    <th style="width: 140px;">Когда</th>
                                    <th style="width: 18%;">Кто</th>
                                    <th>Действие</th>
                                    <th style="width: 30%;">Данные</th>
                                    <th style="width: 70px;">Ответ</th>
                                    <th style="width: 130px;">IP</th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse($actions as $action)
                                    <tr>
                                        <td class="small">{{ $action->created_at?->timezone($tz)->format('d.m.Y H:i:s') }}</td>
                                        <td class="small">
                                            @if($action->user_id)
                                                <a href="{{ route('admin.users.edit', $action->user_id) }}">{{ $action->user?->name ?? 'удалён' }} (#{{ $action->user_id }})</a>
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="small">
                                            <strong>{{ $action->action }}</strong>
                                            <div class="text-muted">{{ $action->method }} {{ $action->path }}</div>
                                        </td>
                                        <td class="small text-muted" style="word-break: break-all;">
                                            {{ $action->input ? \Illuminate\Support\Str::limit(json_encode($action->input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 300) : '—' }}
                                        </td>
                                        <td class="small">
                                            <span class="badge {{ $action->status >= 400 ? 'badge-danger' : 'badge-light' }}">{{ $action->status ?? '—' }}</span>
                                        </td>
                                        <td class="small">{{ $action->ip ?? '—' }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="text-center">Записей нет</td>
                                    </tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="card-footer clearfix">
                            @if ($actions->hasPages())
                                {{ $actions->links() }}
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
