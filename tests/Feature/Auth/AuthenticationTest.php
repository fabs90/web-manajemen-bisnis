<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::fake([
        'challenges.cloudflare.com/*' => Http::response(['success' => true]),
    ]);
});

test('login screen can be rendered without role dropdown', function () {
    $response = $this->get('/login');

    $response->assertSuccessful();
    $response->assertDontSee('name="role"', false);
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create([
        'role' => 'ukm',
        'is_verified' => true,
    ]);

    $response = $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
        'cf-turnstile-response' => 'valid-token',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('users can not authenticate with invalid password and receives human friendly error', function () {
    $user = User::factory()->create([
        'role' => 'ukm',
    ]);

    $response = $this->post('/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
        'cf-turnstile-response' => 'valid-token',
    ]);

    $this->assertGuest();
    $response->assertSessionHasErrors([
        'email' => 'Email atau kata sandi yang Anda masukkan salah. Silakan periksa kembali.',
    ]);
});

test('users see human friendly validation error when required fields are missing', function () {
    $response = $this->post('/login', [
        'email' => '',
        'password' => '',
        'cf-turnstile-response' => '',
    ]);

    $response->assertSessionHasErrors([
        'email' => 'Alamat email wajib diisi.',
        'password' => 'Kata sandi wajib diisi.',
        'cf-turnstile-response' => 'Anti-bot verification wajib diisi.',
    ]);
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/logout');

    $this->assertGuest();
    $response->assertRedirect('/');
});
