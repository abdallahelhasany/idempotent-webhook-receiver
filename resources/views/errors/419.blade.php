@extends('layouts.app')
@section('title', 'Session expired')
@section('content')
<div class="card error-card">
    <p class="error-code">419</p>
    <h1 class="page-title">Session expired</h1>
    <p class="meta">Your session timed out. Go back, refresh the page and try again.</p>
    <a href="{{ url('/') }}" class="btn btn-primary">Back to events</a>
</div>
@endsection
