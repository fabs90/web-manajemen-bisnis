<?php

use App\Services\TelegramService;

use function Pest\Laravel\mock;

it('rejects webhook requests without a valid secret token', function () {
    config()->set('telegram.bots.mybot.webhook_secret', 'expected-secret');

    $this->postJson('/api/telegram/webhook', ['update_id' => 1])
        ->assertForbidden();

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'wrong-secret')
        ->postJson('/api/telegram/webhook', ['update_id' => 1])
        ->assertForbidden();
});

it('rejects webhook requests when webhook secret is not configured', function () {
    config()->set('telegram.bots.mybot.webhook_secret', '');

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'any-secret')
        ->postJson('/api/telegram/webhook', ['update_id' => 1])
        ->assertForbidden();
});

it('accepts webhook requests with a valid secret token and delegates to telegram service', function () {
    config()->set('telegram.bots.mybot.webhook_secret', 'valid-secret-token');

    mock(TelegramService::class)
        ->shouldReceive('handleWebhook')
        ->once();

    $this->withHeader('X-Telegram-Bot-Api-Secret-Token', 'valid-secret-token')
        ->postJson('/api/telegram/webhook', ['update_id' => 12345])
        ->assertSuccessful()
        ->assertJson(['ok' => true]);
});

it('fails telegram:set-webhook command when url is missing', function () {
    config()->set('telegram.bots.mybot.webhook_url', '');

    $this->artisan('telegram:set-webhook')
        ->assertFailed();
});

it('registers webhook via telegram:set-webhook command', function () {
    $url = 'https://manajemenkeuangan.com/api/telegram/webhook';

    mock(TelegramService::class)
        ->shouldReceive('setWebhook')
        ->once()
        ->with($url)
        ->andReturnTrue();

    $this->artisan('telegram:set-webhook', ['--url' => $url])
        ->assertSuccessful();
});

it('displays webhook status via telegram:webhook-info command', function () {
    mock(TelegramService::class)
        ->shouldReceive('getWebhookInfo')
        ->once()
        ->andReturn([
            'url' => 'https://manajemenkeuangan.com/api/telegram/webhook',
            'has_custom_certificate' => false,
            'pending_update_count' => 0,
        ]);

    $this->artisan('telegram:webhook-info')
        ->assertSuccessful();
});
