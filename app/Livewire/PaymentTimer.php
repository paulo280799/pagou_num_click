<?php

namespace App\Livewire;

use App\Models\Payment;
use Carbon\Carbon;
use Livewire\Component;

class PaymentTimer extends Component
{
    public $paymentId;

    public $timeLeft;

    public function mount($paymentId)
    {
        $this->paymentId = $paymentId;

        $this->timeLeft = (int) now()->diffInSeconds($this->freshPayment()->expirationDate, false);
    }

    private function freshPayment(): Payment
    {
        return Payment::withoutGlobalScopes()->findOrFail($this->paymentId);
    }

    /**
     * Só atualiza o que a tela mostra. Quem cancela cobrança vencida é o agendador (`app:process-payment`), que antes
     * consulta o gateway; o navegador do pagador nunca muda o status.
     */
    public function checkExpiration()
    {
        $this->timeLeft = max(0, (int) now()->diffInSeconds($this->freshPayment()->expirationDate, false));

        // zerou: a página relê a cobrança e troca para "tempo esgotado" sem recarregar
        $this->dispatch('payment-updated');
    }

    /** MM:SS; com 1 h ou mais, H:MM:SS (o mesmo formato do countdown em JS). */
    public static function formatTimeLeft(int|float $seconds): string
    {
        $seconds = max(0, (int) $seconds);

        return $seconds >= 3600 ? gmdate('G:i:s', $seconds) : gmdate('i:s', $seconds);
    }

    public function render()
    {
        return view('livewire.payment-timer', [
            'expirationTimestamp' => Carbon::parse($this->freshPayment()->expirationDate)->timestamp,
            'formattedTimeLeft' => self::formatTimeLeft($this->timeLeft),
            'urgent' => $this->timeLeft <= 60,
        ]);
    }
}
