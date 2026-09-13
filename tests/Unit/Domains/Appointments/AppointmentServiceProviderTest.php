<?php

declare(strict_types=1);

use App\Domains\Appointments\Repositories\AppointmentRepository;
use App\Domains\Appointments\Services\AppointmentService;

// Concrete auto-wiring (empty AppointmentServiceProvider removed)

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
