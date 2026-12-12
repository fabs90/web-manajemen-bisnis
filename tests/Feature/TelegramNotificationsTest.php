<?php

use App\Jobs\SendTelegramNotificationJob;
use App\Models\User;
use App\Services\TelegramService;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('telegram.admin_chat_id', '123456789');
    Queue::fake();
    Cache::flush();
});

it('dispatches telegram notification on user registration', function () {
    $user = User::factory()->create();

    event(new Registered($user));

    Queue::assertPushed(SendTelegramNotificationJob::class, 1);
    Queue::assertPushed(SendTelegramNotificationJob::class, function (SendTelegramNotificationJob $job) use ($user) {
        return $job->chatId === '123456789'
            && str_contains($job->message, '[Registrasi User Baru]')
            && str_contains($job->message, $user->email);
    });
});

it('dispatches telegram notification on user and superadmin login', function () {
    $admin = User::factory()->create();
    $admin->role = 'superadmin';
    $admin->save();

    Queue::fake();

    event(new Login('web', $admin, false));

    Queue::assertPushed(SendTelegramNotificationJob::class, 1);
    Queue::assertPushed(SendTelegramNotificationJob::class, function (SendTelegramNotificationJob $job) use ($admin) {
        return str_contains($job->message, '[Login Superadmin]')
            && str_contains($job->message, $admin->email);
    });
});

it('dispatches telegram notification on login lockout', function () {
    $request = Request::create('/login', 'POST', ['email' => 'attacker@example.com']);

    event(new Lockout($request));

    Queue::assertPushed(SendTelegramNotificationJob::class, 1);
    Queue::assertPushed(SendTelegramNotificationJob::class, function (SendTelegramNotificationJob $job) {
        return str_contains($job->message, '[Peringatan Lockout Login]')
            && str_contains($job->message, 'attacker@example.com');
    });
});

it('dispatches telegram alert when a superadmin account is created or modified', function () {
    $admin = new User([
        'name' => 'Root Admin',
        'email' => 'root-admin@example.com',
        'password' => bcrypt('password'),
    ]);
    $admin->role = 'superadmin';
    $admin->is_verified = true;
    $admin->save();

    Queue::assertPushed(SendTelegramNotificationJob::class, function (SendTelegramNotificationJob $job) {
        return str_contains($job->message, '[ALERT: Pembuatan Akun Superadmin]')
            && str_contains($job->message, 'root-admin@example.com');
    });

    Queue::fake();

    $admin->name = 'Root Admin Updated';
    $admin->save();

    Queue::assertPushed(SendTelegramNotificationJob::class, function (SendTelegramNotificationJob $job) {
        return str_contains($job->message, '[ALERT: Perubahan Akun Superadmin]')
            && str_contains($job->message, 'root-admin@example.com');
    });
});

it('dispatches telegram notification when a user is verified or deleted', function () {
    $user = User::factory()->create();
    $user->is_verified = false;
    $user->save();

    Queue::fake();

    $user->is_verified = true;
    $user->save();

    Queue::assertPushed(SendTelegramNotificationJob::class, function (SendTelegramNotificationJob $job) use ($user) {
        return str_contains($job->message, '[Verifikasi Akun User]')
            && str_contains($job->message, $user->email);
    });

    Queue::fake();

    $user->delete();

    Queue::assertPushed(SendTelegramNotificationJob::class, function (SendTelegramNotificationJob $job) use ($user) {
        return str_contains($job->message, '[Penghapusan Akun User]')
            && str_contains($job->message, $user->email);
    });
});

it('reports server exceptions with deduplication and skips client exceptions', function () {
    $service = app(TelegramService::class);

    $service->reportException(ValidationException::withMessages(['email' => 'Invalid']));
    $service->reportException(new NotFoundHttpException('Not found'));

    Queue::assertNothingPushed();

    $exception = new RuntimeException('Database connection failed');
    $service->reportException($exception);
    $service->reportException($exception);

    Queue::assertPushed(SendTelegramNotificationJob::class, 1);
    Queue::assertPushed(SendTelegramNotificationJob::class, function (SendTelegramNotificationJob $job) {
        return str_contains($job->message, '[ERROR 500')
            && str_contains($job->message, 'Database connection failed');
    });
});

it('reports failed jobs and ignores failed telegram notification jobs', function () {
    $service = app(TelegramService::class);

    $telegramJob = Mockery::mock(Job::class);
    $telegramJob->shouldReceive('resolveName')->andReturn(SendTelegramNotificationJob::class);

    $service->reportFailedJob(new JobFailed('database', $telegramJob, new RuntimeException('Timeout')));
    Queue::assertNothingPushed();

    $otherJob = Mockery::mock(Job::class);
    $otherJob->shouldReceive('resolveName')->andReturn('App\\Jobs\\SendSuratKeluarJob');
    $otherJob->shouldReceive('getQueue')->andReturn('default');

    $service->reportFailedJob(new JobFailed('database', $otherJob, new RuntimeException('SMTP error')));

    Queue::assertPushed(SendTelegramNotificationJob::class, function (SendTelegramNotificationJob $job) {
        return str_contains($job->message, '[Queue Job Gagal]')
            && str_contains($job->message, 'SendSuratKeluarJob')
            && str_contains($job->message, 'SMTP error');
    });
});

it('dispatches daily summary via telegram:daily-summary command', function () {
    $this->artisan('telegram:daily-summary')
        ->assertSuccessful();

    Queue::assertPushed(SendTelegramNotificationJob::class, function (SendTelegramNotificationJob $job) {
        return str_contains($job->message, '[Ringkasan Harian')
            && str_contains($job->message, 'Total User:')
            && str_contains($job->message, 'Transaksi Jurnal Hari Ini:');
    });
});

it('fails telegram:daily-summary command when admin chat id is not set', function () {
    config()->set('telegram.admin_chat_id', '');

    $this->artisan('telegram:daily-summary')
        ->assertFailed();

    Queue::assertNothingPushed();
});
