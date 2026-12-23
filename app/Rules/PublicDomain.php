<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * A domain that can be opened from the internet: a full name, not an IP address and not a name that
 * only exists on a local network.
 */
class PublicDomain implements ValidationRule
{
    /** Endings that are never handed out on the internet, so no certificate exists for them. */
    protected const LOCAL_ENDINGS = ['local', 'localhost', 'lan', 'intranet', 'internal', 'home', 'corp', 'test', 'example', 'invalid', 'arpa', 'onion'];

    /**
     * A domain copied from the address bar, without the rest of the address.
     */
    public static function normalize(string $domain): ?string
    {
        $domain = strtolower(trim($domain));
        $domain = (string) preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $domain);
        $domain = (string) preg_replace('#[/?\#].*$#s', '', $domain);
        $domain = rtrim((string) preg_replace('#:\d+$#', '', $domain), '.');

        if ($domain !== '' && preg_match('/[^\x00-\x7F]/', $domain) && function_exists('idn_to_ascii')) {
            $domain = idn_to_ascii($domain) ?: $domain;
        }

        return $domain === '' ? null : $domain;
    }

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('Isi nama domain, misalnya ujian.sekolah.sch.id.');

            return;
        }

        if (filter_var($value, FILTER_VALIDATE_IP) !== false) {
            $fail('Isi nama domain, bukan alamat IP. Alamat IP lokal selalu terbuka tanpa diatur di sini.');

            return;
        }

        $label = '[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?';

        if (! preg_match("/^({$label}\.)+[a-z]([a-z0-9-]{0,61}[a-z0-9])$/D", $value)) {
            $fail('Tulis domain lengkap, misalnya ujian.sekolah.sch.id.');

            return;
        }

        if (in_array(substr((string) strrchr($value, '.'), 1), self::LOCAL_ENDINGS, true)) {
            $fail('Nama ini hanya berlaku di jaringan lokal. Pakai domain yang terdaftar di internet, misalnya ujian.sekolah.sch.id.');
        }
    }
}
