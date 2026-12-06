<?php

namespace App\Observers;

use App\Models\User;
use App\Services\TelegramService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class UserObserver
{
    public function __construct(public TelegramService $telegramService) {}

    public function created(User $user): void
    {
        if ($user->role !== 'superadmin') {
            return;
        }

        $context = $this->buildAuditContext($user, 'created');

        Log::warning('Pembuatan akun administratif (superadmin) terdeteksi.', $context);

        $message = "<b>[ALERT: Pembuatan Akun Superadmin]</b>\n"
            .'Nama: '.e($user->name)."\n"
            .'Email: '.e($user->email)."\n"
            .'Jalur: '.e($context['source'])."\n"
            .'Aktor: '.e($context['actor'])."\n"
            ."IP: <code>{$context['ip']}</code>\n"
            ."Waktu: {$context['timestamp']}";

        $this->telegramService->notifyAdmin($message);
    }

    public function updated(User $user): void
    {
        $wasSuperadmin = $user->getOriginal('role') === 'superadmin';
        $isSuperadmin = $user->role === 'superadmin';
        $sensitiveChanges = array_keys($user->getChanges());

        if ($wasSuperadmin || $isSuperadmin) {
            $context = $this->buildAuditContext($user, 'updated', $sensitiveChanges);

            Log::warning('Perubahan akun administratif (superadmin) terdeteksi.', $context);

            $message = "<b>[ALERT: Perubahan Akun Superadmin]</b>\n"
                .'Nama: '.e($user->name)."\n"
                .'Email: '.e($user->email)."\n"
                .'Role: '.e((string) $user->getOriginal('role')).' -> '.e((string) $user->role)."\n"
                .'Field diubah: '.e(implode(', ', $sensitiveChanges))."\n"
                .'Jalur: '.e($context['source'])."\n"
                .'Aktor: '.e($context['actor'])."\n"
                ."IP: <code>{$context['ip']}</code>\n"
                ."Waktu: {$context['timestamp']}";

            $this->telegramService->notifyAdmin($message);

            return;
        }

        if ($user->wasChanged('is_verified') && (bool) $user->is_verified === true) {
            $context = $this->buildAuditContext($user, 'verified');

            $message = "<b>[Verifikasi Akun User]</b>\n"
                .'Nama: '.e($user->name)."\n"
                .'Email: '.e($user->email)."\n"
                .'Role: '.e((string) $user->role)."\n"
                .'Diverifikasi oleh: '.e($context['actor'])."\n"
                ."IP: <code>{$context['ip']}</code>\n"
                ."Waktu: {$context['timestamp']}";

            $this->telegramService->notifyAdmin($message);
        }
    }

    public function deleted(User $user): void
    {
        $context = $this->buildAuditContext($user, 'deleted');

        if ($user->role === 'superadmin') {
            Log::warning('Penghapusan akun administratif (superadmin) terdeteksi.', $context);
        }

        $title = $user->role === 'superadmin'
            ? '[ALERT: Penghapusan Akun Superadmin]'
            : '[Penghapusan Akun User]';

        $message = "<b>{$title}</b>\n"
            .'Nama: '.e($user->name)."\n"
            .'Email: '.e($user->email)."\n"
            .'Role: '.e((string) $user->role)."\n"
            .'Dihapus oleh: '.e($context['actor'])."\n"
            ."IP: <code>{$context['ip']}</code>\n"
            ."Waktu: {$context['timestamp']}";

        $this->telegramService->notifyAdmin($message);
    }

    /**
     * @param  list<string>  $changedFields
     * @return array<string, mixed>
     */
    protected function buildAuditContext(User $user, string $action, array $changedFields = []): array
    {
        $actor = Auth::user();
        $isConsole = app()->runningInConsole();

        return [
            'action' => $action,
            'target_user_id' => $user->id,
            'target_email' => $user->email,
            'target_role' => $user->role,
            'changed_fields' => $changedFields,
            'actor' => $actor ? "{$actor->name} ({$actor->email})" : ($isConsole ? 'CLI / Artisan' : 'System / Guest'),
            'ip' => $isConsole ? 'CLI' : (request()?->ip() ?? '-'),
            'source' => $isConsole
                ? 'CLI ('.implode(' ', $_SERVER['argv'] ?? ['artisan']).')'
                : (request()?->method().' '.request()?->path()),
            'timestamp' => now()->format('d M Y H:i:s'),
        ];
    }
}
