@extends('errors.layout')

@section('title', '401 - Unauthorized')
@section('iconTone', 'error-card__icon-wrap--danger')

@section('icon')
    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
    </svg>
@endsection

@section('code', '401')
@section('heading', 'Unauthorized')
@section('message', 'You need to be authenticated to access this resource.')

@section('actions')
    <a href="{{ url('/login') }}" class="error-btn error-btn--primary">Go to Login</a>
@endsection
