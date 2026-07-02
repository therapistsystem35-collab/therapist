@extends('errors.layout')

@section('title', '403 - Forbidden')
@section('iconTone', 'error-card__icon-wrap--forbidden')

@section('icon')
    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" />
    </svg>
@endsection

@section('code', '403')
@section('heading', 'Forbidden')
@section('message', "You don't have permission to access this resource.")

@section('actions')
    @auth
        @php($homePath = \App\Core\Auth\Responses\LoginResponse::redirectPathForUser(auth()->user()))

        @if ($homePath)
            <a href="{{ url($homePath) }}" class="error-btn error-btn--primary">Go to your dashboard</a>
        @endif

        <form method="POST" action="{{ route('logout') }}" class="error-card__form">
            @csrf
            <button type="submit" class="error-btn error-btn--secondary">Sign out</button>
        </form>
    @else
        <a href="{{ url('/login') }}" class="error-btn error-btn--primary">Go to Login</a>
    @endauth
@endsection
