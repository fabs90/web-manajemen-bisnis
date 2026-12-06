<?php

namespace App\Console\Commands;

use App\Services\TelegramService;
use Illuminate\Console\Command;

class TelegramSetWebhookCommand extends Command
{
    protected $signature = 'telegram:set-webhook {--url= : URL webhook Telegram (opsional, default dari TELEGRAM_WEBHOOK_URL)}';

    protected $description = 'Daftarkan URL webhook bot Telegram';

    public function handle(TelegramService $telegramService): int
    {
        $url = $this->option('url') ?: (string) config('telegram.bots.mybot.webhook_url', '');

        if ($url === '') {
            $this->error('URL webhook belum diisi. Set TELEGRAM_WEBHOOK_URL di .env atau gunakan opsi --url=.');

            return self::FAILURE;
        }

        $this->info("Mendaftarkan webhook Telegram ke: {$url}");

        if (! $telegramService->setWebhook($url)) {
            $this->error('Gagal mendaftarkan webhook Telegram. Cek log aplikasi untuk detail error.');

            return self::FAILURE;
        }

        $this->info('Webhook Telegram berhasil didaftarkan.');

        return self::SUCCESS;
    }
}
