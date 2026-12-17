<?php

namespace App\Models;

use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

trait AcceptsOfflineSubmissions
{
    public static function submit(array $attributes): static
    {
        $clientId = $attributes['client_id'] ?? null;
        if (isset($attributes['created_ms'])) {
            $submitted = Carbon::createFromTimestampMs($attributes['created_ms'], config('app.timezone'));
            if ($submitted->lte(now()->subDay()) || $submitted->gt(now()->addMinutes(5))) {
                throw ValidationException::withMessages(['created_ms' => 'A data do envio não é válida.']);
            }
            // Offline time counts towards the 24-hour publication window.
            $attributes['created_at'] = $submitted->min(now());
        }
        unset($attributes['created_ms'], $attributes['client_id']);

        return $clientId
            ? static::firstOrCreate(['client_id' => $clientId], $attributes)
            : static::create($attributes);
    }
}
