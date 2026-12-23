@extends('installer.layout')

@section('title', 'Kode pemasangan')

@section('content')
    <h1>Server baru, belum dipasang</h1>
    <p class="lead">Masukkan kode pemasangan. Kode ini memastikan hanya Anda, pemilik server, yang bisa membuat akun admin.</p>

    <form class="card" method="get" action="{{ route('installer.show', absolute: false) }}">
        <label for="kode">Kode pemasangan</label>
        <input class="input" id="kode" name="kode" autocomplete="off" autocapitalize="none" spellcheck="false" required autofocus @if ($isWrong) aria-invalid="true" aria-describedby="kode-error" @endif>
        @if ($isWrong)
            <p class="error" id="kode-error">Kode tidak cocok. Periksa lagi huruf dan angkanya.</p>
        @endif

        <p class="note">Kode tampil di Terminal saat pemasangan. Terlewat? Di komputer server, buka berkas <code>storage/app/private/kode-pemasangan.txt</code> atau jalankan:</p>
        <div class="address"><code>{{ config('server.is_package') ? './install.sh' : 'php artisan app:setup-link' }}</code></div>

        <button class="button" type="submit">Lanjut</button>
    </form>
@endsection
