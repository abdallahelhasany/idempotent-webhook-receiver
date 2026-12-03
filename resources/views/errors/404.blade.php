@extends('layouts.app')
@section('title', 'Page not found')
@section('content')
<div class="card error-card">
    <p class="error-code">404</p>
    <h1 class="page-title">Page not found</h1>
    <p class="meta">We could not find what you were looking for.</p>
    <a href="{{ url('/') }}" class="btn btn-primary">Back to events</a>
</div>
@endsection
