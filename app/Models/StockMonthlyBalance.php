<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockMonthlyBalance extends Model
{
    protected $table = 'stock_monthly_balances';

    public $timestamps = false;

    protected $fillable = [
        'source', 'period', 'warehouse', 'part_code', 'description',
        'qty', 'sale_price', 'cost_price', 'line_class',
    ];

    protected $casts = [
        'qty' => 'float',
        'sale_price' => 'float',
        'cost_price' => 'float',
    ];
}
