<?php

namespace App\Mcp;

use App\Models\OutageReport;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class AgentAccess
{
    private const SCOPE = 'summaries:read';

    private const TTL = 900;

    public function register(Request $request): JsonResponse
    {
        if (! $request->isJson() || $request->input('type') !== 'anonymous'
            || $request->input('scope', self::SCOPE) !== self::SCOPE) {
            return response()->json(['error' => 'Only anonymous summaries:read access is available.'], 422);
        }

        $expires = now()->timestamp + self::TTL;

        return response()->json([
            'registration_type' => 'anonymous',
            'access_token' => Crypt::encryptString(self::SCOPE.'|'.$expires),
            'token_type' => 'Bearer',
            'scope' => self::SCOPE,
            'expires_in' => self::TTL,
        ])->header('Cache-Control', 'no-store');
    }

    private function accepts(?string $token): bool
    {
        if (! $token || strlen($token) > 1024) {
            return false;
        }
        try {
            $parts = explode('|', Crypt::decryptString($token));
        } catch (DecryptException) {
            return false;
        }

        return count($parts) === 2 && $parts[0] === self::SCOPE
            && ctype_digit($parts[1]) && (int) $parts[1] > now()->timestamp;
    }

    public function summaries(Request $request): JsonResponse
    {
        if (! $this->accepts($request->bearerToken())) {
            return response()->json(['error' => 'invalid_token'], 401)
                ->header('WWW-Authenticate', 'Bearer realm="Faltou", scope="'.self::SCOPE.'"')
                ->header('Cache-Control', 'no-store');
        }
        $data = validator($request->all(), [
            'localities' => ['bail', 'required', 'array', 'list', 'max:5'],
            'localities.*' => ['required', 'string', 'max:120', 'distinct:ignore_case'],
        ]);
        if ($data->fails()) {
            return response()->json($data->errors(), 422);
        }

        $results = array_map(fn (string $name) => [
            'locality' => $name,
            'summary' => OutageReport::summary($name),
        ], $data->validated()['localities']);

        return response()->json(['results' => $results])->header('Cache-Control', 'no-store');
    }
}
