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
