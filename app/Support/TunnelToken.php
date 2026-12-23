<?php

namespace App\Support;

/**
 * The token of a Cloudflare Tunnel: base64 of a small JSON object with the account ("a"), the
 * tunnel ("t") and its secret ("s"). Cloudflare shows it inside a command, which people copy whole.
 */
class TunnelToken
{
    /**
     * The token in a pasted text, or null when there is none.
     */
    public static function find(string $text): ?string
    {
        preg_match_all('/[A-Za-z0-9+\/_-]{40,}={0,2}/', $text, $matches);

        foreach ($matches[0] as $candidate) {
            $contents = json_decode((string) base64_decode(strtr($candidate, '-_', '+/'), true), true);

            if (is_array($contents) && isset($contents['a'], $contents['t'], $contents['s'])) {
                return $candidate;
            }
        }

        return null;
    }
}
