<?php

declare(strict_types=1);

use App\Domains\Therapists\Models\TherapistProfile;
use App\Domains\Users\Models\User;

describe('Phone number login', function (): void {
    it('patient can log in using their phone number', function (): void {
        $patient = User::factory()->patient()->create([
            'phone' => '+96171234567',
            'email' => null,
            'password' => bcrypt('password'),
            'is_active' => true,
            'account_claimed_at' => now(),
        ]);

        $response = $this->post('/login', withTurnstile([
            'email' => '+96171234567',
            'password' => 'password',
        ]));

        $response->assertRedirect('/patient-dashboard');
    });

    it('patient can log in with spaces and dashes in phone number', function (): void {
        $patient = User::factory()->patient()->create([
            'phone' => '+96171234567',
            'email' => null,
            'password' => bcrypt('password'),
            'is_active' => true,
            'account_claimed_at' => now(),
        ]);

        $response = $this->post('/login', withTurnstile([
            'email' => '+961 71 234 567',
            'password' => 'password',
        ]));

        $response->assertRedirect('/patient-dashboard');
    });

    it('patient can log in with a legacy 7-digit local input when the stored phone has the corrected leading zero', function (): void {
        User::factory()->patient()->create([
            'phone' => '03123456',
            'email' => null,
            'password' => bcrypt('password'),
            'is_active' => true,
            'account_claimed_at' => now(),
        ]);

        $response = $this->post('/login', withTurnstile([
            'email' => '3123456',
            'password' => 'password',
        ]));

        $response->assertRedirect('/patient-dashboard');
    });

    it('patient can still log in using their email address', function (): void {
        $patient = User::factory()->patient()->create([
            'email' => 'patient@theralink.test',
            'password' => bcrypt('password'),
            'is_active' => true,
            'account_claimed_at' => now(),
        ]);

        $response = $this->post('/login', withTurnstile([
            'email' => 'patient@theralink.test',
            'password' => 'password',
        ]));

        $response->assertRedirect('/patient-dashboard');
    });

    it('therapist can still log in using email', function (): void {
        $therapist = User::factory()->therapist()->create([
            'email' => 'therapist@theralink.test',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        TherapistProfile::factory()
            ->physicalTherapist()
            ->create(['user_id' => $therapist->id]);

        $response = $this->post('/login', withTurnstile([
            'email' => 'therapist@theralink.test',
            'password' => 'password',
        ]));

        $response->assertRedirect('/physio-dashboard');
    });

    it('admin can still log in using email', function (): void {
        $admin = User::factory()->admin()->create([
            'email' => 'admin@theralink.test',
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $response = $this->post('/login', withTurnstile([
            'email' => 'admin@theralink.test',
            'password' => 'password',
        ]));

        $response->assertRedirect('/admin-dashboard');
    });

    it('wrong phone number returns auth failure and leaves user as guest', function (): void {
        User::factory()->patient()->create([
            'phone' => '+96171234567',
            'email' => null,
            'password' => bcrypt('password'),
            'is_active' => true,
        ]);

        $this->post('/login', withTurnstile([
            'email' => '+96179999999',
            'password' => 'password',
        ]));

        $this->assertGuest();
    });

    it('correct phone but wrong password fails and leaves user as guest', function (): void {
        User::factory()->patient()->create([
            'phone' => '+96171234567',
            'email' => null,
            'password' => bcrypt('correct-password'),
            'is_active' => true,
        ]);

        $this->post('/login', withTurnstile([
            'email' => '+96171234567',
            'password' => 'wrong-password',
        ]));

        $this->assertGuest();
    });
});
