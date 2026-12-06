<?php

use App\Models\Account;
use App\Models\Barang;
use App\Models\JournalEntry;
use App\Models\JournalItem;
use App\Models\KartuGudang;
use App\Models\Pelanggan;
use App\Models\User;
use App\Rules\AccountingAmount;
use Database\Seeders\DefaultAccountSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create([
        'role' => 'ukm',
        'is_verified' => true,
        'alamat' => 'Jl. Pengujian No. 14',
        'nomor_telepon' => '081234567890',
    ]);

    DefaultAccountSeeder::seedForUser($this->user->id);

    $this->barang = Barang::create([
        'user_id' => $this->user->id,
        'kode_barang' => 'BRG-VAL-01',
        'nama' => 'Barang Validasi',
        'jumlah_max' => 100,
        'jumlah_min' => 1,
        'jumlah_unit_per_kemasan' => 1,
        'harga_beli_per_kemas' => 10000,
        'harga_beli_per_unit' => 10000,
        'harga_jual_per_unit' => 15000,
    ]);

    KartuGudang::create([
        'barang_id' => $this->barang->id,
        'user_id' => $this->user->id,
        'tanggal' => now()->format('Y-m-d'),
        'uraian' => 'Stok Awal',
        'diterima' => 0,
        'dikeluarkan' => 0,
        'saldo_persatuan' => 0,
        'saldo_perkemasan' => 0,
    ]);

    $this->debitur = Pelanggan::create([
        'user_id' => $this->user->id,
        'nama' => 'PT Debitur Uji',
        'kontak' => '081200000001',
        'alamat' => 'Jl. Debitur No. 1',
        'email' => 'debitur@example.test',
        'jenis' => 'debitur',
    ]);

    $this->kreditur = Pelanggan::create([
        'user_id' => $this->user->id,
        'nama' => 'PT Kreditur Uji',
        'kontak' => '081200000002',
        'alamat' => 'Jl. Kreditur No. 2',
        'email' => 'kreditur@example.test',
        'jenis' => 'kreditur',
    ]);
});

function baseNeracaAwalPayload(int $barangId, array $overrides = []): array
{
    return array_merge([
        'kas' => '100000',
        'uraian_kas' => 'Kas Awal',
        'barang_ids' => [$barangId],
        'tanah_bangunan' => '0',
        'kendaraan' => '0',
        'meubel_peralatan' => '0',
        'tidak_ada_piutang' => '1',
        'tidak_ada_hutang' => '1',
    ], $overrides);
}

test('neraca awal rejects negative values with 422 and generic message', function (string $field, string $value) {
    $payload = baseNeracaAwalPayload($this->barang->id);

    if ($field === 'piutang.0.jumlah') {
        $payload['tidak_ada_piutang'] = '0';
        $payload['piutang'] = [[
            'nama' => $this->debitur->id,
            'jumlah' => $value,
            'uraian' => 'Piutang Negatif',
            'jatuh_tempo_piutang' => now()->addDays(30)->format('Y-m-d'),
        ]];
    } elseif ($field === 'hutang.0.jumlah') {
        $payload['tidak_ada_hutang'] = '0';
        $payload['hutang'] = [[
            'nama' => $this->kreditur->id,
            'jumlah' => $value,
            'uraian' => 'Hutang Negatif',
            'jatuh_tempo_hutang' => now()->addDays(30)->format('Y-m-d'),
        ]];
    } else {
        $payload[$field] = $value;
    }

    $response = $this->actingAs($this->user)
        ->postJson(route('laporan-keuangan.neraca-awal.store'), $payload);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors([$field]);

    expect($response->json('errors')[$field][0] ?? null)->toBe(AccountingAmount::OUT_OF_RANGE_MESSAGE)
        ->and(JournalEntry::where('user_id', $this->user->id)->count())->toBe(0);
})->with([
    'kas negative integer' => ['kas', '-1'],
    'kas negative decimal' => ['kas', '-0.01'],
    'tanah_bangunan negative' => ['tanah_bangunan', '-50000'],
    'kendaraan negative' => ['kendaraan', '-100'],
    'meubel_peralatan negative' => ['meubel_peralatan', '-99.99'],
    'piutang negative' => ['piutang.0.jumlah', '-1000'],
    'hutang negative' => ['hutang.0.jumlah', '-2500.50'],
]);

