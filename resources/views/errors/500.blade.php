@extends('layouts.app')
@section('title', 'Something went wrong')
@section('content')
<div class="card error-card">
    <p class="error-code">500</p>
    <h1 class="page-title">Something went wrong</h1>
    <p class="meta">The error was logged. Try again in a moment.</p>
    <a href="{{ url('/') }}" class="btn btn-primary">Back to events</a>
</div>
@endsection
