@extends('installer.layout')

@section('title', 'Pemasangan')

@section('content')
    @php
        $value = fn (string $field, string $default = '') => is_string(request()->input($field)) ? request()->input($field) : $default;
        $mode = $value('public_mode', 'off');
    @endphp

    <h1>Siapkan server ujian Anda</h1>
    <p class="lead">Tinggal satu halaman ini. Semuanya bisa diubah lagi nanti.</p>

    @if ($errors->has('install'))
        <div class="alert" role="alert">{{ $errors->first('install') }}</div>
    @elseif ($errors->any())
        <div class="alert" role="alert">Ada isian yang perlu diperbaiki di bawah.</div>
    @endif

    <form method="post" action="{{ route('installer.store', absolute: false) }}" data-busy="Memasang, tunggu sebentar…">
        <input type="hidden" name="kode" value="{{ $code }}">

        <section class="card">
            <h2>Sekolah dan admin</h2>
            <p class="note">Admin mengelola guru, siswa, dan server.</p>

            @foreach ([
                ['school', 'Nama sekolah', 'text', 'organization', 'SMP Negeri 1 Contoh'],
                ['name', 'Nama Anda', 'text', 'name', ''],
                ['email', 'Email untuk masuk', 'email', 'username', 'admin@sekolah.sch.id'],
            ] as [$field, $label, $type, $autocomplete, $placeholder])
                <div class="field">
                    <label for="{{ $field }}">{{ $label }}</label>
                    <input class="input" id="{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ $value($field) }}" autocomplete="{{ $autocomplete }}" placeholder="{{ $placeholder }}" required @if ($errors->has($field)) aria-invalid="true" aria-describedby="{{ $field }}-error" @endif>
                    @if ($errors->has($field))
                        <p class="error" id="{{ $field }}-error">{{ $errors->first($field) }}</p>
                    @endif
                </div>
            @endforeach

            <div class="field">
                <label for="password">Kata sandi</label>
                <div class="with-button">
                    <input class="input" id="password" name="password" type="password" minlength="8" autocomplete="new-password" placeholder="Minimal 8 karakter" required @if ($errors->has('password')) aria-invalid="true" aria-describedby="password-error" @endif>
                    <button type="button" data-reveal="password">Lihat</button>
                </div>
                @if ($errors->has('password'))
                    <p class="error" id="password-error">{{ $errors->first('password') }}</p>
                @endif
            </div>
        </section>

        <section class="card">
            <h2>Alamat di sekolah</h2>
            <p class="note">Selalu terbuka untuk perangkat di Wi-Fi atau jaringan sekolah, juga saat internet mati.</p>
            <div class="address">
                @forelse ($lanUrls as $url)
                    <code>{{ $url }}</code>
                @empty
                    <p class="note">Komputer ini belum tersambung ke jaringan. Alamatnya muncul di menu Alamat Server setelah tersambung.</p>
                @endforelse
            </div>
        </section>

        <section class="card">
            <h2 id="internet">Buka juga dari internet?</h2>
            <p class="note">Perlu bila siswa atau guru membuka dari rumah.</p>

            <div role="radiogroup" aria-labelledby="internet">
                <label class="choice">
                    <input type="radio" name="public_mode" value="off" @checked($mode === 'off')>
                    <div><strong>Tidak, di sekolah saja</strong><span>Paling sederhana. Bisa ditambahkan kapan saja.</span></div>
                </label>
                <label class="choice">
                    <input type="radio" name="public_mode" value="cloudflare" @checked($mode === 'cloudflare')>
                    <div><strong>Ya, domain lewat Cloudflare Tunnel</strong><span>Cocok untuk internet sekolah atau rumah. Tidak perlu IP publik atau mengatur router.</span></div>
                </label>
                <label class="choice">
                    <input type="radio" name="public_mode" value="direct" @checked($mode === 'direct') @disabled($directProblem !== null)>
                    <div><strong>Ya, domain langsung ke server ini</strong><span>{{ $directProblem ?? 'Untuk server dengan IP publik. HTTPS dibuat otomatis.' }}</span></div>
                </label>
            </div>
            @if ($errors->has('public_mode'))
                <p class="error">{{ $errors->first('public_mode') }}</p>
            @endif

            <div class="field" data-for="cloudflare direct" @if ($mode === 'off') hidden @endif>
                <label for="public_domain">Domain</label>
                <input class="input" id="public_domain" name="public_domain" value="{{ $value('public_domain') }}" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="ujian.sekolah.sch.id" @if ($errors->has('public_domain')) aria-invalid="true" aria-describedby="public_domain-error" @endif>
                @if ($errors->has('public_domain'))
                    <p class="error" id="public_domain-error">{{ $errors->first('public_domain') }}</p>
                @endif
            </div>

            <ol class="list" data-for="direct" @if ($mode !== 'direct') hidden @endif>
                <li>Di pengelola domain, buat catatan DNS jenis <strong>A</strong> yang berisi IP publik server ini.</li>
                <li>Server di belakang router? Teruskan port <strong>80</strong> dan <strong>443</strong> ke server ini.</li>
            </ol>

            <div data-for="cloudflare" @if ($mode !== 'cloudflare') hidden @endif>
                <ol class="list">
                    <li>Buka <strong>one.dash.cloudflare.com</strong> › Networks › Tunnels, lalu buat tunnel jenis Cloudflared.</li>
                    <li>Di Public Hostname, isi domain di atas dengan Service <strong>HTTP</strong> dan alamat <strong>{{ preg_replace('#^https?://#', '', $tunnelTarget) }}</strong>.</li>
                    <li>Salin perintah pemasangan yang ditampilkan Cloudflare, lalu tempel di sini. Tokennya diambil otomatis.</li>
                </ol>
                <div class="field">
                    <label for="tunnel_token">Token tunnel</label>
                    <input class="input" id="tunnel_token" name="tunnel_token" value="{{ $value('tunnel_token') }}" autocomplete="off" spellcheck="false" placeholder="cloudflared service install eyJ…" @if ($errors->has('tunnel_token')) aria-invalid="true" aria-describedby="tunnel_token-error" @endif>
                    @if ($errors->has('tunnel_token'))
                        <p class="error" id="tunnel_token-error">{{ $errors->first('tunnel_token') }}</p>
                    @endif
                </div>
            </div>
        </section>

        <button class="button" type="submit">Pasang sekarang</button>
    </form>
@endsection

@push('scripts')
    <script>
        (function () {
            var choices = document.querySelectorAll('input[name="public_mode"]');
            function show() {
                var mode = (document.querySelector('input[name="public_mode"]:checked') || {}).value;
                document.querySelectorAll('[data-for]').forEach(function (part) {
                    part.hidden = part.getAttribute('data-for').split(' ').indexOf(mode) === -1;
                });
            }
            choices.forEach(function (choice) { choice.addEventListener('change', show); });
            show();
        })();
    </script>
@endpush
