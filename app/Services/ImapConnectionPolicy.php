<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\HttpFoundation\IpUtils;

class ImapConnectionPolicy
{
    public static function normalizeHost(string $host): ?string
    {
        $host = strtolower(trim($host));
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $ip = filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6);

            return $ip === false ? null : inet_ntop(inet_pton($ip));
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return inet_ntop(inet_pton($host));
        }

        $host = str_ends_with($host, '.') ? substr($host, 0, -1) : $host;

        return filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) ?: null;
    }

    /** @return array{peer: string, addresses: non-empty-list<string>} */
    public function resolve(string $host, int $port): array
    {
        $peer = self::normalizeHost($host);
        if ($peer === null || $port < 1 || $port > 65535) {
            throw new RuntimeException('Geçerli bir IMAP sunucusu ve portu belirt.');
        }

        $addresses = filter_var($peer, FILTER_VALIDATE_IP) ? [$peer] : $this->lookup($peer);
        if ($addresses === []) {
            throw new RuntimeException('IMAP sunucusunun adresi çözümlenemedi.');
        }

        $allowed = $this->isAllowed($peer, $port);
        foreach ($addresses as $address) {
            if (! filter_var($address, FILTER_VALIDATE_IP) || (! $allowed && ! $this->isPublic($address))) {
                throw new RuntimeException('İç ağ veya özel amaçlı IMAP adreslerine erişim engellendi. Güvenilen sunucular IMAP_ALLOWED_ENDPOINTS ile tanımlanabilir.');
            }
        }

        return ['peer' => $peer, 'addresses' => $addresses];
    }

    /** @return list<string> */
    protected function lookup(string $host): array
    {
        $results = @socket_addrinfo_lookup($host, null, ['ai_socktype' => SOCK_STREAM]);
        $addresses = [];
        foreach ($results ?: [] as $result) {
            $address = socket_addrinfo_explain($result)['ai_addr'];
            $ip = $address['sin_addr'] ?? $address['sin6_addr'] ?? null;
            if ($ip !== null) {
                $addresses[] = $ip;
            }
        }

        return array_values(array_unique($addresses));
    }

    private function isAllowed(string $host, int $port): bool
    {
        foreach (config('imap-connections.allowed_endpoints', []) as $endpoint) {
            if (preg_match('/^(\[[^\]]+\]|[^:]+):([0-9]+)$/D', $endpoint, $parts)
                && (int) $parts[2] === $port && self::normalizeHost($parts[1]) === $host) {
                return true;
            }
        }

        return false;
    }

    private function isPublic(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) !== false
            && ! IpUtils::checkIp($ip, [...IpUtils::PRIVATE_SUBNETS, '224.0.0.0/4', 'ff00::/8']);
    }
}
