<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Override;

class Transaction extends Model
{
    public const NEXT_STATUS = [
        'pending' => ['diterima', 'ditolak'],
        'diterima' => ['diproses'],
        'diproses' => ['siap_diambil'],
        'siap_diambil' => ['selesai'],
    ];

    public const CLOSED_STATUS = ['selesai', 'ditolak', 'dibatalkan'];

    protected $fillable = [
        'user_id',
        'order_code',
        'total_price',
        'order_status',
        'payment_method',
        'payment_status',
        'payment_proof',
        'notes',
        'reject_reason',
    ];

    protected $hidden = ['payment_proof'];

    protected $appends = ['has_payment_proof'];

    #[Override]
    protected function casts(): array
    {
        return [
            'total_price' => 'float',
        ];
    }

    public function getHasPaymentProofAttribute(): bool
    {
        return ! empty($this->payment_proof);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function details(): HasMany
    {
        return $this->hasMany(TransactionDetail::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }
}
