<?php

namespace App\Http\Requests\Concerns;

use App\Rules\PublicDomain;
use App\Services\ServerAddress;
use App\Support\ServerSettings;
use App\Support\TunnelToken;
use Closure;
use Illuminate\Validation\Rule;

/**
 * How the server is opened from the internet, asked by the installer and by Alamat Server.
 */
trait ValidatesPublicAddress
{
    /**
     * What is pasted is tidied first: a domain copied from the address bar, and the whole command
     * Cloudflare shows instead of only its token.
     */
    protected function preparePublicAddress(): void
    {
        $domain = $this->input('public_domain');
        $token = $this->input('tunnel_token');

        $this->merge([
            'public_domain' => is_string($domain) ? PublicDomain::normalize($domain) : $domain,
            'tunnel_token' => is_string($token) && trim($token) !== '' ? (TunnelToken::find($token) ?? trim($token)) : null,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function publicAddressRules(): array
    {
        return [
            'public_mode' => [
                'required',
                'string',
                Rule::in(ServerSettings::PUBLIC_MODES),
                function (string $attribute, mixed $value, Closure $fail): void {
                    $problem = $value === ServerSettings::PUBLIC_DIRECT ? app(ServerAddress::class)->directProblem() : null;

                    if ($problem !== null) {
                        $fail($problem);
                    }
                },
            ],
            'public_domain' => ['nullable', Rule::requiredIf(fn (): bool => $this->input('public_mode') !== ServerSettings::PUBLIC_OFF), 'string', 'max:253', new PublicDomain],
            'tunnel_token' => [
                'nullable',
                Rule::requiredIf(fn (): bool => $this->input('public_mode') === ServerSettings::PUBLIC_CLOUDFLARE && app(ServerSettings::class)->tunnelToken() === null),
                'string',
                'max:2000',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || TunnelToken::find($value) !== $value) {
                        $fail('Token ini tidak dikenali. Salin seluruh perintah atau token dari halaman tunnel di Cloudflare.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function publicAddressMessages(): array
    {
        return [
            'public_domain.required' => 'Isi domain yang dipakai, misalnya ujian.sekolah.sch.id.',
            'tunnel_token.required' => 'Tempel token tunnel dari Cloudflare.',
        ];
    }
}
