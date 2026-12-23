@extends('installer.layout')

@section('title', 'Database')

@section('content')
    @php
        $value = fn (string $field, string $default) => is_string(request()->input($field)) ? request()->input($field) : $default;
    @endphp

    <h1>Sambungkan database</h1>
    <p class="lead">Semua soal dan jawaban disimpan di PostgreSQL. Bila databasenya belum ada, akan dibuatkan.</p>

    @if ($errors->has('connection'))
        <div class="alert" role="alert">{{ $errors->first('connection') }}</div>
    @endif

    <form class="card" method="post" action="{{ route('installer.database', absolute: false) }}" data-busy="Menyambungkan…">
        <input type="hidden" name="kode" value="{{ $code }}">
        <div class="two">
            @foreach ([
                ['host', 'Alamat server', '127.0.0.1', 'text'],
                ['port', 'Port', '5432', 'number'],
                ['database', 'Nama database', 'falconforms', 'text'],
                ['username', 'Pengguna', 'postgres', 'text'],
            ] as [$field, $label, $default, $type])
                <div class="field">
                    <label for="{{ $field }}">{{ $label }}</label>
                    <input class="input" id="{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ $value($field, $default) }}" autocomplete="off" spellcheck="false" required @if ($errors->has($field)) aria-invalid="true" @endif>
                    @if ($errors->has($field))
                        <p class="error">{{ $errors->first($field) }}</p>
                    @endif
                </div>
            @endforeach
        </div>
        <div class="field">
            <label for="password">Kata sandi database</label>
            <div class="with-button">
                <input class="input" id="password" name="password" type="password" autocomplete="off">
                <button type="button" data-reveal="password">Lihat</button>
            </div>
            <p class="note">Kosongkan bila PostgreSQL Anda tidak memakai kata sandi.</p>
            @if ($errors->has('password'))
                <p class="error">{{ $errors->first('password') }}</p>
            @endif
        </div>
        <button class="button" type="submit">Sambungkan</button>
    </form>
@endsection