test('neraca awal accepts exact DECIMAL(15, 2) maximum value', function () {
    $payload = baseNeracaAwalPayload($this->barang->id, [
        'kas' => AccountingAmount::MAX_VALUE,
    ]);

    $response = $this->actingAs($this->user)
        ->post(route('laporan-keuangan.neraca-awal.store'), $payload);

    $response->assertRedirect(route('laporan-keuangan.neraca-awal.index'))
        ->assertSessionHasNoErrors();

    $entry = JournalEntry::where('user_id', $this->user->id)
        ->where('transaction_type', 'neraca_awal')
        ->first();

    $kasAccount = Account::where('user_id', $this->user->id)->where('code', '1101')->firstOrFail();
    $modalAccount = Account::where('user_id', $this->user->id)->where('code', '3100')->firstOrFail();

    expect($entry)->not->toBeNull()
        ->and(abs((float) $kasAccount->opening_balance - (float) AccountingAmount::MAX_VALUE))->toBeLessThanOrEqual(0.01)
        ->and(abs((float) $modalAccount->opening_balance - (float) AccountingAmount::MAX_VALUE))->toBeLessThanOrEqual(0.01);
});

test('neraca awal rejects values exceeding DECIMAL(15, 2) maximum with 422', function (string $value) {
    $payload = baseNeracaAwalPayload($this->barang->id, [
        'kas' => $value,
    ]);

    $response = $this->actingAs($this->user)
        ->postJson(route('laporan-keuangan.neraca-awal.store'), $payload);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['kas'])
        ->assertJsonPath('errors.kas.0', AccountingAmount::OUT_OF_RANGE_MESSAGE);

    expect(JournalEntry::where('user_id', $this->user->id)->count())->toBe(0);
})->with([
    'just above max integer' => ['10000000000000'],
    'just above max decimal' => ['10000000000000.00'],
    '14 digits' => ['99999999999999'],
    'huge overflow' => ['999999999999999999999999999'],
]);

test('neraca awal rejects aggregate totals exceeding DECIMAL(15, 2) maximum before updating balances', function () {
    // Individual fields are valid (<= 9,999,999,999,999.99), but total debit & modal = 16,000,000,000,000.00
    $payload = baseNeracaAwalPayload($this->barang->id, [
        'kas' => '8000000000000.00',
        'tanah_bangunan' => '8000000000000.00',
    ]);

    $response = $this->actingAs($this->user)
        ->postJson(route('laporan-keuangan.neraca-awal.store'), $payload);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['kas'])
        ->assertJsonPath('errors.kas.0', AccountingAmount::OUT_OF_RANGE_MESSAGE);

    expect(JournalEntry::where('user_id', $this->user->id)->count())->toBe(0);

    // Aggregate piutang overflow across multiple rows
    $piutangOverflow = baseNeracaAwalPayload($this->barang->id, [
        'kas' => '0',
        'tidak_ada_piutang' => '0',
        'piutang' => [
            [
                'nama' => $this->debitur->id,
                'jumlah' => '6000000000000.00',
                'uraian' => 'Piutang 1',
                'jatuh_tempo_piutang' => now()->addDays(10)->format('Y-m-d'),
            ],
            [
                'nama' => $this->debitur->id,
                'jumlah' => '6000000000000.00',
                'uraian' => 'Piutang 2',
                'jatuh_tempo_piutang' => now()->addDays(20)->format('Y-m-d'),
            ],
        ],
    ]);

    $this->actingAs($this->user)
        ->postJson(route('laporan-keuangan.neraca-awal.store'), $piutangOverflow)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['piutang'])
        ->assertJsonPath('errors.piutang.0', AccountingAmount::OUT_OF_RANGE_MESSAGE);

    // Aggregate hutang overflow across multiple rows
    $hutangOverflow = baseNeracaAwalPayload($this->barang->id, [
        'kas' => '0',
        'tidak_ada_hutang' => '0',
        'hutang' => [
            [
                'nama' => $this->kreditur->id,
                'jumlah' => '6000000000000.00',
                'uraian' => 'Hutang 1',
                'jatuh_tempo_hutang' => now()->addDays(10)->format('Y-m-d'),
            ],
            [
                'nama' => $this->kreditur->id,
                'jumlah' => '6000000000000.00',
                'uraian' => 'Hutang 2',
                'jatuh_tempo_hutang' => now()->addDays(20)->format('Y-m-d'),
            ],
        ],
    ]);

    $this->actingAs($this->user)
        ->postJson(route('laporan-keuangan.neraca-awal.store'), $hutangOverflow)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['hutang'])
        ->assertJsonPath('errors.hutang.0', AccountingAmount::OUT_OF_RANGE_MESSAGE);

    expect(JournalEntry::where('user_id', $this->user->id)->count())->toBe(0);
});

