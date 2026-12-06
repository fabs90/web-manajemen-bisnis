<?php

namespace App\Listeners;

use App\Services\TelegramService;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;
use Illuminate\Events\Dispatcher;

class SendTelegramAuthNotification
{
    public function __construct(public TelegramService $telegramService) {}

    public function handleRegistered(Registered $event): void
    {
        $user = $event->user;
        $ip = request()?->ip() ?? 'CLI';
        $time = now()->format('d M Y H:i:s');

        $message = "<b>[Registrasi User Baru]</b>\n"
            .'Nama: '.e((string) $user->name)."\n"
            .'Email: '.e((string) $user->email)."\n"
            .'Role: '.e((string) ($user->role ?? '-'))."\n"
            ."IP: <code>{$ip}</code>\n"
            ."Waktu: {$time}";

        $this->telegramService->notifyAdmin($message);
    }

    public function handleLogin(Login $event): void
    {
        $user = $event->user;
        $ip = request()?->ip() ?? 'CLI';
        $time = now()->format('d M Y H:i:s');
        $isAdmin = ($user->role ?? null) === 'superadmin';
        $title = $isAdmin ? '[Login Superadmin]' : '[Login User]';

        $message = "<b>{$title}</b>\n"
            .'Nama: '.e((string) $user->name)."\n"
            .'Email: '.e((string) $user->email)."\n"
            .'Role: '.e((string) ($user->role ?? '-'))."\n"
            ."IP: <code>{$ip}</code>\n"
            ."Waktu: {$time}";

        $this->telegramService->notifyAdmin($message);
    }

    public function handleLockout(Lockout $event): void
    {
        $email = (string) $event->request->input('email', '-');
        $ip = $event->request->ip() ?? '-';
        $time = now()->format('d M Y H:i:s');

        $message = "<b>[Peringatan Lockout Login]</b>\n"
            .'Email: '.e($email)."\n"
            ."IP: <code>{$ip}</code>\n"
            ."Keterangan: Terlalu banyak percobaan login gagal.\n"
            ."Waktu: {$time}";

        $this->telegramService->notifyAdmin($message);
    }

    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Registered::class => 'handleRegistered',
            Login::class => 'handleLogin',
            Lockout::class => 'handleLockout',
        ];
    }
}
