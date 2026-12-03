@extends('layouts.app')
@section('title', 'Too many requests')
@section('content')
<div class="card error-card">
    <p class="error-code">429</p>
    <h1 class="page-title">Too many requests</h1>
    <p class="meta">Slow down for a moment and try again.</p>
    <a href="{{ url('/') }}" class="btn btn-primary">Back to events</a>
</div>
@endsection
