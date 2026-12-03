<header class="admin-header">
    <nav class="navbar navbar-expand-lg navbar-light bg-white border-bottom" aria-label="Bilah atas">
        <div class="container-fluid">
            <a class="navbar-brand d-flex align-items-center" href="{{ route('dashboard') }}">
                <img src="{{ asset('images/mars-mark.svg') }}" alt="" height="32" class="d-inline-block align-text-top me-2">
                <span class="h4 mb-0 fw-bold text-primary-emphasis">MARS</span>
            </a>
            <button class="hamburger-menu" type="button" data-sidebar-toggle aria-label="Menu utama"
                    aria-controls="admin-sidebar" aria-expanded="false">
                <i class="bi bi-list" aria-hidden="true"></i>
            </button>

            @can('mars.leads')
                <form class="search-container flex-grow-1 mx-4" action="{{ route('leads.index') }}" method="GET" role="search">
                    <div class="position-relative">
                        <input type="search" name="q" class="form-control" maxlength="160"
                               placeholder="Cari lead..." data-search-input aria-label="Cari lead">
                        <i class="bi bi-search position-absolute top-50 end-0 translate-middle-y me-3" aria-hidden="true"></i>
                    </div>
                </form>
            @endcan
            <div class="navbar-nav flex-row">
                <div>
                    @include('partials.theme-toggle')
                </div>
                <button class="btn btn-outline-secondary me-2 d-none" type="button"
                        data-fullscreen-toggle data-bs-toggle="tooltip" data-bs-placement="bottom"
                        title="Layar penuh" aria-label="Layar penuh">
                    <i class="bi bi-arrows-fullscreen icon-hover" aria-hidden="true"></i>
                </button>
                <div class="dropdown">
                    <button class="btn btn-outline-secondary d-flex align-items-center" type="button"
                            data-bs-toggle="dropdown" aria-label="Menu akun {{ auth()->user()->name }}" aria-expanded="false">
                        <img src="{{ Vite::asset('resources/metis/assets/images/avatar-placeholder.svg') }}"
                             alt="" width="24" height="24" class="rounded-circle me-2">
                        <span class="d-none d-md-inline">{{ auth()->user()->name }}</span>
                        <i class="bi bi-chevron-down ms-1" aria-hidden="true"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <form action="{{ route('logout') }}" method="POST">
                                @csrf
                                <button class="dropdown-item" type="submit">
                                    <i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>Keluar
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </nav>
</header>
