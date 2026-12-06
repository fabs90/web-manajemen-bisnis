<?php

namespace App\Http\Controllers;

use App\Services\TelegramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TelegramController extends Controller
{
    public function __construct(public TelegramService $telegramService) {}

    public function webhook(Request $request): JsonResponse
    {
        $expectedSecret = (string) config('telegram.bots.mybot.webhook_secret', '');
        $providedSecret = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');

        if ($expectedSecret === '' || ! hash_equals($expectedSecret, $providedSecret)) {
            Log::warning('Telegram webhook rejected due to invalid secret token.', [
                'ip' => $request->ip(),
            ]);

            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $this->telegramService->handleWebhook();

        return response()->json(['ok' => true]);
    }
}
