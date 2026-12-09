<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductSaleUnit extends Model
{
    protected $fillable = ['product_id', 'unit_type', 'package_size', 'unit_price'];

    /**
     * La app móvil solo ofrece "por paquete" si el servidor manda esto: los
     * servidores anteriores cobraban el paquete al precio de una pieza.
     */
    protected $appends = ['sale_supported'];

    public function getSaleSupportedAttribute(): bool
    {
        return $this->unit_type === 'weight' || $this->package_size >= 1;
    }

    protected function casts(): array
    {
        return [
            'package_size' => 'integer',
            'unit_price' => 'decimal:2',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
