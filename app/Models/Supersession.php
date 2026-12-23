<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Supersession extends Model
{
    protected $fillable = [
        'from_part',
        'to_part',
        'code',
        'concat',
        'qty0',
        'qty1',
        'len',
        'validity',
        'source',
        'input',
    ];

    public function cCode(): BelongsTo
    {
        return $this->belongsTo(CCode::class, 'code', 'code');
    }
}
