<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OutageReport extends Model
{
    use AcceptsOfflineSubmissions;

    protected $hidden = ['client_id'];

    protected $fillable = [
        'client_id',
        'created_at',
        'type',
        'lat',
        'lng',
        'locality',
        'note',
        'impact',
        'method',
    ];

    protected $casts = [
        'lat' => 'float',
        'lng' => 'float',
    ];

    public static function summary(?string $locality): array
    {
        $now = now();
        $counts = self::query()->whereBetween('created_at', [$now->copy()->subDay(), $now])
            ->when($locality !== null, fn ($query) => $query->whereRaw('LOWER(locality) = LOWER(?)', [trim($locality)]))
            ->selectRaw('type, COUNT(*) AS total')->groupBy('type')->pluck('total', 'type');

        return [
            'as_of' => $now->toIso8601String(),
            'hours' => 24,
            'power' => (int) ($counts['power'] ?? 0),
            'water' => (int) ($counts['water'] ?? 0),
            'notice' => 'Avisos comunitários não verificados. A ausência de avisos não confirma o funcionamento do serviço.',
        ];
    }
}
