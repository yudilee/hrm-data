<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockOutboundLine extends Model
{
    protected $table = 'stock_outbound_lines';

    public $timestamps = false;

    protected $fillable = [
        'source', 'invoice_no', 'invoice_date', 'doc_date', 'job_no', 'voucher_no',
        'part_code', 'description', 'qty', 'price_unit', 'discount', 'fifo_cost',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'doc_date' => 'date',
        'qty' => 'float',
        'price_unit' => 'float',
        'discount' => 'float',
        'fifo_cost' => 'float',
    ];
}
