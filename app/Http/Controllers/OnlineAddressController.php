<?php

namespace App\Http\Controllers;

use App\Services\CloudflareTunnel;
use App\Services\OnlineAddress;
use App\Services\ServerAddress;
use App\Support\ServerSettings;
use Illuminate\Http\JsonResponse;

class OnlineAddressController extends Controller
{
    /**
     * The current address of the server on the internet, for the top bar of admins and teachers:
     * asked again by their pages every half minute, so a new address shows by itself.
     */
    public function __invoke(OnlineAddress $onlineAddress, ServerAddress $address, ServerSettings $settings, CloudflareTunnel $tunnel): JsonResponse
    {
        $publicUrl = $address->publicUrl();

        // The school's own domain never changes, so it goes before the address of a quick tunnel.
        if ($publicUrl !== null) {
            $isClosed = $settings->publicMode() === ServerSettings::PUBLIC_CLOUDFLARE && $tunnel->status()['state'] !== CloudflareTunnel::CONNECTED;

            return response()->json(['configured' => true, 'url' => $isClosed ? null : $publicUrl, 'isPermanent' => true]);
        }

        return response()->json([
            // Without a tunnel the server is for the school network only: nothing to show.
            'configured' => $onlineAddress->isConfigured(),
            'url' => $onlineAddress->url(),
        ]);
    }
}
