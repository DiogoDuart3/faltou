<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OutageComment extends Model
{
    use AcceptsOfflineSubmissions;

    protected $hidden = ['client_id'];

    protected $fillable = [
        'client_id',
        'created_at',
        'type',
        'text',
    ];
}
