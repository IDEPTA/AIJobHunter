@extends('mcp.layout')

@section('title', 'Вход — AI Job Hunter')

@section('content')
    <h1>AI Job Hunter</h1>
    <p>Войди в свой профиль, чтобы подключить ChatGPT.</p>

    @if ($errors->any())
        <p class="error" role="alert">{{ $errors->first() }}</p>
    @endif

    <form method="post" action="{{ route('login.store') }}">
        @csrf
        <label for="email">Email</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="username" autofocus>
        <label for="password">Пароль</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">
        <button type="submit">Войти</button>
    </form>
@endsection