<x-layouts.app.sidebar>
    <div class="space-y-6">
        <div>
            <a href="{{ route('groups.index') }}" class="text-sm text-sky-600 hover:underline">← Semua ruang bersama</a>
            <div class="mt-2 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p class="text-sm text-zinc-500">Keuangan bersama</p>
                    <h1 class="text-2xl font-semibold">{{ $group->name }}</h1>
                </div>
                <div class="flex gap-2">
                    <a href="{{ route('groups.members', $group->id) }}" class="rounded-lg border border-zinc-300 px-4 py-2 text-sm dark:border-zinc-600">Anggota</a>
                    <form method="POST" action="{{ route('groups.destroy', $group->id) }}" onsubmit="return confirm('Hapus ruang keuangan ini?')">
                        @csrf
                        @method('DELETE')
                        <button class="rounded-lg border border-rose-300 px-4 py-2 text-sm text-rose-600 dark:border-rose-900">Hapus</button>
                    </form>
                </div>
            </div>
        </div>
        @include('partials.flash')
        <div class="grid gap-4 md:grid-cols-3">
            <div class="rounded-xl bg-zinc-900 p-5 text-white dark:bg-zinc-950">
                <p class="text-sm text-zinc-400">Saldo tercatat bersama</p>
                <p class="mt-2 text-2xl font-semibold">Rp {{ number_format($group->wallet?->balance ?? 0, 0, ',', '.') }}</p>
            </div>
            <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <p class="text-sm text-zinc-500">Anggota</p>
                <p class="mt-2 text-2xl font-semibold">{{ $group->users->count() }}</p>
            </div>
            <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <p class="text-sm text-zinc-500">Kode undangan</p>
                <p class="mt-2 break-all font-mono font-semibold">{{ $group->invites->first()?->code ?? $group->invite_code ?? '-' }}</p>
            </div>
        </div>
        <section class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <h2 class="border-b border-zinc-200 px-5 py-4 font-semibold dark:border-zinc-700">Aktivitas keuangan bersama</h2>
            <div class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($transactions as $transaction)
                    <a href="{{ route('transactions.show', $transaction->id) }}" class="flex items-center justify-between gap-4 px-5 py-4 hover:bg-zinc-50 dark:hover:bg-zinc-800">
                        <div>
                            <p class="font-medium">{{ $transaction->description ?: 'Transaksi tanpa keterangan' }}</p>
                            <p class="text-xs text-zinc-500">{{ $transaction->date?->format('d M Y H:i') }} · {{ $transaction->user?->name }} · {{ $transaction->is_transfer ? 'Transfer antar akun' : ($transaction->categories?->categories ?: 'Tanpa kategori') }}</p>
                        </div>
                        <span class="shrink-0 font-semibold {{ $transaction->is_transfer ? 'text-sky-600' : ($transaction->type === 'income' ? 'text-emerald-600' : 'text-rose-600') }}">{{ $transaction->is_transfer ? 'Transfer ·' : ($transaction->type === 'income' ? '+' : '-') }} Rp {{ number_format($transaction->amount, 0, ',', '.') }}</span>
                    </a>
                @empty
                    <p class="px-5 py-10 text-center text-sm text-zinc-500">Belum ada aktivitas keuangan bersama.</p>
                @endforelse
            </div>
            <div class="p-5">{{ $transactions->links() }}</div>
        </section>
    </div>
</x-layouts.app.sidebar>