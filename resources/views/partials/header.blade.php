<header class="admin-header">
    <div class="navbar navbar-expand-lg">
        <div class="container-fluid flex-nowrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <a class="navbar-brand auth-brand m-0" href="{{ route('dashboard') }}">
                    @include('partials.brand')
                </a>
                <button type="button" class="hamburger-menu"
                        aria-label="Menu utama" aria-controls="mars-navigation" aria-expanded="false" hidden>
                    <i class="bi bi-list" aria-hidden="true"></i>
                </button>
            </div>
            <div class="navbar-nav flex-row align-items-center gap-2">
                @include('partials.theme-toggle')
                <form action="{{ route('logout') }}" method="POST">
                    @csrf
                    <button class="btn btn-outline-secondary" type="submit"><i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i>Keluar</button>
                </form>
            </div>
        </div>
    </div>
</header>
