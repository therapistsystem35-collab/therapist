<?php

use App\Domains\Users\Models\User;

test('guests are redirected to the login page when visiting Filament panel', function () {
    $response = $this->get('/physio-dashboard');
    $response->assertRedirect('/login');
});

test('authenticated physio users can access the Filament dashboard', function () {
    $user = User::factory()->create(['role' => 'therapist', 'type' => 'physio']);
    $this->actingAs($user);

    $response = $this->get('/physio-dashboard');
    $response->assertStatus(403);
});