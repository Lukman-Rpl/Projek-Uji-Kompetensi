<x-layouts.app.sidebar>
    <div class="max-w-xl space-y-6">
        <div>
            <a href="{{ route('groups.index') }}" class="text-sm text-sky-600 hover:underline">← Semua ruang bersama</a>
            <h1 class="mt-2 text-2xl font-semibold">Buat ruang keuangan bersama</h1>
            <p class="mt-1 text-sm text-zinc-500">Akun bersama dan kode undangan akan dibuat otomatis.</p>
        </div>
        @include('partials.flash')
        <form method="POST" action="{{ route('groups.store') }}" class="grid gap-4 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
            @csrf
            <label class="grid gap-1 text-sm">Nama ruang<input required name="name" value="{{ old('name') }}" maxlength="255" class="rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-800"></label>
            @error('name')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
            <button class="rounded-lg bg-zinc-900 px-4 py-2 text-sm font-medium text-white dark:bg-white dark:text-zinc-900">Buat ruang</button>
        </form>
    </div>
</x-layouts.app.sidebar>