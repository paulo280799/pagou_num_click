<?php

namespace Tests\Feature\Console;

use App\Models\Account;
use App\Models\Config;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProcessWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_notifies_client_and_marks_payment_as_notified_on_success(): void
    {
        $account = Account::factory()->create();
        Config::factory()->create(['account_id' => $account->id]);
        $payment = Payment::factory()->paid()->create([
            'account_id' => $account->id,
            'notification_url' => 'https://client.test/webhook',
            'is_notified' => false,
        ]);

        Http::fake(['client.test/*' => Http::response(['ok' => true], 200)]);

        $this->artisan('app:process-webhook');

        Http::assertSent(function ($request) use ($payment) {
            return $request->url() === 'https://client.test/webhook'
                && $request['payment_id'] === $payment->refExternal
                && $request->hasHeader('X-Webhook-Secret');
        });

        $this->assertEquals(1, $payment->refresh()->is_notified);
    }

    public function test_pending_payments_are_not_notified(): void
    {
        $account = Account::factory()->create();
        Payment::factory()->create([
            'account_id' => $account->id,
            'notification_url' => 'https://client.test/webhook',
        ]);

        Http::fake();

        $this->artisan('app:process-webhook');

        Http::assertNothingSent();
    }

    public function test_payment_without_notification_url_is_skipped(): void
    {
        $account = Account::factory()->create();
        $payment = Payment::factory()->paid()->create([
            'account_id' => $account->id,
            'notification_url' => null,
        ]);

        Http::fake();

        $this->artisan('app:process-webhook');

        Http::assertNothingSent();
        $this->assertEquals(0, $payment->refresh()->is_notified);
    }

    public function test_failed_notification_increments_attempts_and_sets_last_attempt(): void
    {
        $account = Account::factory()->create();
        $payment = Payment::factory()->paid()->create([
            'account_id' => $account->id,
            'notification_url' => 'https://client.test/webhook',
            'notification_attempts' => 0,
            'last_notification_attempt' => null,
        ]);

        Http::fake(['client.test/*' => Http::response(['error' => 'boom'], 500)]);

        $this->artisan('app:process-webhook');

        $payment->refresh();
        $this->assertEquals(0, $payment->is_notified);
        $this->assertSame(1, $payment->notification_attempts);
        $this->assertNotNull($payment->last_notification_attempt);
    }

    public function test_retry_is_skipped_before_backoff_interval_elapses(): void
    {
        $account = Account::factory()->create();
        $payment = Payment::factory()->paid()->create([
            'account_id' => $account->id,
            'notification_url' => 'https://client.test/webhook',
            'notification_attempts' => 1,
            'last_notification_attempt' => now(),
        ]);

        Http::fake(['client.test/*' => Http::response([], 200)]);

        $this->artisan('app:process-webhook');

        Http::assertNothingSent();
        $this->assertEquals(0, $payment->refresh()->is_notified);
        $this->assertSame(1, $payment->refresh()->notification_attempts);
    }

    public function test_retry_is_attempted_after_backoff_interval_elapses(): void
    {
        $account = Account::factory()->create();
        $payment = Payment::factory()->paid()->create([
            'account_id' => $account->id,
            'notification_url' => 'https://client.test/webhook',
            'notification_attempts' => 1,
            'last_notification_attempt' => now()->subSeconds(301), // backoff[1] = 300s
        ]);

        Http::fake(['client.test/*' => Http::response([], 200)]);

        $this->artisan('app:process-webhook');

        Http::assertSentCount(1);
        $this->assertEquals(1, $payment->refresh()->is_notified);
    }

    public function test_notification_is_abandoned_after_max_attempts(): void
    {
        $account = Account::factory()->create();
        $payment = Payment::factory()->paid()->create([
            'account_id' => $account->id,
            'notification_url' => 'https://client.test/webhook',
            'notification_attempts' => 5,
            'last_notification_attempt' => now()->subDay(),
        ]);

        Http::fake();

        $this->artisan('app:process-webhook');

        Http::assertNothingSent();
        $this->assertSame(5, $payment->refresh()->notification_attempts);
    }

    public function test_each_account_receives_only_its_own_secret_and_a_signed_body(): void
    {
        config(['services.webhook_secret' => 'global-que-nao-pode-vazar']);
        $secrets = [];

        foreach (['a', 'b'] as $name) {
            $account = Account::factory()->create();
            $secrets[$name] = Config::factory()->create(['account_id' => $account->id])->webhookSecret();
            Payment::factory()->paid()->create(['account_id' => $account->id, 'notification_url' => "https://{$name}.test/webhook"]);
        }

        Http::fake(['*' => Http::response([], 200)]);

        $this->artisan('app:process-webhook');

        $this->assertNotSame($secrets['a'], $secrets['b']);
        foreach ($secrets as $name => $secret) {
            Http::assertSent(fn ($request) => $request->url() === "https://{$name}.test/webhook"
                && $request->header('X-Webhook-Secret') === [$secret]
                && $request->header('X-Webhook-Signature') === ['sha256='.hash_hmac('sha256', $request->body(), $secret)]);
        }
    }

    public function test_unreachable_url_does_not_block_other_payments(): void
    {
        $account = Account::factory()->create();
        $bad = Payment::factory()->paid()->create(['account_id' => $account->id, 'notification_url' => 'https://down.test/webhook', 'is_notified' => false]);
        $good = Payment::factory()->paid()->create(['account_id' => $account->id, 'notification_url' => 'https://client.test/webhook', 'is_notified' => false]);

        Http::fake([
            'down.test/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('unreachable'),
            'client.test/*' => Http::response(['ok' => true], 200),
        ]);

        $this->artisan('app:process-webhook')->assertSuccessful();

        $bad->refresh();
        $this->assertFalse((bool) $bad->is_notified);
        $this->assertSame(1, $bad->notification_attempts);
        $this->assertNotNull($bad->last_notification_attempt);
        $this->assertTrue((bool) $good->refresh()->is_notified);
    }

    #[DataProvider('internalUrls')]
    public function test_internal_destinations_are_never_called(string $url): void
    {
        config(['tenancy.allow_private_webhook_urls' => false]);
        $payment = Payment::factory()->paid()->create(['account_id' => Account::factory()->create()->id, 'notification_url' => $url]);
        Http::fake();

        $this->artisan('app:process-webhook')->assertSuccessful();

        Http::assertNothingSent();
        $this->assertSame(1, $payment->refresh()->notification_attempts);
    }

    public static function internalUrls(): array
    {
        return array_map(fn (string $url) => [$url], [
            'http://localhost:3306/', 'http://127.0.0.1/', 'http://169.254.169.254/latest', 'http://10.0.0.1/',
            'http://192.168.1.1/', 'http://100.64.0.1/', 'http://[::1]/', 'http://[::ffff:127.0.0.1]/', 'http://2130706433/',
        ]);
    }

    public function test_public_destination_is_still_notified_with_the_guard_on(): void
    {
        config(['tenancy.allow_private_webhook_urls' => false]);
        $payment = Payment::factory()->paid()->create(['account_id' => Account::factory()->create()->id, 'notification_url' => 'https://93.184.215.14/webhook']);
        Http::fake(['*' => Http::response([], 200)]);

        $this->artisan('app:process-webhook');

        Http::assertSentCount(1);
        $this->assertTrue((bool) $payment->refresh()->is_notified);
    }
}
