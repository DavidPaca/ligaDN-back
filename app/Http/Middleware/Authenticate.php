<?php

namespace App\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;

class Authenticate extends Middleware
{
    /**
     * Get the path the user should be redirected to when they are not authenticated.
     */
    protected function redirectTo(Request $request): ?string
    {
        // Esta app es solo API (no hay página de login en Laravel): sin token se responde 401 en JSON,
        // aunque la petición no envíe el header Accept: application/json.
        return null;
    }
}
