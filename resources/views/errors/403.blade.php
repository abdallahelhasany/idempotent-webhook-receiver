@extends('layouts.app')
@section('title', 'Not allowed')
@section('content')
<div class="card error-card">
    <p class="error-code">403</p>
    <h1 class="page-title">Not allowed</h1>
    <p class="meta">Your account does not have permission to do that.</p>
    <a href="{{ url('/') }}" class="btn btn-primary">Back to events</a>
</div>
@endsection
