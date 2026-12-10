<?php

namespace App\Http\Middleware;

use App\Models\MachineApiCredential;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class MachineTokenMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();
        if (!is_string($token) || !preg_match('/^vm_(\d+)_([a-f0-9]{64})$/', $token, $parts)) {
            return response()->json(['message' => 'A machine token is required.'], 401);
        }
        $credential = MachineApiCredential::where('vending_machine_id', $parts[1])
            ->where('token_prefix', substr($parts[2], 0, 16))->first();
        if (!$credential || $credential->revoked_at || !hash_equals($credential->token_hash, hash('sha256', $token))) {
            return response()->json(['message' => 'Machine token is invalid or revoked.'], 401);
        }
        if (RateLimiter::tooManyAttempts('machine-stock:'.$credential->id, 60)) {
            return response()->json(['message' => 'Too many machine requests.'], 429);
        }
        RateLimiter::hit('machine-stock:'.$credential->id, 60);
        $request->attributes->set('machine_credential', $credential);
        return $next($request);
    }
}
