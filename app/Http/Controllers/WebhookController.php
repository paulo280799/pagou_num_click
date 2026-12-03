<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\Config;
use App\Models\Payment;
use App\Support\PublicUrl;
use App\Enums\StatusPaymentEnum;
use Carbon\Carbon;

class WebhookController extends Controller
{
    private array $retryIntervals = [60, 300, 600, 1800, 3600]; // 60s, 5min, 10min, 30min, 1h

    function __construct(private Payment $payment){}

    public function index(){

        $payments = $this->payment->withoutGlobalScopes()->where('is_notified', false)->where('status','!=', StatusPaymentEnum::PENDING)->get();

        foreach ($payments as $payment) {
            $this->attemptNotification($payment);
        }

    }

    private function attemptNotification($payment)
    {
        \App\Support\TenantContext::tagLogs($payment->account_id);

        if (!$payment->notification_url) {
            Log::warning("Pagamento {$payment->id} sem URL de notificação.");
            return;
        }

        if ($payment->notification_attempts >= count($this->retryIntervals)) {
            Log::error("Tentativas de notificação esgotadas para pagamento {$payment->id}.");
            return;
        }

        $attempt = $payment->notification_attempts;
        $lastAttempt = $payment->last_notification_attempt ? Carbon::parse($payment->last_notification_attempt) : null;
        $nextAttemptTime = $lastAttempt
            ? $lastAttempt->addSeconds($this->retryIntervals[$attempt])
            : now();

        if ($nextAttemptTime->isFuture()) {
            return;
        }
        
        // segredo DA CONTA dona do pagamento: um cliente nunca recebe o segredo de outro
        $secret = Config::withoutGlobalScopes()->where('account_id', $payment->account_id)->first()?->webhookSecret();

        $body = json_encode(['payment_id' => $payment->refExternal, 'status' => $payment->status]);

        $options = ['allow_redirects' => false]; // um redirecionamento poderia levar a um destino interno

        if (! PublicUrl::privateAllowed()) {
            $ip = PublicUrl::publicIp($payment->notification_url);

            if ($ip === null) {
                Log::error("Notificação recusada: a URL não aponta para um endereço público; pagamento {$payment->id}.");
                $this->registerFailure($payment);

                return;
            }

            // conecta no IP que acabou de ser conferido
            $url = parse_url($payment->notification_url);
            $port = $url['port'] ?? (strtolower($url['scheme']) === 'https' ? 443 : 80);
            $options['curl'] = [CURLOPT_RESOLVE => ["{$url['host']}:{$port}:{$ip}"]];
        }

        try {
            $response = Http::timeout(10)->withOptions($options)->withHeaders($secret === null ? [] : [
                'X-Webhook-Secret' => $secret,
                // assinatura do corpo exatamente como enviado
                'X-Webhook-Signature' => 'sha256='.hash_hmac('sha256', $body, $secret),
            ])->withBody($body, 'application/json')->post($payment->notification_url);
        } catch (ConnectionException $e) {
            // URL inalcançável não pode travar a notificação dos demais pagamentos
            Log::error("Erro de conexão ao notificar o pagamento {$payment->id}: {$e->getMessage()}");
            $this->registerFailure($payment);
            return;
        }

        if ($response->successful()) {
            info("Notificação enviada com sucesso para o pagamento {$payment->id}.");
            $payment->update([
                'is_notified' => true
            ]);
        } else {
            Log::error("Erro ao notificar o pagamento {$payment->id}: HTTP {$response->status()}");
            $this->registerFailure($payment);
        }
    }

    private function registerFailure(Payment $payment): void
    {
        $payment->update([
            'notification_attempts' => $payment->notification_attempts + 1,
            'last_notification_attempt' => now(),
        ]);
    }
}
