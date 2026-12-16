<table class="table table-bordered">
    <thead>
    <tr>
        <th class="text-center" style="width: 60px;">#</th>
        <th style="width: 90px;">Порядок</th>
        <th style="width: 220px;">Как выглядит</th>
        <th>Название</th>
        <th>При нажатии</th>
        <th>Где</th>
        <th>Период</th>
        <th style="width: 110px;">Статус</th>
        <th style="width: 120px;">Действия</th>
    </tr>
    </thead>
    <tbody>
    @forelse($banners as $banner)
        <tr id="{{ $banner->id }}">
            <td>{{ $banner->id }}</td>
            <td>{{ $banner->sort_order }}</td>
            <td>
                <div style="width: 200px; border-radius: 12px; overflow: hidden;">
                    @if ($banner->kind === \App\Enums\BannerKind::CONSTRUCTOR)
                        @include('admin.banners._constructed', ['banner' => $banner])
                    @else
                        <img src="{{ $bannerService->url($banner->image_mobile_ru) }}" alt="" style="width: 100%; display: block;">
                    @endif
                </div>
            </td>
            <td>
                {{ $banner->title }}
                <br><small class="text-muted">{{ $banner->kind->label() }}</small>
                @if ($banner->kind === \App\Enums\BannerKind::IMAGE && ! $banner->image_desktop_ru && ! $banner->image_desktop_kz)
                    <br><small class="text-muted">без картинки для компьютера — только на телефоне</small>
                @endif
            </td>
            <td>
                {{ $banner->action->label() }}
                @if ($banner->url)
                    <br><small class="text-muted">{{ \Illuminate\Support\Str::limit($banner->url, 60) }}</small>
                @endif
            </td>
            <td>
                @if ($banner->show_on_home) <span class="badge badge-info">Главная</span> @endif
                @if ($banner->show_on_announcements) <span class="badge badge-info">Найти работу</span> @endif
            </td>
            <td>
                @if ($banner->starts_at || $banner->ends_at)
                    {{ $banner->starts_at?->format('d.m.Y H:i') ?? '…' }} — {{ $banner->ends_at?->format('d.m.Y H:i') ?? '…' }}
                @else
                    всегда
                @endif
            </td>
            <td>
                @if (! $banner->is_active)
                    <span class="badge badge-secondary">Выключен</span>
                @elseif ($banner->ends_at && $banner->ends_at->isPast())
                    <span class="badge badge-secondary">Показ закончился</span>
                @elseif ($banner->starts_at && $banner->starts_at->isFuture())
                    <span class="badge badge-warning">Ещё не начался</span>
                @else
                    <span class="badge badge-success">Показывается</span>
                @endif
            </td>
            <td>
                <div class="btn-group">
                    <form action="{{ route('admin.banners.destroy', $banner) }}" class="d-inline" method="post">
                        @csrf
                        @method('delete')
                        <a href="{{ route('admin.banners.edit', $banner) }}" class="btn btn-outline-info"><i class="fas fa-pen"></i></a>
                        <button type="submit" class="btn btn-outline-danger"
                                onclick="return confirm('Удалить баннер вместе с картинками?')">
                            <i class="fas fa-trash fa-fw"></i>
                        </button>
                    </form>
                </div>
            </td>
        </tr>
    @empty
        <tr>
            <td colspan="9" class="text-center">Баннеров пока нет</td>
        </tr>
    @endforelse
    </tbody>
</table>
