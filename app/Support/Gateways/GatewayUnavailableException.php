<?php

namespace App\Support\Gateways;

use App\Enums\GatewayEnum;
use Illuminate\Http\Client\ConnectionException;
use RuntimeException;
use Throwable;

/** Falha de infra do gateway (conexão, timeout, 5xx, 429, charge failed sem QR): habilita o failover. */
class GatewayUnavailableException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?GatewayEnum $gateway = null,
        public readonly ?int $httpStatus = null,
        public readonly mixed $body = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * O pedido pode ter chegado ao provedor e ainda estar sendo processado? Aí uma busca "não achei" não prova nada:
     * a cobrança pode nascer depois dela. Vale para timeout/conexão cortada e para 502/504/52x (quem respondeu foi um
     * intermediário). Só DNS, conexão recusada e falha de TLS (cURL 6, 7, 35) garantem que nada foi enviado.
     */
    public function chargeMayBeInFlight(): bool
    {
        if ($this->getPrevious() instanceof ConnectionException) {
            return ! preg_match('/cURL error (6|7|35)\b/', $this->getPrevious()->getMessage());
        }

        return in_array($this->httpStatus, [502, 504], true) || ($this->httpStatus >= 520 && $this->httpStatus <= 527);
    }
}
