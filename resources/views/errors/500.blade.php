@extends('errors.layout')

@section('title', '500 - Server Error')
@section('iconTone', 'error-card__icon-wrap--danger')

@section('icon')
    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
    </svg>
@endsection

@section('code', '500')
@section('heading', 'Server Error')
@section('message', "Something went wrong on our end. We're working to fix it. Please try again later.")

@section('actions')
    @auth
        <form method="POST" action="{{ route('logout') }}" class="error-card__form">
            @csrf
            <button type="submit" class="error-btn error-btn--primary">Go Back to Login</button>
        </form>
    @else
        <a href="{{ url('/login') }}" class="error-btn error-btn--primary">Go Back to Login</a>
    @endauth

    <a href="{{ request()->fullUrlWithQuery(['retry' => time()]) }}" class="error-btn error-btn--secondary">Try Again</a>
@endsection
