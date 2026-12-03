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
    <div class="demo-note" style="margin-top:20px;padding-top:14px;border-top:1px solid var(--line)">
        <p class="meta" style="margin:0"><strong style="font-weight:500;color:var(--text)">Demo accounts</strong> (password: <code>password</code>)</p>
        <p class="meta" style="margin:4px 0 0"><code>admin@example.com</code> &middot; admin, can replay events<br><code>viewer@example.com</code> &middot; viewer, read only</p>
    </div>
</div>
@endsection
