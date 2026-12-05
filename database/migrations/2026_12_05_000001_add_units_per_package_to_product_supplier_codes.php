<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// El proveedor factura por caja (ej. "CC2.50LRTP8" = caja de 8 botellas) y el
// inventario se lleva por pieza: cada clave recuerda cuántas piezas trae su caja.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_supplier_codes', function (Blueprint $table) {
            $table->unsignedSmallInteger('units_per_package')->default(1)->after('code');
        });
    }

    public function down(): void
    {
        Schema::table('product_supplier_codes', function (Blueprint $table) {
            $table->dropColumn('units_per_package');
        });
    }
};
