@extends('installer.layout')

@section('title', 'Pemeriksaan')

@section('content')
    <h1>Ada yang perlu disiapkan dulu</h1>
    <p class="lead">Benahi yang bertanda silang di komputer server, lalu periksa lagi.</p>

    @if ($problem)
        <div class="alert" role="alert">{{ $problem }}</div>
    @endif

    <div class="card">
        <ul class="checks" style="margin-top: 0">
            @foreach ($requirements as $requirement)
                <li @class(['passed' => $requirement['passed']])>
                    <b aria-hidden="true">{{ $requirement['passed'] ? '✓' : '✕' }}</b>
                    <div>
                        <strong>{{ $requirement['label'] }}</strong>
                        @unless ($requirement['passed'])
                            <p class="note">{{ $requirement['hint'] }}</p>
                        @endunless
                    </div>
                </li>
            @endforeach
        </ul>
        <a class="button" href="{{ route('installer.show', ['kode' => $code], false) }}">Periksa lagi</a>
    </div>
@endsection
