<?php

use App\Http\Controllers\UserVerificationController;
use App\Mail\MailSend;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

test('account verification screen can be rendered', function () {
    $user = User::factory()->create([
        'is_verified' => false,
        'otp' => hash('sha256', '123456'),
        'otp_expires_at' => Carbon::now('Asia/Makassar')->addMinutes(30),
    ]);

    $response = $this->actingAs($user)->get(route('account-verification.show'));

    $response->assertStatus(200);
});

test('account can be verified with valid OTP', function () {
    $user = User::factory()->create([
        'is_verified' => false,
        'otp' => hash('sha256', '123456'),
        'otp_expires_at' => Carbon::now('Asia/Makassar')->addMinutes(30),
    ]);

    $response = $this->actingAs($user)->post(route('account-verification.store'), [
        'otp' => ['1', '2', '3', '4', '5', '6'],
    ]);

    expect($user->fresh()->is_verified)->toBeTruthy();
    $response->assertRedirect(route('dashboard.getStarted'));
});

test('account verification returns human friendly error with invalid OTP', function () {
    $user = User::factory()->create([
        'is_verified' => false,
        'otp' => hash('sha256', '123456'),
        'otp_expires_at' => Carbon::now('Asia/Makassar')->addMinutes(30),
    ]);

    $response = $this->actingAs($user)->post(route('account-verification.store'), [
        'otp' => ['6', '5', '4', '3', '2', '1'],
    ]);

    $response->assertSessionHasErrors([
        'otp' => 'Kode OTP yang Anda masukkan salah atau telah kedaluwarsa. Silakan periksa kembali email Anda.',
    ]);
});

test('user can request resend OTP', function () {
    Mail::fake();

    $user = User::factory()->create([
        'is_verified' => false,
        'otp' => hash('sha256', '123456'),
        'otp_expires_at' => Carbon::now('Asia/Makassar')->addMinutes(30),
    ]);

    $response = $this->actingAs($user)->post(route('account-verification.resend'));

    $response->assertRedirect(route('account-verification.show'));
    $response->assertSessionHas('status', 'Kode OTP baru telah berhasil dikirim ke email Anda.');

    Mail::assertSent(MailSend::class, function ($mail) use ($user) {
        return strlen($mail->otp) === 6
            && ctype_digit((string) $mail->otp)
            && hash_equals($user->fresh()->otp, hash('sha256', (string) $mail->otp))
            && is_string($mail->verificationUrl)
            && str_contains($mail->verificationUrl, "/account-verification/verify/{$user->id}/".sha1($user->email));
    });
});

test('guest can open account verification screen via valid signed link', function () {
    $user = User::factory()->create([
        'is_verified' => false,
        'otp' => hash('sha256', '123456'),
        'otp_expires_at' => Carbon::now('Asia/Makassar')->addMinutes(30),
    ]);

    $signedUrl = UserVerificationController::verificationLinkFor($user);

    $response = $this->get($signedUrl);

    $response->assertSuccessful();
    $response->assertSee($user->email);
    $response->assertDontSee('Ubah Email');
});

test('guest cannot open account verification screen with invalid signature or mismatched hash', function () {
    $user = User::factory()->create([
        'is_verified' => false,
        'otp' => hash('sha256', '123456'),
        'otp_expires_at' => Carbon::now('Asia/Makassar')->addMinutes(30),
    ]);

    $this->get(route('account-verification.link.show', [
        'user' => $user->id,
        'hash' => sha1($user->email),
    ]))->assertForbidden();

    $wrongHashSignedUrl = URL::temporarySignedRoute(
        'account-verification.link.show',
        now()->addMinutes(30),
        ['user' => $user->id, 'hash' => sha1('wrong@example.com')],
    );

    $this->get($wrongHashSignedUrl)->assertForbidden();
});

test('guest can verify account with valid OTP via signed link', function () {
    $user = User::factory()->create([
        'is_verified' => false,
        'otp' => hash('sha256', '123456'),
        'otp_expires_at' => Carbon::now('Asia/Makassar')->addMinutes(30),
    ]);

    $postUrl = URL::temporarySignedRoute(
        'account-verification.link.store',
        now()->addMinutes(30),
        ['user' => $user->id, 'hash' => sha1($user->email)],
    );

    $response = $this->post($postUrl, [
        'otp' => ['1', '2', '3', '4', '5', '6'],
    ]);

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->is_verified)->toBeTruthy();
    expect($user->fresh()->otp)->toBeNull();
    $response->assertRedirect(route('dashboard.getStarted'));
});

test('guest gets error with invalid OTP via signed link and stays guest', function () {
    $user = User::factory()->create([
        'is_verified' => false,
        'otp' => hash('sha256', '123456'),
        'otp_expires_at' => Carbon::now('Asia/Makassar')->addMinutes(30),
    ]);

    $postUrl = URL::temporarySignedRoute(
        'account-verification.link.store',
        now()->addMinutes(30),
        ['user' => $user->id, 'hash' => sha1($user->email)],
    );

    $response = $this->post($postUrl, [
        'otp' => ['9', '9', '9', '9', '9', '9'],
    ]);

    $this->assertGuest();
    expect($user->fresh()->is_verified)->toBeFalsy();
    $response->assertSessionHasErrors('otp');
});

test('guest can resend OTP via signed link', function () {
    Mail::fake();

    $user = User::factory()->create([
        'is_verified' => false,
        'otp' => hash('sha256', '123456'),
        'otp_expires_at' => Carbon::now('Asia/Makassar')->addMinutes(30),
    ]);

    $resendUrl = URL::temporarySignedRoute(
        'account-verification.link.resend',
        now()->addMinutes(30),
        ['user' => $user->id, 'hash' => sha1($user->email)],
    );

    $response = $this->post($resendUrl);

    $response->assertRedirect();
    $response->assertSessionHas('status', 'Kode OTP baru telah berhasil dikirim ke email Anda.');

    Mail::assertSent(MailSend::class, function (MailSend $mail) use ($user): bool {
        return strlen($mail->otp) === 6
            && ctype_digit($mail->otp)
            && hash_equals($user->fresh()->otp, hash('sha256', $mail->otp))
            && is_string($mail->verificationUrl)
            && str_contains($mail->verificationUrl, 'signature=');
    });
});

test('already verified user opening signed link is redirected to login', function () {
    $user = User::factory()->create([
        'is_verified' => true,
    ]);

    $signedUrl = UserVerificationController::verificationLinkFor($user);

    $this->get($signedUrl)
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', 'Akun Anda sudah terverifikasi. Silakan login.');
});
