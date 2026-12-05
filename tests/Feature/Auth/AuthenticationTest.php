<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::fake([
        'challenges.cloudflare.com/*' => Http::response(['success' => true]),
    ]);
});

test('login screen can be rendered', function () {
    $response = $this->get('/login');

    $response->assertSuccessful();
});

test('users can authenticate using the login screen', function () {
    $user = User::factory()->create([
        'role' => 'ukm',
        'is_verified' => true,
    ]);

    $response = $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
        'role' => 'ukm',
        'cf-turnstile-response' => 'valid-token',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
});

test('superadmin cannot authenticate via regular user login screen', function () {
    $admin = User::factory()->create([
        'role' => 'superadmin',
        'is_verified' => true,
    ]);

    $response = $this->post('/login', [
        'email' => $admin->email,
        'password' => 'password',
        'role' => 'ukm',
        'cf-turnstile-response' => 'valid-token',
    ]);

    $this->assertGuest();
    $response->assertSessionHasErrors([
        'email' => 'Akun admin harus masuk melalui halaman login admin.',
    ]);
});

test('users cannot authenticate with mismatched role', function () {
    $user = User::factory()->create([
        'role' => 'ukm',
        'is_verified' => true,
    ]);

    $response = $this->post('/login', [
        'email' => $user->email,
        'password' => 'password',
        'role' => 'nelayan',
        'cf-turnstile-response' => 'valid-token',
    ]);

    $this->assertGuest();
    $response->assertSessionHasErrors([
        'role' => 'Jenis akun yang dipilih tidak sesuai dengan akun Anda.',
    ]);
});

test('users can not authenticate with invalid password and receives human friendly error', function () {
    $user = User::factory()->create([
        'role' => 'ukm',
    ]);

    $response = $this->post('/login', [
        'email' => $user->email,
        'password' => 'wrong-password',
        'role' => 'ukm',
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
        'role' => '',
        'cf-turnstile-response' => '',
    ]);

    $response->assertSessionHasErrors([
        'email' => 'Alamat email wajib diisi.',
        'password' => 'Kata sandi wajib diisi.',
        'role' => 'Silakan pilih jenis akun terlebih dahulu.',
        'cf-turnstile-response' => 'Anti-bot verification wajib diisi.',
    ]);
});

test('users can logout', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/logout');

    $this->assertGuest();
    $response->assertRedirect('/');
});
