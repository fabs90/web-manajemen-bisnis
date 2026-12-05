<?php

use App\Mail\MailSend;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Http::fake([
        'challenges.cloudflare.com/*' => Http::response(['success' => true]),
    ]);
});

test('registration screen can be rendered without superadmin role option', function () {
    $response = $this->get('/register');

    $response->assertSuccessful();
    $response->assertDontSee('value="superadmin"', false);
});

test('new users can register', function () {
    Mail::fake();

    $response = $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'role' => 'ukm',
        'password' => 'password',
        'password_confirmation' => 'password',
        'cf-turnstile-response' => 'valid-token',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('account-verification.show', absolute: false));

    $user = User::query()->where('email', 'test@example.com')->first();
    expect($user)->not->toBeNull();
    expect($user->role)->toBe('ukm');

    Mail::assertSent(MailSend::class, function ($mail) use ($user) {
        return strlen((string) $mail->otp) === 6
            && ctype_digit((string) $mail->otp)
            && hash_equals($user->otp, hash('sha256', (string) $mail->otp));
    });
});

test('superadmin role cannot be registered', function () {
    Mail::fake();

    $response = $this->post('/register', [
        'name' => 'Fake Superadmin',
        'email' => 'fakeadmin@example.com',
        'role' => 'superadmin',
        'password' => 'password',
        'password_confirmation' => 'password',
        'cf-turnstile-response' => 'valid-token',
    ]);

    $this->assertGuest();
    $response->assertSessionHasErrors([
        'role' => 'Jenis akun yang dipilih tidak valid.',
    ]);
    $this->assertDatabaseMissing('users', [
        'email' => 'fakeadmin@example.com',
    ]);
});

test('registration fails with human friendly errors when input is invalid', function () {
    User::factory()->create(['email' => 'existing@example.com']);

    $response = $this->post('/register', [
        'name' => '',
        'email' => 'existing@example.com',
        'role' => '',
        'password' => 'pass1',
        'password_confirmation' => 'pass2',
        'cf-turnstile-response' => '',
    ]);

    $response->assertSessionHasErrors([
        'name' => 'Nama UMKM/perusahaan wajib diisi.',
        'email' => 'Alamat email ini sudah terdaftar. Silakan gunakan email lain atau masuk ke akun Anda.',
        'role' => 'Silakan pilih jenis akun.',
        'password' => 'Konfirmasi kata sandi tidak cocok.',
        'cf-turnstile-response' => 'Anti-bot verification wajib diisi.',
    ]);
});
