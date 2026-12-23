{{--
    Pemasangan (/pasang). Self-contained like the error pages: a new server may not have a database,
    a session or the build of the app yet.
--}}
@php
    $steps = ['requirements' => 'Pemeriksaan', 'database' => 'Database', 'form' => 'Sekolah & alamat', 'done' => 'Selesai'];
    $position = array_search($step, array_keys($steps), true);
@endphp
<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>@yield('title') - Falcon Forms</title>
        <link rel="icon" href="/favicon.ico" sizes="32x32">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        @include('partials.appearance-script')
        <style>
            @include('partials.standalone-colors')
            *, *::before, *::after { box-sizing: border-box; }
            [hidden] { display: none !important; }
            body { margin: 0; min-height: 100vh; background: var(--page); color: var(--text); font-family: 'Instrument Sans', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif; font-size: .9375rem; line-height: 1.6; -webkit-font-smoothing: antialiased; }
            .shell { width: 100%; max-width: 40rem; margin: 0 auto; padding: 2rem 1rem 4rem; }
            .brand { display: flex; align-items: center; gap: .625rem; font-size: 1.125rem; font-weight: 700; letter-spacing: -.025em; }
            .steps { display: flex; gap: .5rem; margin: 1.75rem 0 0; padding: 0; list-style: none; }
            .steps li { flex: 1; min-width: 0; padding-top: .5rem; border-top: 4px solid var(--secondary-border); font-size: .75rem; font-weight: 600; color: var(--muted); }
            .steps .is-done { border-color: var(--primary); }
            .steps .is-now { border-color: var(--primary); color: var(--indigo-fg); font-weight: 800; }
            h1 { margin: 1.75rem 0 0; font-size: 1.625rem; font-weight: 900; line-height: 1.25; letter-spacing: -.02em; }
            .lead { margin: .5rem 0 0; color: var(--text-soft); }
            .card { margin-top: 1.25rem; padding: 1.25rem; border: 1px solid var(--card-border); border-radius: 1.5rem; background: var(--surface); box-shadow: 0 6px 0 var(--card-lip); }
            h2 { margin: 0; font-size: 1.0625rem; font-weight: 800; }
            .card > h2 + .note { margin-top: .125rem; }
            .note { margin: .375rem 0 0; font-size: .8125rem; line-height: 1.55; color: var(--muted); }
            .field { margin-top: 1rem; }
            label, .label { display: block; font-size: .875rem; font-weight: 700; }
            .input { display: block; width: 100%; margin-top: .375rem; padding: .6875rem .875rem; border: 1px solid var(--reference-border); border-radius: .75rem; background: var(--surface); color: var(--text); font: inherit; }
            .input:focus-visible, .button:focus-visible, .link:focus-visible { outline: 2px solid var(--focus); outline-offset: 2px; }
            .input[aria-invalid="true"] { border-color: var(--rose-fg); }
            .with-button { position: relative; }
            .with-button .input { padding-right: 5.5rem; }
            .with-button button { position: absolute; right: .375rem; top: .375rem; bottom: .375rem; padding: 0 .75rem; border: 0; border-radius: .5rem; background: var(--indigo-bg); color: var(--indigo-fg); font: inherit; font-size: .8125rem; font-weight: 700; cursor: pointer; }
            .two { display: grid; gap: 0 1rem; }
            .error { margin: .375rem 0 0; font-size: .8125rem; font-weight: 600; color: var(--rose-fg); }
            .alert { margin-top: 1.25rem; padding: .875rem 1rem; border: 1px solid var(--rose-lip); border-radius: 1rem; background: var(--rose-bg); color: var(--rose-fg); font-weight: 600; }
            .address { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; margin-top: .75rem; }
            .address code, .copyable { padding: .4375rem .75rem; border: 1px solid var(--reference-border); border-radius: .625rem; background: var(--reference-bg); font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; font-size: .875rem; overflow-wrap: anywhere; user-select: all; }
            .choice { display: flex; gap: .75rem; margin-top: .625rem; padding: .875rem 1rem; border: 1px solid var(--secondary-border); border-radius: 1rem; font-weight: 400; cursor: pointer; }
            .choice:hover { background: var(--secondary-hover); }
            .choice:has(input:checked) { border-color: var(--primary); background: var(--indigo-bg); }
            .choice:has(input:disabled) { cursor: not-allowed; opacity: .65; }
            .choice input { width: 1.125rem; height: 1.125rem; margin: .1875rem 0 0; accent-color: var(--primary); flex-shrink: 0; }
            .choice strong { display: block; font-size: .9375rem; }
            .choice span { display: block; font-size: .8125rem; line-height: 1.5; color: var(--text-soft); }
            .list { margin: .75rem 0 0; padding-left: 1.25rem; font-size: .875rem; color: var(--text-soft); }
            .list li + li { margin-top: .375rem; }
            .checks { margin: .75rem 0 0; padding: 0; list-style: none; }
            .checks li { display: flex; gap: .75rem; padding: .625rem 0; }
            .checks li + li { border-top: 1px solid var(--header-border); }
            .checks b { flex-shrink: 0; width: 1.375rem; color: var(--rose-fg); text-align: center; }
            .checks .passed b { color: #059669; }
            .button { display: inline-flex; align-items: center; justify-content: center; width: 100%; margin-top: 1.5rem; padding: .875rem 1.25rem; border: 0; border-radius: .875rem; background: var(--primary); color: #fff; box-shadow: 0 4px 0 var(--primary-lip); font: inherit; font-weight: 700; text-decoration: none; cursor: pointer; }
            .button:hover { background: var(--primary-hover); }
            .button[disabled] { opacity: .7; cursor: progress; }
            code { overflow-wrap: anywhere; }
            @media (min-width: 640px) {
                .shell { padding: 3rem 1.5rem 5rem; }
                .card { padding: 1.75rem; }
                .two { grid-template-columns: 1fr 1fr; }
                h1 { font-size: 1.875rem; }
            }
        </style>
    </head>
    <body>
        <main class="shell">
            <div class="brand"><img src="/falcon-forms-icon.svg" alt="" width="32" height="32"> Falcon Forms</div>

            @if ($position !== false)
                <ol class="steps" aria-label="Langkah pemasangan">
                    @foreach (array_values($steps) as $index => $label)
                        <li @class(['is-done' => $index < $position, 'is-now' => $index === $position]) @if ($index === $position) aria-current="step" @endif>{{ $label }}</li>
                    @endforeach
                </ol>
            @endif

            @yield('content')
        </main>
        <script>
            document.querySelectorAll('form[data-busy]').forEach(function (form) {
                form.addEventListener('submit', function () {
                    var button = form.querySelector('button[type="submit"]');
                    button.disabled = true;
                    button.textContent = form.getAttribute('data-busy');
                });
            });
            document.querySelectorAll('[data-reveal]').forEach(function (button) {
                button.addEventListener('click', function () {
                    var input = document.getElementById(button.getAttribute('data-reveal'));
                    var isHidden = input.type === 'password';
                    input.type = isHidden ? 'text' : 'password';
                    button.textContent = isHidden ? 'Tutup' : 'Lihat';
                });
            });
        </script>
        @stack('scripts')
    </body>
</html>
