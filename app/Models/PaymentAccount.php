<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Override;

class PaymentAccount extends Model
{
    protected $fillable = [
        'type',
        'name',
        'account_number',
        'account_holder',
        'qris_image',
        'is_active',
    ];

    protected $hidden = ['qris_image'];

    protected $appends = ['qris_image_url'];

    #[Override]
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function getQrisImageUrlAttribute(): ?string
    {
        if (! $this->qris_image) {
            return null;
        }

        return str_starts_with($this->qris_image, 'http')
            ? $this->qris_image
            : Storage::disk('public')->url($this->qris_image);
    }
}
