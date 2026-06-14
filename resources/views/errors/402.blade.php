@extends('errors.layout')

@section('title', '402 - Payment Required')
@section('iconTone', 'error-card__icon-wrap--warning')

@section('icon')
    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
    </svg>
@endsection

@section('code', '402')
@section('heading', 'Payment Required')
@section('message', 'This resource requires payment or subscription to access.')

@section('actions')
    <a href="{{ url('/login') }}" class="error-btn error-btn--primary">Go to Login</a>
@endsection
