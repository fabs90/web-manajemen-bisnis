<?php

namespace App\Telegram\Commands;

use Illuminate\Support\Facades\Log;
use Telegram\Bot\Commands\Command;
use Throwable;

class HelpCommand extends Command
{
    protected string $name = 'help';

    protected string $description = 'Tampilkan daftar perintah yang tersedia';

    public function handle(): void
    {
        try {
            $commands = $this->getTelegram()->getCommandBus()->getCommands();
            $lines = ["*Daftar Perintah yang Tersedia:*\n"];

            foreach ($commands as $name => $command) {
                $lines[] = sprintf('/%s - %s', $name, $command->getDescription());
            }

            $this->replyWithMessage([
                'text' => implode("\n", $lines),
                'parse_mode' => 'Markdown',
            ]);
        } catch (Throwable $e) {
            Log::error('Gagal membalas perintah /help Telegram.', [
                'message' => $e->getMessage(),
                'exception' => $e::class,
            ]);
        }
    }
}
