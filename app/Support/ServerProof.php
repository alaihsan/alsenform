<?php

namespace App\Support;

/**
 * Proves that an address leads to this very server and not to another one: the server signs a
 * question only it can sign, and Alamat Server compares the answer that came back over the internet.
 */
class ServerProof
{
    public const QUESTION_LENGTH = 32;

    public static function sign(string $question): string
    {
        return hash_hmac('sha256', "server-address|{$question}", (string) config('app.key'));
    }
}
