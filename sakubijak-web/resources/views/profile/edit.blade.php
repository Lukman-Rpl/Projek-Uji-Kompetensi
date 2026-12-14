<x-layouts.app.sidebar>
    <div class="max-w-2xl space-y-6">
        <div>
            <a href="{{ route('profile.index') }}" class="text-sm text-sky-600 hover:underline">← Kembali ke profil</a>
            <h1 class="mt-2 text-2xl font-semibold">Edit profil</h1>
        </div>@include('partials.flash')<form class="space-y-5 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900" method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data">
            @csrf @method('PUT')
            <label class="grid gap-1 text-sm">Nama<input required name="name" value="{{ old('name', $user->name) }}" class="rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-800"></label>
            <label class="grid gap-1 text-sm">Email<input required type="email" name="email" value="{{ old('email', $user->email) }}" class="rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-800"></label>
            <label class="grid gap-1 text-sm">Foto profil<input type="file" name="profile_photo" accept="image/jpeg,image/png" class="rounded-lg border border-zinc-300 p-2 text-sm dark:border-zinc-600"></label>
            <label class="grid gap-1 text-sm">Password baru <span class="text-xs text-zinc-500">Kosongkan jika tidak ingin mengganti. Jika diisi, minimal 8 karakter dengan huruf besar/kecil, angka, simbol, tanpa spasi.</span><input type="password" name="password" autocomplete="new-password" class="rounded-lg border-zinc-300 dark:border-zinc-600 dark:bg-zinc-800">@error('password')<span class="text-xs text-red-600">{{ $message }}</span>@enderror</label>
            <button class="rounded-lg bg-zinc-900 px-4 py-2 text-sm font-medium text-white dark:bg-white dark:text-zinc-900">Simpan perubahan</button>
        </form>
    </div>
</x-layouts.app.sidebar>