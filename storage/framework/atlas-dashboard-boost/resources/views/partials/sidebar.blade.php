<nav class="admin-sidebar sidebar-nav py-4" id="mars-navigation" aria-label="Menu utama">
    <ul class="nav flex-column">
        <li class="nav-item">
            <a class="nav-link gap-3 {{ request()->routeIs('dashboard') ? 'active' : '' }}"
               href="{{ route('dashboard') }}" @if (request()->routeIs('dashboard')) aria-current="page" @endif>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="1.75" aria-hidden="true">
                    <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/>
                    <rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>
                </svg>
                Dasbor
            </a>
        </li>
        @if (\Illuminate\Support\Facades\Route::has('leads.index'))
            @can('mars.leads')
                <li class="nav-item">
                    <a class="nav-link gap-3 {{ request()->routeIs('leads.*') ? 'active' : '' }}"
                       href="{{ route('leads.index') }}" @if (request()->routeIs('leads.index')) aria-current="page" @endif>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="1.75" aria-hidden="true">
                            <circle cx="12" cy="7" r="4"/><path d="M4 21v-2a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v2"/>
                        </svg>
                        Daftar Lead
                    </a>
                </li>
            @endcan
        @endif
        @if (\Illuminate\Support\Facades\Route::has('actions.index'))
            @can('mars.actions')
                <li class="nav-item">
                    <a class="nav-link gap-3 {{ request()->routeIs('actions.index') ? 'active' : '' }}"
                       href="{{ route('actions.index') }}" @if (request()->routeIs('actions.index')) aria-current="page" @endif>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="1.75" aria-hidden="true">
                            <rect x="4" y="4" width="16" height="16" rx="2"/><path d="m8 12 3 3 5-6"/>
                        </svg>
                        Pusat Tindakan
                    </a>
                </li>
            @endcan
        @endif
    </ul>
</nav>
