<?php

namespace Modules\Biometric\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A biometric device lives on the school's own network, and "Test" / "Sync" make
 * this SERVER open a connection to whatever address is saved. Accepting 127.0.0.1,
 * a link-local address or any public IP would let an admin point the server at
 * itself or at the internet (QA BM-1), so only private-network addresses pass:
 * 10.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16 and the IPv6 unique-local range fc00::/7.
 *
 * Whether the text is an IP address at all is the job of Laravel's `ip` rule.
 */
class PrivateNetworkIp implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || filter_var($value, FILTER_VALIDATE_IP) === false) {
            return;
        }

        if (! self::isPrivate($value)) {
            $fail(__('a8.ip_must_be_private'));
        }
    }

    public static function isPrivate(string $ip): bool
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }

        if (strlen($packed) === 4) {
            $n = ip2long($ip);

            return $n !== false && (
                ($n & 0xFF000000) === 0x0A000000      // 10.0.0.0/8
                || ($n & 0xFFF00000) === 0xAC100000   // 172.16.0.0/12
                || ($n & 0xFFFF0000) === 0xC0A80000   // 192.168.0.0/16
            );
        }

        return (ord($packed[0]) & 0xFE) === 0xFC;      // fc00::/7
    }
}
