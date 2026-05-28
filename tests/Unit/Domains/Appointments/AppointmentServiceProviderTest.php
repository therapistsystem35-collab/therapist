<?php

declare(strict_types=1);

use App\Domains\Appointments\Interface\Repositories\IAppointmentRepository;
use App\Domains\Appointments\Interface\Services\IAppointmentService;
use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentService;
use App\Providers\AppointmentServiceProvider;
use Illuminate\Support\ServiceProvider;

// ─────────────────────────────────────────────────────────────────────────────
// Provider shape
// ─────────────────────────────────────────────────────────────────────────────

it('exists at the expected namespace', function () {
    expect(class_exists(AppointmentServiceProvider::class))->toBeTrue();
});

it('extends Illuminate\Support\ServiceProvider', function () {
    expect(is_subclass_of(AppointmentServiceProvider::class, ServiceProvider::class))->toBeTrue();
});

it('is registered in bootstrap/providers.php', function () {
    $providers = require base_path('bootstrap/providers.php');

    expect($providers)->toContain(AppointmentServiceProvider::class);
});

// ─────────────────────────────────────────────────────────────────────────────
// Bindings — both interfaces must be bound
// ─────────────────────────────────────────────────────────────────────────────

it('binds IAppointmentRepository in the container', function () {
    expect($this->app->bound(IAppointmentRepository::class))->toBeTrue();
});

it('binds IAppointmentService in the container', function () {
    expect($this->app->bound(IAppointmentService::class))->toBeTrue();
});

// ─────────────────────────────────────────────────────────────────────────────
// Resolution — interfaces resolve to the expected concrete classes
// ─────────────────────────────────────────────────────────────────────────────

it('resolves IAppointmentRepository to an AppointmentRepository instance', function () {
    $resolved = $this->app->make(IAppointmentRepository::class);

    expect($resolved)->toBeInstanceOf(AppointmentRepository::class)
        ->and($resolved)->toBeInstanceOf(IAppointmentRepository::class);
});

it('resolves IAppointmentService to an AppointmentService instance', function () {
    $resolved = $this->app->make(IAppointmentService::class);

    expect($resolved)->toBeInstanceOf(AppointmentService::class)
        ->and($resolved)->toBeInstanceOf(IAppointmentService::class);
});

// ─────────────────────────────────────────────────────────────────────────────
// Lifetime — bind() not singleton(), so each resolve is a fresh instance
// ─────────────────────────────────────────────────────────────────────────────

it('does not register IAppointmentRepository as a singleton', function () {
    $first  = $this->app->make(IAppointmentRepository::class);
    $second = $this->app->make(IAppointmentRepository::class);

    expect($first)->not->toBe($second);
});

it('does not register IAppointmentService as a singleton', function () {
    $first  = $this->app->make(IAppointmentService::class);
    $second = $this->app->make(IAppointmentService::class);

    expect($first)->not->toBe($second);
});

// ─────────────────────────────────────────────────────────────────────────────
// Bindings are wired via the provider — not by Laravel autowiring alone
// ─────────────────────────────────────────────────────────────────────────────
// A bare container with no providers cannot instantiate the interfaces, which
// proves the live binding must come from AppointmentServiceProvider.

it('IAppointmentRepository cannot be resolved without the provider registered', function () {
    $container = new \Illuminate\Container\Container();

    expect($container->bound(IAppointmentRepository::class))->toBeFalse();

    expect(fn () => $container->make(IAppointmentRepository::class))
        ->toThrow(\Illuminate\Contracts\Container\BindingResolutionException::class);
});

it('IAppointmentService cannot be resolved without the provider registered', function () {
    $container = new \Illuminate\Container\Container();

    expect($container->bound(IAppointmentService::class))->toBeFalse();

    expect(fn () => $container->make(IAppointmentService::class))
        ->toThrow(\Illuminate\Contracts\Container\BindingResolutionException::class);
});
