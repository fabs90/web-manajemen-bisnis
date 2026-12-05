<?php

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::fake([
        'challenges.cloudflare.com/*' => Http::response(['success' => true]),
    ]);
});

test('admin login screen can be rendered on dedicated route', function () {
    $response = $this->get(route('admin.login'));

    $response->assertSuccessful();
    $response->assertSee('Masuk ke Admin');
});

test('superadmin login screen alias can still be rendered', function () {
    $response = $this->get(route('superadmin.login'));

    $response->assertSuccessful();
});

test('superadmin can authenticate via admin login route and access admin index', function () {
    $admin = User::factory()->create([
        'role' => 'superadmin',
    ]);

    $response = $this->post(route('admin.login.store'), [
        'email' => $admin->email,
        'password' => 'password',
        'cf-turnstile-response' => 'valid-token',
    ]);

    $this->assertAuthenticatedAs($admin);
    $response->assertRedirect(route('superadmin.index', absolute: false));
});

test('non-superadmin cannot login via admin login screen and gets human friendly error', function () {
    $user = User::factory()->create([
        'role' => 'ukm',
    ]);

    $response = $this->post(route('admin.login.store'), [
        'email' => $user->email,
        'password' => 'password',
        'cf-turnstile-response' => 'valid-token',
    ]);

    $this->assertGuest();
    $response->assertSessionHasErrors([
        'email' => 'Akun Anda tidak memiliki hak akses sebagai admin.',
    ]);
});

test('admin login with invalid credentials returns human friendly error', function () {
    $response = $this->post(route('admin.login.store'), [
        'email' => 'unknown@example.com',
        'password' => 'wrong-pass',
        'cf-turnstile-response' => 'valid-token',
    ]);

    $this->assertGuest();
    $response->assertSessionHasErrors([
        'email' => 'Email atau kata sandi yang Anda masukkan salah.',
    ]);
});

test('admin login with missing inputs returns human friendly validation errors', function () {
    $response = $this->post(route('admin.login.store'), [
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

test('superadmin can logout via admin logout route', function () {
    $admin = User::factory()->create([
        'role' => 'superadmin',
    ]);

    $response = $this->actingAs($admin)->post(route('admin.logout'));

    $this->assertGuest();
    $response->assertRedirect(route('admin.login'));
});

test('admin user seeder creates a verified superadmin idempotently', function () {
    $this->seed(AdminUserSeeder::class);
    $this->seed(AdminUserSeeder::class);

    $admins = User::query()->where('email', 'admin@email.com')->get();

    expect($admins)->toHaveCount(1);
    expect($admins->first()->role)->toBe('superadmin');
    expect((bool) $admins->first()->is_verified)->toBeTrue();
    expect(Hash::check('admin!', $admins->first()->password))->toBeTrue();
});

test('regular user cannot be promoted to superadmin via user management', function () {
    $admin = User::factory()->create([
        'email' => 'superadmin@example.com',
        'role' => 'superadmin',
    ]);

    $regularUser = User::factory()->create([
        'email' => 'ukm@example.com',
        'role' => 'ukm',
    ]);

    $response = $this->actingAs($admin)->put(route('superadmin.user-management.update', $regularUser->id), [
        'name' => $regularUser->name,
        'email' => $regularUser->email,
        'role' => 'superadmin',
        'is_verified' => 1,
    ]);

    $response->assertSessionHasErrors([
        'role' => 'Role yang dipilih tidak valid. Akun superadmin hanya dapat dibuat melalui seeder.',
    ]);

    expect($regularUser->fresh()->role)->toBe('ukm');
});
