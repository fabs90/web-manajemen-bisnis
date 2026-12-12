<?php

use App\Http\Controllers\Auth\RegisteredUserController;
use App\Jobs\SendTelegramNotificationJob;
use App\Mail\AlreadyRegisteredMail;
use App\Mail\MailSend;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;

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

test('new users can register and receive generic email notice', function () {
    Mail::fake();

    $response = $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'role' => 'ukm',
        'password' => 'password',
        'password_confirmation' => 'password',
        'cf-turnstile-response' => 'valid-token',
    ]);

    $this->assertGuest();
    $response->assertRedirect(route('login'));
    $response->assertSessionHas('status', RegisteredUserController::REGISTRATION_SUBMITTED_MESSAGE);

    $user = User::query()->where('email', 'test@example.com')->first();
    expect($user)->not->toBeNull();
    expect($user->role)->toBe('ukm');

    Mail::assertSent(MailSend::class, function (MailSend $mail) use ($user): bool {
        return strlen((string) $mail->otp) === 6
            && ctype_digit((string) $mail->otp)
            && hash_equals($user->otp, hash('sha256', (string) $mail->otp))
            && is_string($mail->verificationUrl)
            && str_contains($mail->verificationUrl, "/account-verification/verify/{$user->id}/".sha1($user->email))
            && str_contains($mail->verificationUrl, 'signature=');
    });
    Mail::assertNotSent(AlreadyRegisteredMail::class);
});

test('existing email registration returns identical response and sends reset password notice', function () {
    Mail::fake();

    $existingUser = User::factory()->create([
        'name' => 'Original Owner',
        'email' => 'existing@example.com',
        'password' => Hash::make('original-secret'),
        'role' => 'ukm',
    ]);

    $newEmailResponse = $this->post('/register', [
        'name' => 'New User',
        'email' => 'brandnew@example.com',
        'role' => 'ukm',
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
        'cf-turnstile-response' => 'valid-token',
    ]);

    $existingEmailResponse = $this->post('/register', [
        'name' => 'Attacker Attempt',
        'email' => 'existing@example.com',
        'role' => 'nelayan',
        'password' => 'attacker-password-123',
        'password_confirmation' => 'attacker-password-123',
        'cf-turnstile-response' => 'valid-token',
    ]);

    $this->assertGuest();
    expect($existingEmailResponse->getStatusCode())->toBe($newEmailResponse->getStatusCode());
    expect($existingEmailResponse->headers->get('Location'))->toBe($newEmailResponse->headers->get('Location'));
    expect(strlen($existingEmailResponse->getContent()))->toBe(strlen($newEmailResponse->getContent()));
    expect($existingEmailResponse->getContent())->toBe($newEmailResponse->getContent());

    $existingEmailResponse->assertRedirect(route('login'));
    $existingEmailResponse->assertSessionHas('status', RegisteredUserController::REGISTRATION_SUBMITTED_MESSAGE);
    $existingEmailResponse->assertSessionHasNoErrors();

    expect(User::query()->where('email', 'existing@example.com')->count())->toBe(1);
    $existingUser->refresh();
    expect($existingUser->name)->toBe('Original Owner');
    expect(Hash::check('original-secret', $existingUser->password))->toBeTrue();

    Mail::assertSent(AlreadyRegisteredMail::class, function (AlreadyRegisteredMail $mail) use ($existingUser): bool {
        return $mail->hasTo($existingUser->email)
            && $mail->name === $existingUser->name
            && str_contains($mail->resetUrl, '/reset-password/')
            && str_contains($mail->resetUrl, urlencode($existingUser->email));
    });

    Mail::assertNotSent(MailSend::class, function (MailSend $mail) use ($existingUser): bool {
        return $mail->hasTo($existingUser->email);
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
    $response = $this->post('/register', [
        'name' => '',
        'email' => 'not-an-email',
        'role' => '',
        'password' => 'pass1',
        'password_confirmation' => 'pass2',
        'cf-turnstile-response' => '',
    ]);

    $response->assertSessionHasErrors([
        'name' => 'Nama UMKM/perusahaan wajib diisi.',
        'email' => 'Format alamat email tidak valid.',
        'role' => 'Silakan pilih jenis akun.',
        'password' => 'Konfirmasi kata sandi tidak cocok.',
        'cf-turnstile-response' => 'Anti-bot verification wajib diisi.',
    ]);
});

test('registration is rate limited per IP and notifies telegram after 5 attempts', function () {
    Queue::fake();
    config()->set('telegram.admin_chat_id', '123456789');

    $ip = '203.0.113.10';
    RateLimiter::clear(md5('register'.$ip));

    Log::shouldReceive('warning')
        ->once()
        ->with('Registration rate limit exceeded', Mockery::on(function (array $context) use ($ip): bool {
            return $context['ip'] === $ip && $context['email'] === 'spam6@example.com';
        }));

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post('/register', [
                'name' => '',
                'email' => "spam{$attempt}@example.com",
                'role' => 'ukm',
                'password' => 'password',
                'password_confirmation' => 'password',
                'cf-turnstile-response' => 'valid-token',
            ])
            ->assertSessionHasErrors('name');
    }

    $throttledResponse = $this->withServerVariables(['REMOTE_ADDR' => $ip])
        ->from('/register')
        ->post('/register', [
            'name' => 'Spammer 6',
            'email' => 'spam6@example.com',
            'role' => 'ukm',
            'password' => 'password',
            'password_confirmation' => 'password',
            'cf-turnstile-response' => 'valid-token',
        ]);

    $throttledResponse
        ->assertRedirect('/register')
        ->assertSessionHas('error', 'Terlalu banyak percobaan pendaftaran. Silakan coba lagi nanti.');

    Queue::assertPushed(SendTelegramNotificationJob::class, function (SendTelegramNotificationJob $job) use ($ip): bool {
        return str_contains($job->message, '[Rate Limit Register]')
            && str_contains($job->message, $ip)
            && str_contains($job->message, 'spam6@example.com');
    });

    $otherIpResponse = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.11'])
        ->post('/register', [
            'name' => '',
            'email' => 'other@example.com',
            'role' => 'ukm',
            'password' => 'password',
            'password_confirmation' => 'password',
            'cf-turnstile-response' => 'valid-token',
        ]);

    $otherIpResponse
        ->assertSessionHasErrors('name')
        ->assertSessionMissing('error');
});
