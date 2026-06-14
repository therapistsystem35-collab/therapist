@extends('errors.layout')

@section('title', '404 - Page Not Found')
@section('iconTone', 'error-card__icon-wrap--info')

@section('icon')
    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
    </svg>
@endsection

@section('code', '404')
@section('heading', 'Page Not Found')
@section('message', "The page you're looking for doesn't exist or has been moved.")

@section('actions')
    <a href="{{ url('/login') }}" class="error-btn error-btn--primary">Go to Login</a>
@endsection
