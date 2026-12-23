<?php

namespace App\Http\Controllers;

use App\Support\ServerProof;
use App\Support\ServerSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * What the server answers to machines about its own address, without a session.
 */
class ServerProofController extends Controller
{
    /**
     * The signature Alamat Server looks for at the public address.
     */
    public function show(string $question): Response
    {
        return $this->text(ServerProof::sign($question));
    }

    /**
     * Asked by the web server of the package before it requests an HTTPS certificate: only for the
     * domain that is filled in, so nobody can make it request certificates for theirs.
     */
    public function certificate(Request $request, ServerSettings $settings): Response
    {
        $isAllowed = $settings->publicMode() === ServerSettings::PUBLIC_DIRECT
            && strtolower((string) $request->query('domain')) === $settings->publicDomain();

        return $this->text($isAllowed ? 'ya' : 'tidak', $isAllowed ? 200 : 404);
    }

    protected function text(string $text, int $status = 200): Response
    {
        return response($text, $status)->withHeaders(['Content-Type' => 'text/plain; charset=UTF-8', 'Cache-Control' => 'no-store']);
    }
}
