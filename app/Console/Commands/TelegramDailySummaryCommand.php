<?php

namespace App\Console\Commands;

use App\Models\JournalEntry;
use App\Models\User;
use App\Services\TelegramService;
use Illuminate\Console\Command;

class TelegramDailySummaryCommand extends Command
{
    protected $signature = 'telegram:daily-summary';

    protected $description = 'Kirim ringkasan harian aplikasi ke Telegram admin';

    public function handle(TelegramService $telegramService): int
    {
        if ((string) config('telegram.admin_chat_id', '') === '') {
            $this->warn('TELEGRAM_ADMIN_CHAT_ID belum diisi. Ringkasan harian tidak dikirim.');

            return self::FAILURE;
        }

        $todayStart = now()->startOfDay();
        $todayEnd = now()->endOfDay();

        $totalUsers = User::query()->where('role', '!=', 'superadmin')->count();
        $newUsersToday = User::query()
            ->where('role', '!=', 'superadmin')
            ->whereBetween('created_at', [$todayStart, $todayEnd])
            ->count();
        $unverifiedUsers = User::query()
            ->where('role', '!=', 'superadmin')
            ->where('is_verified', false)
            ->count();
        $transactionsToday = JournalEntry::query()
            ->whereBetween('created_at', [$todayStart, $todayEnd])
            ->count();

        $dateLabel = now()->format('d M Y');
        $appName = e((string) config('app.name', 'Manajemen Keuangan'));

        $message = "<b>[Ringkasan Harian - {$appName}]</b>\n"
            ."Tanggal: {$dateLabel}\n\n"
            ."Total User: <b>{$totalUsers}</b>\n"
            ."User Baru Hari Ini: <b>{$newUsersToday}</b>\n"
            ."User Belum Terverifikasi: <b>{$unverifiedUsers}</b>\n"
            ."Transaksi Jurnal Hari Ini: <b>{$transactionsToday}</b>";

        $telegramService->notifyAdmin($message);

        $this->info('Ringkasan harian berhasil dimasukkan ke antrean notifikasi Telegram.');

        return self::SUCCESS;
    }
}
