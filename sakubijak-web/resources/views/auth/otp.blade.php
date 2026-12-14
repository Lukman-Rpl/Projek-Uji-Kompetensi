<x-layouts.auth.simple>
    <div class="w-full max-w-md rounded-2xl border border-blue-100 bg-white p-8 shadow-xl shadow-blue-100/60">
        <div class="mb-7 text-center">
            <p class="text-sm font-semibold uppercase tracking-[0.2em] text-blue-600">SakuBijak</p>
            <h1 class="mt-3 text-2xl font-bold text-blue-950">Verifikasi kode OTP</h1>
            <p class="mt-2 text-sm text-slate-500">Masukkan kode yang kami kirim ke {{ $email }}.</p>
        </div>
        @if (session('status'))<div class="mb-4 rounded-lg bg-blue-50 p-3 text-sm text-blue-700">{{ session('status') }}</div>@endif
        <form action="{{ route('login.otp') }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label for="otp" class="block text-sm font-medium text-slate-700">Kode OTP</label>
                <input type="text" id="otp" name="otp" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus class="mt-1 block w-full rounded-lg border border-blue-200 px-4 py-2.5 text-center text-lg tracking-[0.3em] outline-none transition focus:border-blue-500 focus:ring-2 focus:ring-blue-100">
                @error('otp')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="w-full rounded-lg bg-blue-600 py-2.5 font-semibold text-white transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-300">Verifikasi dan masuk</button>
        </form>
        <form action="{{ route('login.otp.resend') }}" method="POST" class="mt-4 text-center">
            @csrf
            <button type="submit" class="text-sm font-medium text-blue-600 hover:underline">Kirim ulang kode</button>
        </form>
    </div>
</x-layouts.auth.simple>