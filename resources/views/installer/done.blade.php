@extends('installer.layout')

@section('title', 'Selesai')

@section('content')
    <h1>Falcon Forms siap dipakai</h1>
    <p class="lead">Masuk dengan <strong>{{ $admin->email }}</strong> dan kata sandi yang baru Anda buat.</p>

    <section class="card">
        <h2>Bagikan alamat ini</h2>
        <p class="note">Di Wi-Fi atau jaringan sekolah:</p>
        <div class="address">
            @forelse ($lanUrls as $url)
                <code>{{ $url }}</code>
            @empty
                <p class="note">Belum ada: komputer ini belum tersambung ke jaringan.</p>
            @endforelse
        </div>
        @if ($publicUrl)
            <p class="note" style="margin-top: 1rem">Dari internet, setelah langkah di bawah selesai:</p>
            <div class="address"><code>{{ $publicUrl }}</code></div>
            <ol class="list">
                @if ($publicMode === 'cloudflare')
                    <li>Di Cloudflare, Public Hostname tunnel harus menuju <strong>{{ preg_replace('#^https?://#', '', $tunnelTarget) }}</strong> (HTTP).</li>
                    @unless (config('server.is_package'))
                        <li>Di komputer server, jalankan <code>php artisan tunnel:run</code> dan biarkan menyala.</li>
                    @endunless
                @else
                    <li>Catatan DNS <strong>A</strong> domain berisi IP publik server ini.</li>
                    <li>Port <strong>80</strong> dan <strong>443</strong> sampai ke server ini.</li>
                    @unless (config('server.is_package'))
                        <li>Pasang situsnya di Caddy: <code>php artisan lan:caddy</code>.</li>
                    @endunless
                @endif
                <li>Setelah masuk, buka <strong>Pengaturan › Alamat Server</strong> untuk memeriksa apakah domain sudah terbuka.</li>
            </ol>
        @endif
        <a class="button" href="{{ route('login', absolute: false) }}">Masuk</a>
    </section>
@endsection
