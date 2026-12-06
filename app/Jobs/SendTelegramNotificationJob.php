<?php

namespace App\Jobs;

use App\Services\TelegramService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendTelegramNotificationJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * @var array<int, int>
     */
    public array $backoff = [10, 30, 60];

    public function __construct(
        public string $message,
        public ?string $chatId = null,
    ) {}

    public function handle(TelegramService $telegramService): void
    {
        $targetChatId = $this->chatId ?: (string) config('telegram.admin_chat_id', '');

        if ($targetChatId === '') {
            Log::warning('SendTelegramNotificationJob dilewati karena TELEGRAM_ADMIN_CHAT_ID belum diisi.');

            return;
        }

        $telegramService->sendMessage($targetChatId, $this->message);
    }
}
