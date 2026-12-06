<?php

namespace App\Telegram\Commands;

use Illuminate\Support\Facades\Log;
use Telegram\Bot\Commands\Command;
use Throwable;

class StartCommand extends Command
{
    protected string $name = 'start';

    protected string $description = 'Mulai berinteraksi dengan bot Manajemen Keuangan';

    public function handle(): void
    {
        try {
            $appName = (string) config('app.name', 'Manajemen Keuangan');
            $chatId = $this->getUpdate()->getMessage()?->getChat()?->getId();
            $chatIdInfo = $chatId ? "\nChat ID Anda: `{$chatId}`" : '';

            $this->replyWithMessage([
                'text' => "Halo! Selamat datang di bot *{$appName}*.\n\n"
                    ."Bot ini digunakan untuk menerima notifikasi dan informasi penting dari sistem.{$chatIdInfo}\n"
                    .'Ketik /help untuk melihat daftar perintah yang tersedia.',
                'parse_mode' => 'Markdown',
            ]);
        } catch (Throwable $e) {
            Log::error('Gagal membalas perintah /start Telegram.', [
                'message' => $e->getMessage(),
                'exception' => $e::class,
            ]);
        }
    }
}
