<?php

namespace App\Logging;

use App\Services\TelegramService;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;

class TelegramLogHandler extends AbstractProcessingHandler
{
    private static bool $isSending = false;

    public function __construct(int|string|Level $level = Level::Warning, bool $bubble = true)
    {
        parent::__construct($level, $bubble);
    }

    protected function write(
        LogRecord $record
    ): void {
        if (self::$isSending) {
            return;
        }

        if (
            (string)
            config('telegram.admin_chat_id', '') ===
            ''
        ) {
            return;
        }

        self::$isSending = true;

        try {
            $env = strtoupper((string)
                config('app.env', 'production'));
            $level = $record->level->getName();
            $message =
                mb_strimwidth(
                    $record->message,
                    0,
                    1000,
                    '...'
                );
            $context = $record->context !== []
                ?
                "\nContext:\n<pre>".e(
                    mb_strimwidth(
                        (string)
                        json_encode(
                            $record->context,
                            JSON_PRETTY_PRINT |
                            JSON_UNESCAPED_SLASHES
                        ),
                        0,
                        1000,
                        '...'
                    )
                ).'</pre>'
                : '';

            $text = "<b>[{$level} -
                {$env}]</b>\n"
                .e($message)
                .$context
                ."\nWaktu:
                    ".$record->datetime->format('d M
                    Y H:i:s');

            app(TelegramService::class)->notifyAdmin($text);
        } finally {
            self::$isSending = false;
        }
    }
}
