@extends('errors.layout')

@section('title', '429 - Too Many Requests')
@section('iconTone', 'error-card__icon-wrap--muted')

@section('icon')
    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
    </svg>
@endsection

@section('code', '429')
@section('heading', 'Too Many Requests')
@section('message', "You've made too many requests. Please wait a moment before trying again.")

@section('actions')
    <button type="button" onclick="setTimeout(() => window.location.reload(), 5000)" class="error-btn error-btn--primary">Wait and Retry</button>
    <a href="{{ url('/login') }}" class="error-btn error-btn--secondary">Return to Login</a>
@endsection
