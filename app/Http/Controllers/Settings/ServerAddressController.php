<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateServerAddressRequest;
use App\Services\ServerAddress;
use App\Services\ServerAddressCheck;
use App\Support\ServerSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Alamat Server, for admins: the addresses on the school network and the domain on the internet.
 */
class ServerAddressController extends Controller
{
    public function edit(Request $request, ServerSettings $settings, ServerAddress $address): Response
    {
        return Inertia::render('settings/ServerAddress', [
            'lanUrls' => $address->lanUrls($request),
            'lanName' => $address->lanNameUrl($request),
            'publicUrl' => $address->publicUrl(),
            'publicMode' => $settings->publicMode(),
            'publicDomain' => $settings->savedDomain(),
            // The token itself never leaves the server: whoever has it can take over the domain.
            'hasTunnelToken' => $settings->tunnelToken() !== null,
            'tunnelService' => preg_replace('#^https?://#', '', (string) config('server.tunnel_target')),
            'directProblem' => $address->directProblem(),
            'isPackage' => (bool) config('server.is_package'),
        ]);
    }

    public function update(UpdateServerAddressRequest $request, ServerSettings $settings): RedirectResponse
    {
        $validated = $request->validated();

        $settings->savePublicAddress($validated['public_mode'], $validated['public_domain'] ?? null, $validated['tunnel_token'] ?? null);

        return back()->with('success', 'Alamat server disimpan.');
    }

    /**
     * Tries out the public address now. Takes a moment: a new domain waits for its certificate.
     */
    public function check(ServerAddressCheck $check): JsonResponse
    {
        return response()->json(['checks' => $check->run()]);
    }
}
