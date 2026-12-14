<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One line on an invoice. `amount` is the extended amount (qty × unit).
 */
class InvoiceItem extends Model
{
    protected $fillable = ['invoice_id', 'description', 'qty', 'unit_amount', 'amount'];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:2',
            'unit_amount' => 'decimal:2',
            'amount' => 'decimal:2',
        ];
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }
}
