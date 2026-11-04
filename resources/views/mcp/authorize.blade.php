@extends('mcp.layout')

@section('title', 'Подключение ChatGPT — AI Job Hunter')

@section('content')
    <h1>Разрешить доступ?</h1>
    <p>Приложение <strong>{{ $client->name }}</strong> запрашивает доступ к профилю {{ $user->email ?? $user->name }}.</p>
    <p>После подключения оно сможет:</p>
    <ul>
        <li>Читать твой профиль, текст резюме и предпочтения.</li>
        <li>Сохранять вакансии и персональные оценки соответствия.</li>
    </ul>
    <p>Этот доступ не отправляет отклики работодателям.</p>

    <form method="post" action="{{ route('passport.authorizations.approve') }}">
        @csrf
        <input type="hidden" name="state" value="{{ $request->query('state', '') }}">
        <input type="hidden" name="client_id" value="{{ $client->id }}">
        <input type="hidden" name="auth_token" value="{{ $authToken }}">
        <button type="submit">Разрешить доступ</button>
    </form>

    <form method="post" action="{{ route('passport.authorizations.deny') }}">
        @csrf
        @method('DELETE')
        <input type="hidden" name="state" value="{{ $request->query('state', '') }}">
        <input type="hidden" name="client_id" value="{{ $client->id }}">
        <input type="hidden" name="auth_token" value="{{ $authToken }}">
        <button class="secondary" type="submit">Отказать</button>
    </form>
@endsection