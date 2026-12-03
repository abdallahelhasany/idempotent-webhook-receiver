@extends('layouts.app')
@section('title', 'Back shortly')
@section('content')
<div class="card error-card">
    <p class="error-code">503</p>
    <h1 class="page-title">Back shortly</h1>
    <p class="meta">The service is briefly unavailable.</p>
    <a href="{{ url('/') }}" class="btn btn-primary">Back to events</a>
</div>
@endsection
