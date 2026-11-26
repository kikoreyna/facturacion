<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['number', 'client_id', 'tariff_list_id', 'currency', 'issued_at', 'due_at', 'subtotal', 'discount_amount', 'tax_rate', 'tax', 'total', 'status', 'notes', 'sent_at', 'paid_at', 'cancelled_at', 'cancellation_reason'])]
class Invoice extends Model
{
    public const ISSUED = 'issued';

    public const SENT = 'sent';

    public const PAID = 'paid';

    public const CANCELLED = 'cancelled';

    public const STATUS_LABELS = [
        self::ISSUED => 'Emitida',
        self::SENT => 'Enviada a cobro',
        self::PAID => 'Pagada',
        self::CANCELLED => 'Cancelada',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'date',
            'due_at' => 'date',
            'sent_at' => 'datetime',
            'paid_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
            'cancelled_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function tariffList(): BelongsTo
    {
        return $this->belongsTo(TariffList::class);
    }

    public function serviceOrders(): HasMany
    {
        return $this->hasMany(ServiceOrder::class);
    }
}