test('neraca awal rejects exponential notation with 422', function (mixed $value) {
    $payload = baseNeracaAwalPayload($this->barang->id, [
        'kas' => $value,
    ]);

    $response = $this->actingAs($this->user)
        ->postJson(route('laporan-keuangan.neraca-awal.store'), $payload);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['kas']);

    expect(JournalEntry::where('user_id', $this->user->id)->count())->toBe(0);
})->with([
    'lowercase e small' => ['1e5'],
    'uppercase E small' => ['1E5'],
    'huge scientific' => ['1e20'],
    'decimal with plus exponent' => ['1.5e+10'],
    'negative exponent' => ['1e-2'],
    'negative scientific' => ['-1e5'],
    'php float overflow scientific' => [1e20],
]);

test('neraca awal accepts valid decimal values up to 2 decimal places and stores exact totals', function () {
    $payload = baseNeracaAwalPayload($this->barang->id, [
        'kas' => '125000.50',
        'tanah_bangunan' => '50000.25',
        'kendaraan' => '1000.5',
        'meubel_peralatan' => '0.00',
        'tidak_ada_piutang' => '0',
        'piutang' => [[
            'nama' => $this->debitur->id,
            'jumlah' => '25000.25',
            'uraian' => 'Piutang Desimal',
            'jatuh_tempo_piutang' => now()->addDays(15)->format('Y-m-d'),
        ]],
        'tidak_ada_hutang' => '0',
        'hutang' => [[
            'nama' => $this->kreditur->id,
            'jumlah' => '1000.50',
            'uraian' => 'Hutang Desimal',
            'jatuh_tempo_hutang' => now()->addDays(15)->format('Y-m-d'),
        ]],
    ]);

    $response = $this->actingAs($this->user)
        ->post(route('laporan-keuangan.neraca-awal.store'), $payload);

    $response->assertRedirect(route('laporan-keuangan.neraca-awal.index'))
        ->assertSessionHasNoErrors();

    // Total Debit = 125000.50 + 50000.25 + 1000.50 + 25000.25 = 201001.50
    // Modal = 201001.50 - 1000.50 = 200001.00
    $entry = JournalEntry::where('user_id', $this->user->id)
        ->where('transaction_type', 'neraca_awal')
        ->firstOrFail();

    $kasAccount = Account::where('user_id', $this->user->id)->where('code', '1101')->firstOrFail();
    $modalAccount = Account::where('user_id', $this->user->id)->where('code', '3100')->firstOrFail();

    expect((string) $kasAccount->opening_balance)->toBe('125000.50')
        ->and((string) $modalAccount->opening_balance)->toBe('200001.00')
        ->and((float) JournalItem::where('journal_entry_id', $entry->id)->sum('debit'))
        ->toBe((float) JournalItem::where('journal_entry_id', $entry->id)->sum('credit'));
});

