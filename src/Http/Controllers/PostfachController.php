<?php

declare(strict_types=1);

namespace ITHilbert\Alerts\Http\Controllers;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use ITHilbert\Alerts\Contracts\Postfach;
use ITHilbert\Alerts\Domain\PostfachNachricht;

/** Abholen des Postfachs per HTTP (Bearer-Token). Ohne konfigurierten Token ist die Route aus. */
final class PostfachController
{
    public function abholen(Request $request, Postfach $postfach, Repository $config): JsonResponse
    {
        $erwartet = trim((string) $config->get('alerts.postfach.token'));
        abort_if($erwartet === '', 404);

        if (! hash_equals($erwartet, (string) $request->bearerToken())) {
            return new JsonResponse(['message' => 'Nicht angemeldet.'], 401, ['WWW-Authenticate' => 'Bearer']);
        }

        return new JsonResponse([
            'nachrichten' => array_map(static fn (PostfachNachricht $n): array => $n->toArray(), $postfach->abholen()),
        ]);
    }
}
