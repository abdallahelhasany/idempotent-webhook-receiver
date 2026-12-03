@extends('layouts.app')
@section('title', 'Sign in')
@section('content')
<div class="auth-card card">
    <h1 class="page-title">Sign in</h1>
    <p class="meta">Dashboard access for the webhook receiver.</p>
    <form method="POST" action="{{ url('/login') }}" class="stack">
        @csrf
        <label class="field">
            <span>Email</span>
            <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            @error('email')<span class="field-error">{{ $message }}</span>@enderror
        </label>
        <label class="field">
            <span>Password</span>
            <input type="password" name="password" required autocomplete="current-password">
            @error('password')<span class="field-error">{{ $message }}</span>@enderror
        </label>
        <button type="submit" class="btn btn-primary">Sign in</button>
    </form>
</div>
@endsection
