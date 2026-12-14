<x-layouts.app.sidebar>
    <div class="space-y-6">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="text-sm text-zinc-500">Keuangan</p>
                <h1 class="text-2xl font-semibold">Akun keuangan</h1>
            </div>
            <details class="relative">
                <summary class="cursor-pointer list-none rounded-lg bg-zinc-900 px-4 py-2 text-sm font-medium text-white dark:bg-white dark:text-zinc-900">+ Akun baru</summary>
                <form method="POST" action="{{ route('wallets.store') }}" class="absolute right-0 z-10 mt-2 grid w-72 gap-3 rounded-xl border border-zinc-200 bg-white p-4 shadow-lg dark:border-zinc-700 dark:bg-zinc-900">
                    @csrf
                    <label class="grid gap-1 text-sm">Nama akun<input required name="name" value="{{ old('name') }}" class="rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-800"></label>
                    <p class="text-xs text-zinc-500">Saldo akun dihitung dari transaksi yang dicatat.</p>
                    <button class="rounded-lg bg-sky-600 px-3 py-2 text-sm font-medium text-white">Buat akun</button>
                </form>
            </details>
        </div>
        @include('partials.flash')
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @forelse ($wallets as $wallet)
                <article class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-xs uppercase tracking-wide text-zinc-500">{{ $wallet->type === 'group' ? 'Keuangan bersama' : 'Pribadi' }}</p>
                            <h2 class="mt-1 font-semibold">{{ $wallet->name }}</h2>
                        </div>
                        <span class="rounded-full bg-emerald-100 px-2 py-1 text-xs text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300">{{ $wallet->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                    </div>
                    <p class="mt-6 text-2xl font-semibold">Rp {{ number_format($wallet->balance, 0, ',', '.') }}</p>
                    <p class="mt-1 text-xs text-zinc-500">Saldo tercatat · Anggaran Rp {{ number_format($wallet->budget_limit ?? 0, 0, ',', '.') }}</p>
                    <div class="mt-5 flex gap-2">
                        <a class="rounded-lg bg-zinc-100 px-3 py-2 text-sm dark:bg-zinc-800" href="{{ route('wallets.show', $wallet->id) }}">Detail</a>
                        <a class="rounded-lg border border-zinc-300 px-3 py-2 text-sm dark:border-zinc-600" href="{{ route('wallets.edit', $wallet->id) }}">Edit</a>
                    </div>
                </article>
            @empty
                <div class="rounded-xl border border-dashed border-zinc-300 px-6 py-12 text-center text-sm text-zinc-500 md:col-span-2 xl:col-span-3">Belum ada akun keuangan. Buat akun untuk mulai mencatat transaksi.</div>
            @endforelse
        </div>
        <div>{{ $wallets->links() }}</div>
    </div>
</x-layouts.app.sidebar>