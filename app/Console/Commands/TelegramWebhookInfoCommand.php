<?php

namespace App\Console\Commands;

use App\Services\TelegramService;
use Illuminate\Console\Command;

class TelegramWebhookInfoCommand extends Command
{
    protected $signature = 'telegram:webhook-info';

    protected $description = 'Cek status webhook bot Telegram saat ini';

    public function handle(TelegramService $telegramService): int
    {
        $info = $telegramService->getWebhookInfo();

        if ($info === []) {
            $this->error('Gagal mengambil informasi webhook Telegram. Cek log aplikasi untuk detail error.');

            return self::FAILURE;
        }

        $rows = [];
        foreach ($info as $key => $value) {
            $rows[] = [
                $key,
                is_scalar($value) || $value === null
                    ? (is_bool($value) ? ($value ? 'true' : 'false') : (string) ($value ?? '-'))
                    : json_encode($value),
            ];
        }

        $this->table(['Field', 'Value'], $rows);

        return self::SUCCESS;
    }
}
