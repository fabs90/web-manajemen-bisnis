<?php

namespace App\Services;

use App\Jobs\SendTelegramNotificationJob;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Telegram\Bot\Laravel\Facades\Telegram;
use Throwable;

class TelegramService
{
    public function handleWebhook(): void
    {
        try {
            Telegram::commandsHandler(true);
        } catch (Throwable $e) {
            Log::error('Gagal memproses webhook Telegram.', [
                'message' => $e->getMessage(),
                'exception' => $e::class,
            ]);
        }
    }

    public function notifyAdmin(string $message, ?string $chatId = null): void
    {
        $targetChatId = $chatId ?: (string) config('telegram.admin_chat_id', '');

        if ($targetChatId === '') {
            return;
        }

        try {
            SendTelegramNotificationJob::dispatch($message, $targetChatId);
        } catch (Throwable $e) {
            Log::error('Gagal mendispatch notifikasi Telegram.', [
                'message' => $e->getMessage(),
                'exception' => $e::class,
            ]);
        }
    }

    public function reportException(Throwable $e): void
    {
        if (
            $e instanceof ValidationException
            || $e instanceof AuthenticationException
            || $e instanceof AuthorizationException
        ) {
            return;
        }

        if ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500) {
            return;
        }

        $fingerprint = 'telegram_error_'.sha1($e::class.'|'.$e->getFile().'|'.$e->getLine());

        if (! Cache::add($fingerprint, true, now()->addMinutes(5))) {
            return;
        }

        $env = strtoupper((string) config('app.env', 'production'));
        $url = app()->runningInConsole() ? 'CLI' : (request()?->fullUrl() ?? '-');
        $ip = app()->runningInConsole() ? 'CLI' : (request()?->ip() ?? '-');
        $user = Auth::user();
        $userInfo = $user ? "{$user->name} ({$user->email})" : 'Guest / System';
        $time = now()->format('d M Y H:i:s');
        $errorMessage = mb_strimwidth($e->getMessage(), 0, 500, '...');

        $message = "<b>[ERROR 500 - {$env}]</b>\n"
            .'Exception: <code>'.e($e::class)."</code>\n"
            .'Pesan: '.e($errorMessage)."\n"
            .'Lokasi: <code>'.e($e->getFile()).':'.$e->getLine()."</code>\n"
            .'URL: '.e($url)."\n"
            .'User: '.e($userInfo)."\n"
            ."IP: <code>{$ip}</code>\n"
            ."Waktu: {$time}";

        $this->notifyAdmin($message);
    }

    public function reportFailedJob(JobFailed $event): void
    {
        $jobName = $event->job->resolveName();

        if ($jobName === SendTelegramNotificationJob::class) {
            return;
        }

        $time = now()->format('d M Y H:i:s');
        $errorMessage = mb_strimwidth($event->exception->getMessage(), 0, 500, '...');

        $message = "<b>[Queue Job Gagal]</b>\n"
            .'Job: <code>'.e($jobName)."</code>\n"
            .'Connection: <code>'.e($event->connectionName)."</code>\n"
            .'Queue: <code>'.e((string) $event->job->getQueue())."</code>\n"
            .'Error: '.e($errorMessage)."\n"
            ."Waktu: {$time}";

        $this->notifyAdmin($message);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function sendMessage(int|string $chatId, string $text, array $params = []): bool
    {
        try {
            Telegram::sendMessage(array_merge([
                'chat_id' => $chatId,
                'text' => $text,
                'parse_mode' => 'HTML',
            ], $params));

            return true;
        } catch (Throwable $e) {
            Log::error('Gagal mengirim pesan Telegram.', [
                'chat_id' => $chatId,
                'message' => $e->getMessage(),
                'exception' => $e::class,
            ]);

            return false;
        }
    }

    public function setWebhook(?string $url = null): bool
    {
        $webhookUrl = $url ?: (string) config('telegram.bots.mybot.webhook_url', '');
        $secretToken = (string) config('telegram.bots.mybot.webhook_secret', '');

        if ($webhookUrl === '') {
            Log::error('Gagal mengatur webhook Telegram: URL webhook kosong.');

            return false;
        }

        $params = ['url' => $webhookUrl];

        if ($secretToken !== '') {
            $params['secret_token'] = $secretToken;
        }

        try {
            return (bool) Telegram::setWebhook($params);
        } catch (Throwable $e) {
            Log::error('Gagal mendaftarkan webhook Telegram.', [
                'url' => $webhookUrl,
                'message' => $e->getMessage(),
                'exception' => $e::class,
            ]);

            return false;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function getWebhookInfo(): array
    {
        try {
            return Telegram::getWebhookInfo()->toArray();
        } catch (Throwable $e) {
            Log::error('Gagal mengambil informasi webhook Telegram.', [
                'message' => $e->getMessage(),
                'exception' => $e::class,
            ]);

            return [];
        }
    }
}
