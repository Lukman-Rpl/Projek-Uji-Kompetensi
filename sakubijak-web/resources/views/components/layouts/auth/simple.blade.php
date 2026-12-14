<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body class="auth-page min-h-screen antialiased">
        <div class="auth-layout">
            <section class="auth-intro" aria-hidden="true">
                <div class="auth-brand"><x-app-logo></x-app-logo><strong>SakuBijak</strong></div>
                <blockquote>"Catatan kecil hari ini, keputusan lebih tenang esok hari."</blockquote>
                <div class="auth-orbit"></div>
            </section>
            <main class="auth-panel">
                <div class="flex justify-end">
                    <button type="button" data-theme-toggle class="theme-toggle" aria-label="Ganti tema"><span data-theme-label>Mode gelap</span></button>
                </div>
                <div class="auth-form-wrap">
                    {{ $slot }}
                </div>
            </main>
        </div>
    </body>
</html>
