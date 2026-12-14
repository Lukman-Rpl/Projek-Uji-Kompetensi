<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen text-slate-800">
        <div class="app-shell min-h-screen lg:flex">
            <aside class="app-sidebar lg:flex lg:min-h-screen lg:w-[16.5rem] lg:flex-col">
                <div class="sidebar-brand px-6 py-5">
                    <a href="{{ route('dashboard') }}" class="flex items-center gap-3">
                        <x-app-logo></x-app-logo>
                        <span>
                            <strong>SakuBijak</strong>
                            <small>Pencatat keuangan</small>
                        </span>
                    </a>
                </div>
                <nav class="sidebar-nav flex gap-2 overflow-x-auto px-4 py-5 lg:block lg:flex-1 lg:space-y-1" aria-label="Navigasi utama">
                    @foreach ([['dashboard', 'Dashboard'], ['wallets.index', 'Akun keuangan'], ['transactions.index', 'Transaksi'], ['groups.index', 'Keuangan bersama'], ['profile.index', 'Profil']] as [$routeName, $label])
                        <a href="{{ route($routeName) }}" class="sidebar-link {{ request()->routeIs($routeName === 'dashboard' ? 'dashboard' : Str::beforeLast($routeName, '.').'.*') ? 'is-active' : '' }}">
                            {{ $label }}
                        </a>
                    @endforeach
                </nav>
                <div class="sidebar-footer p-4">
                    <button type="button" data-theme-toggle class="theme-toggle mb-3 flex w-full items-center justify-between" aria-label="Ganti tema">
                        <span data-theme-label>Mode gelap</span><span class="theme-dot" aria-hidden="true"></span>
                    </button>
                    <div class="sidebar-user mb-3 hidden lg:block">
                        <p>{{ auth()->user()->name }}</p>
                        <span>{{ auth()->user()->email }}</span>
                    </div>
                    <form method="POST" action="{{ route('logout') }}" class="hidden lg:block">
                        @csrf
                        <button type="submit" class="sidebar-logout">Keluar akun</button>
                    </form>
                </div>
            </aside>
            <main class="min-w-0 flex-1 p-4 sm:p-6 lg:p-8">
                {{ $slot }}
            </main>
        </div>
    </body>
</html>
