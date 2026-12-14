<x-layouts.app.sidebar>
    <div class="max-w-3xl space-y-6">
        <div>
            <a href="{{ route('wallets.show', $wallet->id) }}" class="text-sm text-sky-600 hover:underline">← Kembali ke akun</a>
            <h1 class="mt-2 text-2xl font-semibold">Edit {{ $wallet->name }}</h1>
        </div>
        @include('partials.flash')
        <form method="POST" action="{{ route('wallets.update', $wallet->id) }}" class="grid gap-4 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
            @csrf
            @method('PUT')
            <label class="grid gap-1 text-sm">Nama akun<input required name="name" value="{{ old('name', $wallet->name) }}" class="rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-800"></label>
            <div class="flex flex-wrap gap-2">
                <button class="rounded-lg bg-zinc-900 px-4 py-2 text-sm font-medium text-white dark:bg-white dark:text-zinc-900">Simpan nama</button>
            </div>
        </form>
        <form method="POST" action="{{ route('wallets.destroy', $wallet->id) }}" onsubmit="return confirm('Hapus akun ini?')">
            @csrf
            @method('DELETE')
            <button class="text-sm text-rose-600 hover:underline">Hapus akun</button>
        </form>
    </div>
</x-layouts.app.sidebar>