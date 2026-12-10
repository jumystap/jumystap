<table class="table table-bordered">
    <thead>
    <tr>
        <th class="text-center" style="width: 80px;">#</th>
        <th style="width: 90px;">Порядок</th>
        <th>Название (рус)</th>
        <th>Название (каз)</th>
        <th style="width: 120px;">Статус</th>
        <th style="width: 15%;">Действия</th>
    </tr>
    </thead>
    <tbody>
    @forelse($courses as $course)
        <tr id="{{ $course->id }}">
            <td>{{ $course->id }}</td>
            <td>{{ $course->sort_order }}</td>
            <td>{{ $course->name_ru }}</td>
            <td>{{ $course->name_kz }}</td>
            <td>
                @if($course->is_active)
                    <span class="badge badge-success">Показан</span>
                @else
                    <span class="badge badge-secondary">Скрыт</span>
                @endif
            </td>
            <td>
                <div class="btn-group">
                    <form action="{{ route('admin.application-courses.toggle', $course) }}" class="d-inline" method="post">
                        @csrf
                        <a href="{{ route('admin.application-courses.edit', $course) }}" class="btn btn-outline-info" title="Изменить">
                            <i class="fas fa-pen"></i>
                        </a>
                        @if($course->is_active)
                            <button type="submit" class="btn btn-outline-secondary" title="Скрыть из заявки">
                                <i class="fas fa-eye-slash fa-fw"></i>
                            </button>
                        @else
                            <button type="submit" class="btn btn-outline-success" title="Показать в заявке">
                                <i class="fas fa-eye fa-fw"></i>
                            </button>
                        @endif
                    </form>
                </div>
            </td>
        </tr>
    @empty
        <tr>
            <td colspan="6" class="text-center">Курсы отсутствуют</td>
        </tr>
    @endforelse
    </tbody>
</table>
