<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyInternalSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = $request->header('X-Internal-Secret');

        if (!$secret || $secret !== config('services.node.secret')) {
            return response()->json([
                'message' => 'Invalid internal secret',
            ], 401);
        }

        return $next($request);
    }
}
