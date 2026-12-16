@php
    use App\Enums\Roles;
@endphp

<aside class="main-sidebar sidebar-dark-primary elevation-4">
    <!-- Brand Logo -->
    <a href="{{ route('admin.index') }}" class="brand-link text-center">
        <span class="brand-text text-bold">{{ config('app.name', 'Laravel') }}</span>
    </a>

    <!-- Sidebar -->
    <div class="sidebar">
        <!-- Sidebar Menu -->
        <nav class="mt-2">
            <ul class="nav nav-pills nav-sidebar flex-column" data-widget="treeview" role="menu" data-accordion="false">
                <li class="nav-item">
                    <a href="{{ route('admin.index') }}" class="nav-link {{ route('admin.index') == request()->url() ? 'active' : '' }}">
                        <i class="nav-icon fas fa-tachometer-alt"></i>
                        <p>Главная</p>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('admin.users.index') }}" class="nav-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-users"></i>
                        <p>Пользователи</p>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('admin.feedback-applications.index') }}" class="nav-link {{ request()->routeIs('admin.feedback-applications.*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-clipboard-list"></i>
                        <p>Заявки</p>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="{{ route('admin.placement-surveys.index') }}" class="nav-link {{ request()->routeIs('admin.placement-surveys.*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-poll"></i>
                        <p>Нашли работу?</p>
                    </a>
                </li>
                @if(Auth::user()->hasRole(Roles::ADMIN))
                    <li class="nav-item">
                        <a href="{{ route('admin.announcements.index') }}" class="nav-link {{ request()->routeIs('admin.announcements.*') && !request()->routeIs('admin.announcements.archive') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-star"></i>
                            <p>Вакансии</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ route('admin.announcements.archive') }}" class="nav-link {{ request()->routeIs('admin.announcements.archive') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-archive"></i>
                            <p>Архив вакансий</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ route('admin.responses.index') }}" class="nav-link {{ request()->routeIs('admin.responses.*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-user-plus"></i>
                            <p>Отклики</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ route('admin.certificates.index') }}" class="nav-link {{ request()->routeIs('admin.certificates.*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-file"></i>
                            <p>Сертификаты</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ route('admin.analytics.clicks') }}" class="nav-link {{ request()->routeIs('admin.analytics.clicks.*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-box"></i>
                            <p>Аналитика по кликам</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ route('admin.ads.index') }}" class="nav-link {{ request()->routeIs('admin.ads.*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-images"></i>
                            <p>Объявления</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ route('admin.resumes.index') }}" class="nav-link {{ request()->routeIs('admin.resumes.*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-id-card"></i>
                            <p>Резюме</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ route('admin.codes.index') }}" class="nav-link {{ request()->routeIs('admin.codes.*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-key"></i>
                            <p>Коды</p>
                        </a>
                    </li>
{{--                    <li class="nav-item">--}}
{{--                        <a href="{{ route('admin.application-courses.index') }}" class="nav-link {{ request()->routeIs('admin.application-courses.*') ? 'active' : '' }}">--}}
{{--                            <i class="nav-icon fas fa-graduation-cap"></i>--}}
{{--                            <p>Курсы в заявке</p>--}}
{{--                        </a>--}}
{{--                    </li>--}}
                    <li class="nav-item">
                        <a href="{{ route('admin.banners.index') }}" class="nav-link {{ request()->routeIs('admin.banners.*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-image"></i>
                            <p>Баннеры</p>
                        </a>
                    </li>
{{--                    <li class="nav-item">--}}
{{--                        <a href="{{ route('admin.footer-links.index') }}" class="nav-link {{ request()->routeIs('admin.footer-links.*') ? 'active' : '' }}">--}}
{{--                            <i class="nav-icon fas fa-link"></i>--}}
{{--                            <p>Ссылки в футере</p>--}}
{{--                        </a>--}}
{{--                    </li>--}}
                    <li class="nav-item">
                        <a href="{{ route('admin.faqs.index') }}" class="nav-link {{ request()->routeIs('admin.faqs.*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-question-circle"></i>
                            <p>О платформе</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ route('admin.incidents.index') }}" class="nav-link {{ request()->routeIs('admin.incidents.*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-exclamation-triangle"></i>
                            <p>Инциденты</p>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a href="{{ route('admin.audit-log.index') }}" class="nav-link {{ request()->routeIs('admin.audit-log.*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-history"></i>
                            <p>Журнал действий</p>
                        </a>
                    </li>
{{--                    <li class="nav-item">--}}
{{--                        <a href="{{ route('admin.settings.index') }}" class="nav-link {{ request()->routeIs('admin.settings.*') ? 'active' : '' }}">--}}
{{--                            <i class="nav-icon fas fa-cog"></i>--}}
{{--                            <p>Настройки</p>--}}
{{--                        </a>--}}
{{--                    </li>--}}
                @endif
                <li class="nav-item">
                    <a href="{{ route('home') }}" class="nav-link" target="_blank">
                        <i class="nav-icon fas fa-home"></i>
                        <p>Перейти на сайт</p>
                    </a>
                </li>
            </ul>
        </nav>
        <!-- /.sidebar-menu -->
    </div>
    <!-- /.sidebar -->
</aside>
