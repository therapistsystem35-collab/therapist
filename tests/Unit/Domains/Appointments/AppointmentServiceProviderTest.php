<?php

declare(strict_types=1);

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
// Concrete auto-wiring (no 1:1 interface bindings after Phase 3–4)
// ─────────────────────────────────────────────────────────────────────────────

it('resolves AppointmentRepository via container auto-wiring', function () {
    $resolved = $this->app->make(AppointmentRepository::class);

    expect($resolved)->toBeInstanceOf(AppointmentRepository::class);
});

it('resolves AppointmentService via container auto-wiring', function () {
    $resolved = $this->app->make(AppointmentService::class);

    expect($resolved)->toBeInstanceOf(AppointmentService::class);
});

it('does not register AppointmentRepository as a singleton', function () {
    $first = $this->app->make(AppointmentRepository::class);
    $second = $this->app->make(AppointmentRepository::class);

    expect($first)->not->toBe($second);
});

it('does not register AppointmentService as a singleton', function () {
    $first = $this->app->make(AppointmentService::class);
    $second = $this->app->make(AppointmentService::class);

    expect($first)->not->toBe($second);
});
