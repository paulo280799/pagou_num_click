<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Guarda contra SSRF nas URLs que o SERVIDOR chama a pedido de uma conta (webhook de saída): só destinos públicos.
 * `tenancy.allow_private_webhook_urls` libera a rede local em dev e testes.
 */
class PublicUrl
{
    /** Faixas que nunca são um destino na internet (privadas, loopback, link-local/metadados, CGNAT, reservadas). */
    private const BLOCKED = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24',
        '192.168.0.0/16', '198.18.0.0/15', '224.0.0.0/4', '240.0.0.0/4',
        '::/128', '::1/128', '::ffff:0:0/96', '64:ff9b::/96', 'fc00::/7', 'fe80::/10', 'ff00::/8',
    ];

    /**
     * IP público em que a URL pode ser chamada; null = recusada (esquema, host que não resolve, ou QUALQUER endereço
     * interno). Quem chama deve conectar exatamente neste IP, para o DNS não mudar entre a checagem e o envio.
     */
    public static function publicIp(string $url): ?string
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = trim($parts['host'] ?? '', '[]');

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : self::resolve($host);

        foreach ($ips as $ip) {
            if (IpUtils::checkIp($ip, self::BLOCKED)) {
                return null;
            }
        }

        return $ips[0] ?? null;
    }

    public static function privateAllowed(): bool
    {
        return (bool) config('tenancy.allow_private_webhook_urls');
    }

    /** @return list<string> */
    private static function resolve(string $host): array
    {
        $v4 = gethostbynamel($host) ?: [];
        $v6 = array_column(@dns_get_record($host, DNS_AAAA) ?: [], 'ipv6');

        return array_values(array_merge($v4, $v6));
    }
}
