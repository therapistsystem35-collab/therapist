@extends('errors.layout')

@section('title', '419 - Page Expired')
@section('iconTone', 'error-card__icon-wrap--warning')

@section('icon')
    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
    </svg>
@endsection

@section('code', '419')
@section('heading', 'Page Expired')
@section('message', 'Your session has expired. Please refresh the page and try again.')

@section('actions')
    <button type="button" onclick="window.location.reload()" class="error-btn error-btn--primary">Refresh Page</button>
    <a href="{{ url('/login') }}" class="error-btn error-btn--secondary">Go to Login</a>
@endsection
