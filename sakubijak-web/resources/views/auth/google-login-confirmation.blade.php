<x-layouts.auth.simple>
    <div class="w-full max-w-md rounded-2xl border border-blue-100 bg-white p-8 text-center shadow-xl shadow-blue-100/60">
        <p class="text-sm font-semibold uppercase tracking-[0.2em] text-blue-600">SakuBijak</p>

        @if ($confirmation['confirmed'])
            <h1 class="mt-3 text-2xl font-bold text-blue-950">Login dikonfirmasi</h1>
            @if ($confirmation['channel'] === 'web')
                <p class="mt-3 text-sm text-slate-600">Login berhasil dikonfirmasi. Anda dapat melanjutkan ke SakuBijak.</p>
            @else
                <p class="mt-3 text-sm text-slate-600">Login dikonfirmasi. Kembali ke aplikasi SakuBijak untuk menyelesaikan login.</p>
            @endif
        @else
            <h1 class="mt-3 text-2xl font-bold text-blue-950">Konfirmasi login Google</h1>
            <p class="mt-3 text-sm text-slate-600">Konfirmasi bahwa Anda sedang mencoba login ke SakuBijak menggunakan Google.</p>
            <p class="mt-2 text-sm text-slate-500">{{ $confirmation['user']->email }}</p>
            <form action="{{ route('google.confirm.submit', ['requestId' => $requestId, 'token' => $token], absolute: false) }}" method="POST" class="mt-6">
                @csrf
                <button type="submit" class="w-full rounded-lg bg-blue-600 py-2.5 font-semibold text-white transition hover:bg-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-300">Ya, ini saya</button>
            </form>
        @endif
    </div>
</x-layouts.auth.simple>
