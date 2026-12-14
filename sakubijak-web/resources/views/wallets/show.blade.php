<x-layouts.app.sidebar>
    <div class="space-y-6">
        <div>
            <a href="{{ route('wallets.index') }}" class="text-sm text-sky-600 hover:underline">← Semua akun</a>
            <div class="mt-2 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-sm text-zinc-500">{{ $wallet->type === 'group' ? 'Keuangan bersama' : 'Akun pribadi' }}</p>
                    <h1 class="text-2xl font-semibold">{{ $wallet->name }}</h1>
                </div>
                <a href="{{ route('wallets.edit', $wallet->id) }}" class="rounded-lg bg-zinc-900 px-4 py-2 text-sm font-medium text-white dark:bg-white dark:text-zinc-900">Edit nama akun</a>
            </div>
        </div>
        @include('partials.flash')
        <div class="grid gap-4 md:grid-cols-3">
            <div class="rounded-xl bg-zinc-900 p-5 text-white dark:bg-zinc-950">
                <p class="text-sm text-zinc-400">Saldo tercatat</p>
                <p class="mt-2 text-2xl font-semibold">Rp {{ number_format($wallet->balance, 0, ',', '.') }}</p>
            </div>
            <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <p class="text-sm text-zinc-500">Anggaran total</p>
                <p class="mt-2 text-2xl font-semibold">Rp {{ number_format($wallet->budget_limit ?? 0, 0, ',', '.') }}</p>
            </div>
            <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <p class="text-sm text-zinc-500">Jumlah aktivitas</p>
                <p class="mt-2 text-2xl font-semibold">{{ $transactions->total() }}</p>
            </div>
        </div>
        <section class="grid gap-5 rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900 md:grid-cols-[1fr_1.2fr]">
            <div>
                <h2 class="font-semibold">Anggaran akun</h2>
                <p class="mt-1 text-sm text-zinc-500">Atur batas pengeluaran total atau per kategori.</p>
                <form method="POST" action="{{ route('wallets.budget', $wallet->id) }}" class="mt-4 grid gap-3">
                    @csrf
                    <input type="hidden" name="is_total_budget" value="1">
                    <label class="grid gap-1 text-sm">Kategori
                        <select name="category_id" class="rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-800">
                            <option value="">Anggaran total akun</option>
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}">{{ $category->categories }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="grid gap-1 text-sm">Batas anggaran (Rp)<input name="limit_amount" type="number" min="0" step="0.01" required class="rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-800"></label>
                    <button class="justify-self-start rounded-lg bg-zinc-900 px-4 py-2 text-sm font-medium text-white dark:bg-white dark:text-zinc-900">Simpan anggaran</button>
                </form>
            </div>
            <div>
                <h3 class="text-sm font-medium text-zinc-600 dark:text-zinc-300">Anggaran kategori tersimpan</h3>
                <ul class="mt-3 divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                    @forelse ($wallet->categories->where('limit_amount', '>', 0) as $budget)
                        <li class="flex justify-between gap-4 py-2"><span>{{ $budget->categories }}</span><span>Rp {{ number_format($budget->limit_amount, 0, ',', '.') }}</span></li>
                    @empty
                        <li class="py-2 text-zinc-500">Belum ada anggaran kategori.</li>
                    @endforelse
                </ul>
            </div>
        </section>
        <section class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex items-center justify-between border-b border-zinc-200 px-5 py-4 dark:border-zinc-700">
                <h2 class="font-semibold">Riwayat aktivitas</h2>
                <a href="{{ route('transactions.index') }}" class="text-sm text-sky-600 hover:underline">Catat transaksi</a>
            </div>
            <div class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($transactions as $transaction)
                    <a href="{{ route('transactions.show', $transaction->id) }}" class="flex items-center justify-between gap-4 px-5 py-4 hover:bg-zinc-50 dark:hover:bg-zinc-800">
                        <div>
                            <p class="font-medium">{{ $transaction->description ?: 'Transaksi tanpa keterangan' }}</p>
                            <p class="text-xs text-zinc-500">{{ $transaction->date?->format('d M Y H:i') }} · {{ $transaction->is_transfer ? 'Transfer antar akun' : ($transaction->category?->categories ?: $transaction->categories?->categories) }}</p>
                        </div>
                        <span class="shrink-0 font-semibold {{ $transaction->is_transfer ? 'text-sky-600' : ($transaction->type === 'income' ? 'text-emerald-600' : 'text-rose-600') }}">{{ $transaction->is_transfer ? 'Transfer ·' : ($transaction->type === 'income' ? '+' : '-') }} Rp {{ number_format($transaction->amount, 0, ',', '.') }}</span>
                    </a>
                @empty
                    <p class="px-5 py-10 text-center text-sm text-zinc-500">Belum ada aktivitas pada akun ini.</p>
                @endforelse
            </div>
            <div class="p-5">{{ $transactions->links() }}</div>
        </section>
    </div>
</x-layouts.app.sidebar>