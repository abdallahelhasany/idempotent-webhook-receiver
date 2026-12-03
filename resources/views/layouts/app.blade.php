<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Webhook Receiver') · Abdallah Elhasany</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=IBM+Plex+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<header class="topbar">
    <div class="wrap topbar-inner">
        <a href="{{ url('/') }}" class="brand">
            <span class="brand-mark">Abdallah Elhasany</span>
            <span class="brand-product">Webhook Receiver</span>
        </a>
        @auth
            <div class="topbar-user">
                <span class="meta">{{ auth()->user()->name }} · {{ auth()->user()->role }}</span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-quiet">Sign out</button>
                </form>
            </div>
        @endauth
    </div>
</header>

<main class="wrap main">
    @if (session('status'))
        <div class="notice notice-ok" role="status">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="notice notice-danger" role="alert">{{ session('error') }}</div>
    @endif
    @yield('content')
</main>

<footer class="footer">
    <div class="wrap">Abdallah Elhasany | عبدالله الحسني</div>
</footer>
<script>document.querySelectorAll("table").forEach(function(t){var h=[].map.call(t.querySelectorAll("thead th"),function(x){return x.textContent.trim()});t.querySelectorAll("tbody tr").forEach(function(r){[].forEach.call(r.children,function(c,i){if(h[i])c.setAttribute("data-label",h[i])})});t.classList.add("stackable")})</script></body>
</html>
