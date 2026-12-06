<div class="flex flex-col flex-1 overflow-hidden">

    <div class="px-5 pt-5 pb-4 bg-[var(--header-bg)] border-b border-[color:var(--header-line)] flex items-center gap-2.5">
        @if ($logoUrl)
            <img src="{{ $logoUrl }}" alt="{{ $merchantName }}" class="h-10 w-auto max-w-[140px] object-contain flex-shrink-0">
        @else
            <div class="w-8 h-8 rounded-lg bg-[var(--brand)] flex items-center justify-center text-[color:var(--brand-on)] font-bold text-sm flex-shrink-0">
                {{ $merchantInitial }}
            </div>
        @endif
        <div class="min-w-0">
            <div class="text-[13px] font-semibold text-[color:var(--header-text)] whitespace-nowrap overflow-hidden text-ellipsis">{{ $merchantName }}</div>
            <div class="text-xs text-[color:var(--header-muted)]">Pedido #{{ $orderRef }}</div>
        </div>
    </div>

    @if ($payment->status === App\Enums\StatusPaymentEnum::PENDING)
        <div wire:poll.5s="atualizar" class="flex flex-col flex-1 overflow-hidden">
    @else
        <div class="flex flex-col flex-1 overflow-hidden">
    @endif
        @if ($payment->status === App\Enums\StatusPaymentEnum::PAID)
            <livewire:payment-status-paid :redirect-url="$payment->redirect_url" :amount="$payment->amount" :paid-at="$payment->paymentDate"
                :is-card="$payment->payment_method === App\Enums\PaymentMethodEnum::CREDIT_CARD"
                :card-brand="$payment->card_brand" :card-last-four="$payment->card_last_four" :installments="$payment->installments" />
        @elseif (!in_array($payment->status, [
                App\Enums\StatusPaymentEnum::PENDING,
                App\Enums\StatusPaymentEnum::PAID,
            ]))
            <livewire:payment-status-canceled :status="$payment->status" />
        @elseif ($expired)
            {{-- vencida e ainda PENDING: o agendador cancela em seguida; a tela já avisa (o polling segue e vira PAID se houver pagamento) --}}
            <livewire:payment-status-canceled :status="App\Enums\StatusPaymentEnum::CANCELED" />
        @elseif ($payment->status === App\Enums\StatusPaymentEnum::PENDING)
            <livewire:payment-status-pending :payment-id="$payment->id" :qr-code="$payment->qrCode" :copy-paste="$payment->copyPaste" :amount="$payment->amount" />
        @endif
    </div>
</div>
