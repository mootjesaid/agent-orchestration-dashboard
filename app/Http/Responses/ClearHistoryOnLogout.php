<?php

namespace App\Http\Responses;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Fortify\Http\Responses\LogoutResponse;
use Symfony\Component\HttpFoundation\Response;

class ClearHistoryOnLogout extends LogoutResponse
{
    /**
     * Deliver the history-clear flag on a fresh page even after an asset rebuild.
     *
     * @param  Request  $request
     */
    public function toResponse($request): Response
    {
        Inertia::clearHistory();

        $response = parent::toResponse($request);

        return $response instanceof RedirectResponse ? Inertia::location($response) : $response;
    }
}
