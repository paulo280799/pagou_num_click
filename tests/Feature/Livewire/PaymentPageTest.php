<?php

namespace Tests\Feature\Livewire;

use App\Enums\StatusPaymentEnum;
use App\Livewire\PaymentPage;
use App\Models\Account;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PaymentPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_route_renders_pending_payment(): void
    {
        $account = Account::factory()->create();
        $payment = Payment::factory()->create(['account_id' => $account->id]);

        $this->get("/checkout/{$payment->id}")
            ->assertOk()
            ->assertSeeLivewire(PaymentPage::class);
    }

    public function test_checkout_route_404s_for_unknown_payment(): void
    {
        $this->get('/checkout/00000000-0000-0000-0000-000000000000')
            ->assertNotFound();
    }

    public function test_atualizar_reloads_payment_from_database(): void
    {
        $account = Account::factory()->create();
        $payment = Payment::factory()->create(['account_id' => $account->id]);

        $component = Livewire::test(PaymentPage::class, ['id' => $payment->id]);

        $payment->update(['status' => StatusPaymentEnum::PAID]);

        $component->call('atualizar');

        $this->assertSame(StatusPaymentEnum::PAID, $component->get('payment')->status);
    }

    public function test_expired_pending_payment_shows_time_out_screen_unless_a_card_attempt_is_in_review(): void
    {
        $account = Account::factory()->create();
        $payment = Payment::factory()->create(['account_id' => $account->id, 'expirationDate' => now()->subMinute()]);

        Livewire::test(PaymentPage::class, ['id' => $payment->id])
            ->assertSee('Tempo esgotado')
            ->assertSeeHtml('wire:poll.5s="atualizar"');

        $payment->forceFill(['card_attempt_key' => 'k1'])->save();
        Livewire::test(PaymentPage::class, ['id' => $payment->id])->assertDontSee('Tempo esgotado');
    }

    #[DataProvider('terminalStatuses')]
    public function test_polling_only_runs_while_pending(StatusPaymentEnum $status, bool $polls): void
    {
        $account = Account::factory()->create();
        $payment = Payment::factory()->create(['account_id' => $account->id, 'status' => $status]);

        $html = $this->get("/checkout/{$payment->id}")->assertOk()->getContent();

        $this->assertSame($polls, str_contains($html, 'wire:poll.5s="atualizar"'));
    }

    public static function terminalStatuses(): array
    {
        return [
            'pending' => [StatusPaymentEnum::PENDING, true],
            'paid' => [StatusPaymentEnum::PAID, false],
            'failed' => [StatusPaymentEnum::FAILED, false],
            'canceled' => [StatusPaymentEnum::CANCELED, false],
        ];
    }
}
