@extends('admin.layouts.app')
@php
    use App\Enums\IncidentSeverity;
    use App\Enums\IncidentStatus;
    $title = 'Инциденты';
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
                                Проблемы, найденные ботом мониторинга. О каждой новой сразу пишет Telegram-бот,
                                о нерешённых напоминает; статус можно менять и здесь, и кнопками в Telegram.
                            </p>
                            <div class="mb-3">
                                Не решено:
                                @foreach(IncidentSeverity::cases() as $severity)
                                    @if(($openBySeverity[$severity->value] ?? 0) > 0)
                                        <span class="badge {{ $severity->badgeClass() }} mr-1">{{ $severity->label() }}: {{ $openBySeverity[$severity->value] }}</span>
                                    @endif
                                @endforeach
                                @if(array_sum($openBySeverity) === 0)
                                    <span class="badge badge-success">нет</span>
                                @endif
                            </div>
                            <form method="get" class="form-inline">
                                <select name="status" class="form-control mr-2">
                                    <option value="">Все статусы</option>
                                    @foreach(IncidentStatus::cases() as $status)
                                        <option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->label() }}</option>
                                    @endforeach
                                </select>
                                <select name="severity" class="form-control mr-2">
                                    <option value="">Любая критичность</option>
                                    @foreach(IncidentSeverity::cases() as $severity)
                                        <option value="{{ $severity->value }}" @selected(($filters['severity'] ?? '') === $severity->value)>{{ $severity->label() }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-primary mr-2">Показать</button>
                                <a href="{{ route('admin.incidents.index') }}" class="btn btn-outline-secondary">Сбросить</a>
                            </form>
                        </div>
                        <div class="card-body">
                            @include('admin.partials.errors')
                            <table class="table table-bordered">
                                <thead>
                                <tr>
                                    <th style="width: 70px;">#</th>
                                    <th style="width: 120px;">Критичность</th>
                                    <th style="width: 120px;">Статус</th>
                                    <th>Проблема</th>
                                    <th style="width: 18%;">Раздел / пользователь</th>
                                    <th style="width: 150px;">Когда</th>
                                    <th style="width: 120px;">Действия</th>
                                </tr>
                                </thead>
                                <tbody>
                                @forelse($incidents as $incident)
                                    <tr>
                                        <td>{{ $incident->id }}</td>
                                        <td><span class="badge {{ $incident->severity->badgeClass() }}">{{ $incident->severity->label() }}</span></td>
                                        <td>
                                            <span class="badge {{ $incident->status->badgeClass() }}">{{ $incident->status->label() }}</span>
                                            @if($incident->status_changed_by)
                                                <div class="small text-muted mt-1">{{ $incident->status_changed_by }}</div>
                                            @endif
                                        </td>
                                        <td>
                                            <strong>{{ $incident->title }}</strong>
                                            @if($incident->description)
                                                <div class="small text-muted" style="white-space: pre-line;">{{ \Illuminate\Support\Str::limit($incident->description, 400) }}</div>
                                            @endif
                                            @if($incident->occurrences > 1)
                                                <div class="small">Повторов: {{ $incident->occurrences }}</div>
                                            @endif
                                        </td>
                                        <td class="small">
                                            {{ $incident->section ?? '—' }}
                                            @if($incident->user_id)
                                                <div>
                                                    <a href="{{ route('admin.users.edit', $incident->user_id) }}">{{ $incident->user?->name ?? 'удалён' }} (#{{ $incident->user_id }})</a>
                                                </div>
                                            @endif
                                            @if($incident->ip)
                                                <div class="text-muted">IP {{ $incident->ip }}</div>
                                            @endif
                                        </td>
                                        <td class="small">
                                            {{ $incident->first_seen_at->timezone($tz)->format('d.m.Y H:i') }}
                                            @if($incident->occurrences > 1)
                                                <div class="text-muted">посл. {{ $incident->last_seen_at->timezone($tz)->format('d.m.Y H:i') }}</div>
                                            @endif
                                        </td>
                                        <td>
                                            @if($incident->status === IncidentStatus::DETECTED)
                                                <form action="{{ route('admin.incidents.status', $incident) }}" method="post" class="mb-1">
                                                    @csrf
                                                    <input type="hidden" name="status" value="{{ IncidentStatus::IN_PROGRESS->value }}">
                                                    <button type="submit" class="btn btn-sm btn-outline-warning btn-block">В работу</button>
                                                </form>
                                            @endif
                                            @if($incident->status !== IncidentStatus::RESOLVED)
                                                <form action="{{ route('admin.incidents.status', $incident) }}" method="post">
                                                    @csrf
                                                    <input type="hidden" name="status" value="{{ IncidentStatus::RESOLVED->value }}">
                                                    <button type="submit" class="btn btn-sm btn-outline-success btn-block">Устранено</button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center">Инцидентов нет</td>
                                    </tr>
                                @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="card-footer clearfix">
                            @if ($incidents->hasPages())
                                {{ $incidents->links() }}
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
