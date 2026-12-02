<header class="admin-header">
    <div class="navbar px-4 flex-nowrap gap-3">
        <div class="d-flex align-items-center gap-3">
            <button type="button" class="btn btn-outline-secondary mars-nav-toggle"
                    aria-label="Menu utama" aria-controls="mars-navigation" aria-expanded="false" hidden>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="2" stroke-linecap="round" aria-hidden="true">
                    <path d="M4 6h16M4 12h16M4 18h16"/>
                </svg>
            </button>
            <a class="navbar-brand auth-brand m-0" href="{{ route('dashboard') }}">
                @include('partials.brand')
            </a>
        </div>
        <form action="{{ route('logout') }}" method="POST">
            @csrf
            <button class="btn btn-outline-secondary" type="submit">Keluar</button>
        </form>
    </div>
</header>