test('neraca awal rejects decimal values with more than 2 decimal places', function (string $value) {
    $payload = baseNeracaAwalPayload($this->barang->id, [
        'kas' => $value,
    ]);

    $this->actingAs($this->user)
        ->postJson(route('laporan-keuangan.neraca-awal.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['kas']);

    expect(JournalEntry::where('user_id', $this->user->id)->count())->toBe(0);
})->with([
    'three decimals' => ['125000.123'],
    'tiny three decimals' => ['0.001'],
    'trailing dot' => ['100.'],
    'leading dot' => ['.50'],
]);

test('neraca awal rejects non-numeric inputs with 422', function (mixed $value) {
    $payload = baseNeracaAwalPayload($this->barang->id, [
        'kas' => $value,
    ]);

    $this->actingAs($this->user)
        ->postJson(route('laporan-keuangan.neraca-awal.store'), $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['kas']);

    expect(JournalEntry::where('user_id', $this->user->id)->count())->toBe(0);
})->with([
    'alphabetic' => ['abc'],
    'alphanumeric' => ['100abc'],
    'formatted rupiah string' => ['Rp 100.000'],
    'comma decimal' => ['100,50'],
    'multiple dots' => ['12.34.56'],
    'plus sign' => ['+1000'],
    'sql payload' => ["100' OR 1=1--"],
    'array payload' => [['100']],
]);

test('neraca awal store does not expose exception or sql details and logs with correlation id', function () {
    // Delete accounts for user so store() hits an unexpected runtime exception inside try/catch
    Account::where('user_id', $this->user->id)->delete();

    Log::shouldReceive('error')
        ->once()
        ->withArgs(function (string $message, array $context): bool {
            return $message === 'Error saving Neraca Awal'
                && isset($context['correlation_id'])
                && Str::isUuid($context['correlation_id'])
                && isset($context['user_id'], $context['exception'], $context['message']);
        });

    $response = $this->actingAs($this->user)
        ->postJson(route('laporan-keuangan.neraca-awal.store'), baseNeracaAwalPayload($this->barang->id));

    $response->assertInternalServerError()
        ->assertJsonStructure(['message', 'correlation_id'])
        ->assertJsonPath('message', 'Gagal menyimpan neraca awal. Silakan coba lagi.');

    $body = $response->getContent();
    expect(Str::isUuid($response->json('correlation_id')))->toBeTrue()
        ->and($body)->not->toContain('SQLSTATE')
        ->and($body)->not->toContain('accounts')
        ->and($body)->not->toContain('1101')
        ->and($body)->not->toContain('Undefined array key');
});

test('neraca awal destroy does not expose sql exception details and logs with correlation id', function () {
    $entry = JournalEntry::create([
        'user_id' => $this->user->id,
        'reference_number' => 'NA-TEST-DEL',
        'date' => now(),
        'description' => 'Saldo Awal - Neraca Awal',
        'transaction_type' => 'neraca_awal',
    ]);

    JournalEntry::deleting(function (): void {
        throw new QueryException(
            'mysql',
            'DELETE FROM journal_entries WHERE id = ?',
            [1],
            new RuntimeException('SQLSTATE[HY000] [2002] Connection refused on host 10.0.0.5 database prod_keuangan')
        );
    });

    Log::shouldReceive('error')
        ->once()
        ->withArgs(function (string $message, array $context): bool {
            return $message === 'Error deleting Neraca Awal'
                && isset($context['correlation_id'])
                && Str::isUuid($context['correlation_id'])
                && str_contains((string) $context['message'], 'prod_keuangan');
        });

    try {
        $response = $this->actingAs($this->user)
            ->deleteJson(route('laporan-keuangan.neraca-awal.destroy', $entry->id));

        $response->assertInternalServerError()
            ->assertJsonStructure(['message', 'correlation_id'])
            ->assertJsonPath('message', 'Gagal menghapus neraca awal. Silakan coba lagi.');

        $body = $response->getContent();
        expect(Str::isUuid($response->json('correlation_id')))->toBeTrue()
            ->and($body)->not->toContain('SQLSTATE')
            ->and($body)->not->toContain('10.0.0.5')
            ->and($body)->not->toContain('prod_keuangan')
            ->and($body)->not->toContain('DELETE FROM')
            ->and($body)->not->toContain('journal_entries');
    } finally {
        JournalEntry::flushEventListeners();
    }
});
