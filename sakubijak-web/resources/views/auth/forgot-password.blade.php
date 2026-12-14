<x-layouts.auth.simple>
    <div class="w-full max-w-md rounded-2xl border border-blue-100 bg-white p-8 shadow-xl shadow-blue-100/60">
        <div class="mb-7 text-center">
            <p class="text-sm font-semibold uppercase tracking-[0.2em] text-blue-600">SakuBijak</p>
            <h1 class="mt-3 text-2xl font-bold text-blue-950">Reset kata sandi</h1>
            <p class="mt-2 text-sm text-slate-500">Minta kode OTP ke email Anda, lalu gunakan kode tersebut untuk membuat kata sandi baru.</p>
        </div>

        @if (session('status'))
            <div class="mb-4 rounded-lg bg-blue-50 p-3 text-sm text-blue-700">{{ session('status') }}</div>
        @endif

        <form action="{{ route('password.email', absolute: false) }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label for="request_email" class="block text-sm font-medium text-slate-700">Alamat email</label>
                <input type="email" id="request_email" name="email" value="{{ old('email') }}" required class="mt-1 block w-full rounded-lg border border-blue-200 px-4 py-2.5 text-sm outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                @error('email')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="w-full rounded-lg bg-blue-600 py-2.5 font-semibold text-white transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-300">Kirim kode OTP</button>
        </form>

        <div class="my-6 border-t border-blue-100"></div>

        <form action="{{ route('password.otp.reset', absolute: false) }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label for="reset_email" class="block text-sm font-medium text-slate-700">Alamat email</label>
                <input type="email" id="reset_email" name="email" value="{{ old('email') }}" required class="mt-1 block w-full rounded-lg border border-blue-200 px-4 py-2.5 text-sm outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
            </div>
            <div>
                <label for="otp" class="block text-sm font-medium text-slate-700">Kode OTP</label>
                <input type="text" id="otp" name="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required class="mt-1 block w-full rounded-lg border border-blue-200 px-4 py-2.5 text-sm outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                @error('otp')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="password" class="block text-sm font-medium text-slate-700">Kata sandi baru</label>
                <input type="password" id="password" name="password" required autocomplete="new-password" class="mt-1 block w-full rounded-lg border border-blue-200 px-4 py-2.5 text-sm outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                <p class="mt-1 text-xs text-slate-500">Minimal 8 karakter: huruf besar, huruf kecil, angka, dan simbol; tanpa spasi.</p>
                @error('password')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="password_confirmation" class="block text-sm font-medium text-slate-700">Konfirmasi kata sandi baru</label>
                <input type="password" id="password_confirmation" name="password_confirmation" required class="mt-1 block w-full rounded-lg border border-blue-200 px-4 py-2.5 text-sm outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
            </div>
            <button type="submit" class="w-full rounded-lg bg-blue-600 py-2.5 font-semibold text-white transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-300">Reset kata sandi</button>
        </form>

        <p class="mt-6 text-center text-sm text-slate-600"><a href="{{ route('login', absolute: false) }}" class="font-semibold text-blue-600 hover:underline">Kembali ke halaman masuk</a></p>
    </div>
</x-layouts.auth.simple>
