<?php

namespace App\Livewire;

use App\Enums\StatusPaymentEnum;
use App\Models\Config;
use App\Models\Payment;
use App\Support\CheckoutBranding;
use Carbon\Carbon;
use Livewire\Attributes\On;
use Livewire\Component;

class PaymentPage extends Component
{
    public $payment;

    public $id;

    public function mount($id)
    {
        $this->id = $id;
        $this->payment = Payment::withoutGlobalScopes()->findOrFail($id);
    }

    #[On('payment-updated')]
    public function atualizar()
    {
        $this->payment = Payment::withoutGlobalScopes()->findOrFail($this->id);
    }

    public function render()
    {
        $merchantName = $this->payment->account->name ?? 'Loja';

        // pagador não está logado: busca a Config da conta dona da cobrança, sem o escopo de tenant
        $branding = CheckoutBranding::fromConfig(
            Config::withoutGlobalScopes()->where('account_id', $this->payment->account_id)->first()
        );

        return view('livewire.payment-page', [
            // tentativa de cartão em análise nunca mostra "tempo esgotado": o resultado ainda pode ser aprovado
            'expired' => $this->payment->status === StatusPaymentEnum::PENDING
                && $this->payment->card_attempt_key === null
                && Carbon::parse($this->payment->expirationDate)->isPast(),
            'logoUrl' => $branding->logoUrl,
            'merchantName' => $merchantName,
            'merchantInitial' => mb_strtoupper(mb_substr($merchantName, 0, 1)),
            'orderRef' => $this->payment->refExternal ?? mb_substr($this->payment->id, 0, 8),
        ])->layoutData(['brandCss' => $branding->cssVariables()]);
    }
}
