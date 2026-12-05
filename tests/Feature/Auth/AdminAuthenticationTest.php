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

test('superadmin can authenticate via unified login route and access admin index', function () {
    $admin = User::factory()->create([
        'email' => 'admin@email.com',
        'role' => 'superadmin',
        'is_verified' => true,
    ]);

    $response = $this->post(route('login'), [
        'email' => $admin->email,
        'password' => 'password',
        'cf-turnstile-response' => 'valid-token',
    ]);

    $this->assertAuthenticatedAs($admin);
    $response->assertRedirect(route('superadmin.index', absolute: false));
});

test('superadmin login is restricted to configured superadmin email when set', function () {
    config(['auth.superadmin_email' => 'admin@email.com']);

    $otherAdmin = User::factory()->create([
        'email' => 'other-admin@email.com',
        'role' => 'superadmin',
        'is_verified' => true,
    ]);

    $response = $this->post(route('login'), [
        'email' => $otherAdmin->email,
        'password' => 'password',
        'cf-turnstile-response' => 'valid-token',
    ]);

    $this->assertGuest();
    $response->assertSessionHasErrors([
        'email' => 'Akun Anda tidak memiliki hak akses sebagai admin.',
    ]);
});

test('non-superadmin cannot access superadmin dashboard', function () {
    $user = User::factory()->create([
        'role' => 'ukm',
        'is_verified' => true,
    ]);

    $response = $this->actingAs($user)->get(route('superadmin.index'));

    $response->assertForbidden();
    $this->assertGuest();
});

test('superadmin can logout and is redirected to unified login', function () {
    $admin = User::factory()->create([
        'role' => 'superadmin',
        'is_verified' => true,
    ]);

    $response = $this->actingAs($admin)->post(route('superadmin.logout'));

    $this->assertGuest();
    $response->assertRedirect(route('login'));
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
