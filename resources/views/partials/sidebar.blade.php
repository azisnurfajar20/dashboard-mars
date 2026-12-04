<aside class="admin-sidebar" id="admin-sidebar">
    <div class="sidebar-content">
        <nav class="sidebar-nav" aria-label="Menu utama">
            <ul class="nav flex-column">
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}"
                        href="{{ route('dashboard') }}" @if (request()->routeIs('dashboard')) aria-current="page"
                        @endif>
                        <i class="bi bi-speedometer2" aria-hidden="true"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
                @if (\Illuminate\Support\Facades\Route::has('leads.index'))
                @can('mars.leads')
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('leads.*') ? 'active' : '' }}"
                        href="{{ route('leads.index') }}" @if (request()->routeIs('leads.index')) aria-current="page"
                        @endif>
                        <i class="bi bi-people" aria-hidden="true"></i>
                        <span>Daftar Lead</span>
                    </a>
                </li>
                @endcan
                @endif
                @can('mars.leads')
                    @php
                        $marketingActive = request()->routeIs('marketing.*', 'leads.*');
                        $marketingLinks = [
                            ['marketing.pipeline', 'Pipeline', 'bi-list'],
                            ['marketing.followups', 'Follow-up Center', 'bi-clock-history'],
                            ['marketing.calendar', 'Kalender Marketing', 'bi-calendar'],
                            ['marketing.content', 'Content Planner', 'bi-file-text'],
                            ['marketing.templates', 'Template Pesan', 'bi-envelope'],
                        ];
                    @endphp
                    <li class="nav-item">
                        <a class="nav-link{{ $marketingActive ? ' active' : '' }}" href="#marketing-menu"
                           role="button" data-bs-toggle="collapse" aria-controls="marketing-menu"
                           aria-expanded="{{ $marketingActive ? 'true' : 'false' }}">
                            <i class="bi bi-graph-up" aria-hidden="true"></i>
                            <span>Marketing</span>
                            <i class="bi bi-chevron-down ms-auto" aria-hidden="true"></i>
                        </a>
                        <div id="marketing-menu" class="collapse{{ $marketingActive ? ' show' : '' }}">
                            <ul class="nav flex-column nav-submenu">
                                @foreach ($marketingLinks as [$section, $label, $icon])
                                    <li class="nav-item">
                                        <a @class(['nav-link', 'active' => request()->routeIs($section.'.*')])
                                           href="{{ route($section.'.index') }}" @if (request()->routeIs($section.'.index')) aria-current="page" @endif>
                                            <i class="bi {{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </li>
                @endcan
                @can('mars.admission')
                    @php
                        $admissionActive = request()->routeIs('admission.*');
                        $admissionLinks = [
                            ['admission.applicants', 'Pendaftar', 'bi-people'],
                            ['admission.interviews', 'Interview', 'bi-calendar'],
                            ['admission.selection', 'Hasil Seleksi', 'bi-clipboard'],
                            ['admission.registrations', 'Registrasi', 'bi-check2-square'],
                            ['admission.payments', 'Pembayaran', 'bi-currency-dollar'],
                        ];
                    @endphp
                    <li class="nav-item">
                        <a class="nav-link{{ $admissionActive ? ' active' : '' }}" href="#admission-menu"
                           role="button" data-bs-toggle="collapse" aria-controls="admission-menu"
                           aria-expanded="{{ $admissionActive ? 'true' : 'false' }}">
                            <i class="bi bi-people" aria-hidden="true"></i>
                            <span>Penerimaan</span>
                            <i class="bi bi-chevron-down ms-auto" aria-hidden="true"></i>
                        </a>
                        <div id="admission-menu" class="collapse{{ $admissionActive ? ' show' : '' }}">
                            <ul class="nav flex-column nav-submenu">
                                @foreach ($admissionLinks as [$section, $label, $icon])
                                    @if (\Illuminate\Support\Facades\Route::has($section.'.index'))
                                        <li class="nav-item">
                                            <a @class(['nav-link', 'active' => request()->routeIs($section.'.*')])
                                               href="{{ route($section.'.index') }}" @if (request()->routeIs($section.'.index')) aria-current="page" @endif>
                                                <i class="bi {{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span>
                                            </a>
                                        </li>
                                    @endif
                                @endforeach
                            </ul>
                        </div>
                    </li>
                @endcan
                @can('mars.monitoring')
                    @php
                        $monitoringActive = request()->routeIs('monitoring.*');
                        $monitoringLinks = [
                            ['monitoring.analytics', 'Analitik Marketing', 'bi-bar-chart-line'],
                            ['monitoring.activities', 'Laporan Aktivitas', 'bi-clipboard-data'],
                        ];
                    @endphp
                    <li class="nav-item">
                        <a class="nav-link{{ $monitoringActive ? ' active' : '' }}" href="#monitoring-menu"
                           role="button" data-bs-toggle="collapse" aria-controls="monitoring-menu"
                           aria-expanded="{{ $monitoringActive ? 'true' : 'false' }}">
                            <i class="bi bi-activity" aria-hidden="true"></i>
                            <span>Monitoring</span>
                            <i class="bi bi-chevron-down ms-auto" aria-hidden="true"></i>
                        </a>
                        <div id="monitoring-menu" class="collapse{{ $monitoringActive ? ' show' : '' }}">
                            <ul class="nav flex-column nav-submenu">
                                @foreach ($monitoringLinks as [$section, $label, $icon])
                                    @if (\Illuminate\Support\Facades\Route::has($section.'.index'))
                                        <li class="nav-item">
                                            <a @class(['nav-link', 'active' => request()->routeIs($section.'.*')])
                                               href="{{ route($section.'.index') }}" @if (request()->routeIs($section.'.index')) aria-current="page" @endif>
                                                <i class="bi {{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span>
                                            </a>
                                        </li>
                                    @endif
                                @endforeach
                            </ul>
                        </div>
                    </li>
                @endcan
                @if (\Illuminate\Support\Facades\Route::has('actions.index'))
                @can('mars.actions')
                <li class="nav-item">
                    <a class="nav-link {{ request()->routeIs('actions.index') ? 'active' : '' }}"
                        href="{{ route('actions.index') }}" @if (request()->routeIs('actions.index'))
                        aria-current="page" @endif>
                        <i class="bi bi-check2-square" aria-hidden="true"></i>
                        <span>Pusat Tindakan</span>
                    </a>
                </li>
                @endcan
                @endif
            </ul>
        </nav>
    </div>
</aside>
