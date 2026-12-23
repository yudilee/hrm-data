<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CustomLabourCode extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'model_prefix',
        'group_name',
        'labour_key',
        'code',
        'description',
        'time_hours',
        'created_by_user_id',
        'created_by_name',
        'source',
        'odoo_job_card_ref',
    ];

    protected function casts(): array
    {
        return [
            'time_hours' => 'float',
        ];
    }

    public function scopeOfPrefix(Builder $query, string $prefix): Builder
    {
        return $query->where('model_prefix', strtoupper(trim($prefix)));
    }

    /**
     * Extract the exact 6-character alphanumeric uppercase model prefix from a
     * chassis number or prefix string. Returns null if fewer than 6 chars remain.
     */
    public static function extractPrefix(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }

        $clean = strtoupper((string) preg_replace('/[^a-zA-Z0-9]/', '', $input));

        if (strlen($clean) < 6) {
            return null;
        }

        return substr($clean, 0, 6);
    }
}
