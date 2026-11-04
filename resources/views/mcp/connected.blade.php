@extends('mcp.layout')

@section('content')
    <h1>Вход выполнен</h1>
    <p>Ты вошёл как {{ auth()->user()->email }}. Для выдачи доступа вернись в ChatGPT и продолжи подключение AI Job Hunter.</p>
    <form method="post" action="{{ route('logout') }}">
        @csrf
        <button class="secondary" type="submit">Выйти</button>
    </form>
@endsection