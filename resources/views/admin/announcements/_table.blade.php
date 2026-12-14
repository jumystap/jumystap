@php
    $count = $announcements->count();
    $page = request('page') ?? 1;
    $perPage = $announcements->perPage();
    $total = $announcements->total();
    $from = ($perPage * ($page - 1)) + 1;
    $to = $from + $count - 1;
@endphp
<small class="float-right">Отображено {{ $count }} элементов с {{ $from }} по {{ $to }} из {{ $announcements->total() }}.</small>

<table class="table table-bordered">
    <thead>
    <tr>
        <th class="text-center" style="width: 80px;">#</th>
        <th>Компания</th>
        <th>Наименование</th>
        <th>Причина архивации</th>
        <th>Статус</th>
        <th>Создано</th>
        <th>Изменено</th>
        <th>Опубликовано</th>
        <th style="width: 15%;">Действия</th>
    </tr>
    </thead>
    <tbody>
    @foreach($announcements as $announcement)
        <tr id="{{ $announcement->id }}" data-index="{{ $loop->index }}">
            <td>{{ $announcement->id }}</td>
            <td>{{ $announcement->user->name }}</td>
            <td>{{ $announcement->title }}</td>
            <td>{{ $announcement->archive_reason?->getLabel() ?? '—' }}</td>
            <td>
                <span class="badge badge-{{ $announcement->status->getClass() }}">
                {{ $announcement->status->getLabel() }}
                </span>
                @if ($announcement->publish_at)
                    <br><small class="text-muted">{{ __('Публикация') }} {{ $announcement->publish_at->format('d.m.Y H:i') }}</small>
                @endif
            </td>
            <td>{{ \Carbon\Carbon::parse($announcement->created_at)->format('d.m.Y H:i:s') }}</td>
            <td>{{ \Carbon\Carbon::parse($announcement->updated_at)->format('d.m.Y H:i:s') }}</td>
            <td>{{ \Carbon\Carbon::parse($announcement->published_at)->format('d.m.Y H:i:s') }}</td>
            <td>
                <div class='btn-group'>
                    <form action="{{ route('admin.announcements.destroy', $announcement) }}" class="d-inline"
                          method="post">
                        @csrf
                        @method('delete')
                        <a href="{{ route('admin.announcements.edit', $announcement) }}" class='btn btn-outline-info'><i class="fas fa-key"></i></a>
                        <a href="../announcement/{{$announcement->id}}" target="_blank" class='btn btn-outline-info'><i class="fas fa-eye"></i></a>
                        <button type="submit" class="btn btn-outline-danger"  onclick="return confirm('Вы действительно хотите удалить?')">
                            <i class="fas fa-trash fa-fw"></i>
                        </button>
                    </form>
                </div>
            </td>
        </tr>
    @endforeach
    </tbody>
</table>
