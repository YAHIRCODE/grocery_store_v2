<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Siembra la base de la demo pública: catálogo, cuentas por rol, historial de
 * ventas de los últimos 30 días y notas de proveedor de ejemplo.
 *
 * Es determinista (mt_srand) para que la demo se vea igual en cada reinicio.
 * No modifica el stock con las ventas históricas: el inventario arranca con
 * las existencias del catálogo.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $ahora = now();

        // 1. Roles y cuentas de demostración ─────────────────────────────
        $roles = [];
        foreach (['Administrador', 'Cajero', 'Almacenista'] as $nombreRol) {
            $roles[$nombreRol] = Role::firstOrCreate(['name' => $nombreRol]);
        }

        $cuentas = [
            ['email' => 'admin.demo@abarroteskaty.test', 'name' => 'Ana Demo', 'first_name' => 'Ana', 'last_name' => 'Demo', 'role' => 'Administrador', 'payroll' => 'DEMO-ADM'],
            ['email' => 'cajero.demo@abarroteskaty.test', 'name' => 'Carlos Demo', 'first_name' => 'Carlos', 'last_name' => 'Demo', 'role' => 'Cajero', 'payroll' => 'DEMO-CAJ'],
            ['email' => 'almacen.demo@abarroteskaty.test', 'name' => 'Alma Demo', 'first_name' => 'Alma', 'last_name' => 'Demo', 'role' => 'Almacenista', 'payroll' => 'DEMO-ALM'],
        ];

        /** @var array<string, Employee> $empleados */
        $empleados = [];
        foreach ($cuentas as $cuenta) {
            $user = User::firstOrCreate(
                ['email' => $cuenta['email']],
                [
                    'name' => $cuenta['name'],
                    'password' => Hash::make('demo1234'),
                    'role_id' => $roles[$cuenta['role']]->id,
                    'is_active' => true,
                ],
            );

            // Las notas, ventas y cortes se firman con el empleado del usuario:
            // sin este registro la API responde "Empleado no encontrado".
            $empleados[$cuenta['role']] = Employee::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'first_name' => $cuenta['first_name'],
                    'last_name' => $cuenta['last_name'],
                    'email' => $cuenta['email'],
                    'payroll_id' => $cuenta['payroll'],
                    'hourly_rate' => 0,
                    'is_active' => true,
                ],
            );
        }

        // 2. Catálogo desde el JSON (se conservan los ids) ───────────────
        $rutaCatalogo = database_path('seeders/data/demo_catalog.json');
        $catalogo = json_decode((string) file_get_contents($rutaCatalogo), true, 512, JSON_THROW_ON_ERROR);

        $categorias = [];
        foreach ($catalogo['categories'] as $categoria) {
            $categorias[] = [
                'id' => $categoria['id'],
                'name' => $categoria['name'],
                'description' => $categoria['description'] ?? null,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        }
        DB::table('categories')->insert($categorias);

        $proveedores = [];
        foreach ($catalogo['suppliers'] as $proveedor) {
            $proveedores[] = [
                'id' => $proveedor['id'],
                'company_name' => $proveedor['company_name'],
                'contact_name' => 'Contacto Ventas',
                'phone' => '33' . str_pad((string) $proveedor['id'], 8, '0', STR_PAD_LEFT),
                'email' => 'ventas' . $proveedor['id'] . '@proveedor-demo.mx',
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        }
        DB::table('suppliers')->insert($proveedores);

        $productos = [];
        $precios = [];
        foreach ($catalogo['products'] as $producto) {
            $productos[] = [
                'id' => $producto['id'],
                'category_id' => $producto['category_id'],
                'supplier_id' => $producto['supplier_id'],
                'name' => $producto['name'],
                'barcode' => $producto['barcode'],
                'description' => $producto['description'],
                'stock' => $producto['stock'],
                'min_stock' => $producto['min_stock'],
                'purchase_price' => $producto['purchase_price'],
                'price' => $producto['price'],
                'is_active' => true,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
            $precios[$producto['id']] = (float) $producto['price'];
        }
        DB::table('products')->insert($productos);

        $unidadesVenta = [];
        foreach ($catalogo['sale_units'] as $unidad) {
            $unidadesVenta[] = [
                'product_id' => $unidad['product_id'],
                'unit_type' => $unidad['unit_type'],
                'package_size' => $unidad['package_size'],
                'unit_price' => $unidad['unit_price'],
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        }
        DB::table('product_sale_units')->insert($unidadesVenta);

        // 3. Clientes ficticios ──────────────────────────────────────────
        $clientes = [
            ['first_name' => 'María', 'last_name' => 'López', 'phone' => '3312345678', 'email' => 'maria.lopez@example.mx', 'credit_limit' => 500],
            ['first_name' => 'José', 'last_name' => 'Ramírez', 'phone' => '3312345679', 'email' => 'jose.ramirez@example.mx', 'credit_limit' => 800],
            ['first_name' => 'Lucía', 'last_name' => 'Hernández', 'phone' => '3312345680', 'email' => 'lucia.hernandez@example.mx', 'credit_limit' => 1000],
            ['first_name' => 'Pedro', 'last_name' => 'Martínez', 'phone' => '3312345681', 'email' => 'pedro.martinez@example.mx', 'credit_limit' => 0],
        ];
        foreach ($clientes as &$cliente) {
            $cliente['created_at'] = $ahora;
            $cliente['updated_at'] = $ahora;
        }
        unset($cliente);
        DB::table('clients')->insert($clientes);

        // 4. Historial de ventas de los últimos 30 días (sin contar hoy) ─
        mt_srand(2026);
        $cajero = $empleados['Cajero'];
        $idsProductos = array_keys($precios);
        $totalProductos = count($idsProductos);
        $hoy = Carbon::today();

        for ($diasAtras = 30; $diasAtras >= 1; $diasAtras--) {
            $dia = $hoy->copy()->subDays($diasAtras);

            $ventasDelDia = [];
            $efectivoDelDia = 0.0;
            $numeroVentas = mt_rand(6, 14);

            for ($venta = 0; $venta < $numeroVentas; $venta++) {
                $saleGroupId = (string) Str::uuid();
                $renglones = mt_rand(1, 4);

                for ($renglon = 0; $renglon < $renglones; $renglon++) {
                    $productoId = $idsProductos[mt_rand(0, $totalProductos - 1)];
                    $cantidad = mt_rand(1, 3);
                    $precio = $precios[$productoId];
                    $total = round($cantidad * $precio, 2);

                    // Efectivo 60%, tarjeta 25%, transferencia 15%.
                    $azar = mt_rand(1, 100);
                    $metodo = $azar <= 60 ? 'cash' : ($azar <= 85 ? 'card' : 'transfer');

                    $hora = $dia->copy()->setTime(mt_rand(8, 21), mt_rand(0, 59), mt_rand(0, 59));

                    $ventasDelDia[] = [
                        'sale_group_id' => $saleGroupId,
                        'product_id' => $productoId,
                        // Se completa cuando ya existe la caja del día.
                        'cash_register_id' => null,
                        'quantity' => $cantidad,
                        'unit_type' => 'unit',
                        'unit_price' => $precio,
                        'total_price' => $total,
                        'employee_id' => $cajero->id,
                        'client_id' => null,
                        'payment_method' => $metodo,
                        'card_reference' => null,
                        // Cada renglón lleva su propio importe en el campo del
                        // método de pago y 0 en los demás.
                        'cash_amount' => $metodo === 'cash' ? $total : 0,
                        'card_amount' => $metodo === 'card' ? $total : 0,
                        'transfer_amount' => $metodo === 'transfer' ? $total : 0,
                        'change_amount' => 0,
                        'status' => 'completed',
                        'created_at' => $hora,
                        'updated_at' => $hora,
                    ];

                    if ($metodo === 'cash') {
                        $efectivoDelDia += $total;
                    }
                }
            }

            $apertura = $dia->copy()->setTime(8, 0, 0);
            $cierre = $dia->copy()->setTime(21, 0, 0);
            $esperado = round(500 + $efectivoDelDia, 2);

            $cajaId = DB::table('cash_registers')->insertGetId([
                'employee_id' => $cajero->id,
                'opening_cash' => 500,
                'expected_cash' => $esperado,
                'actual_cash' => $esperado,
                'opened_at' => $apertura,
                'closed_at' => $cierre,
                'created_at' => $apertura,
                'updated_at' => $cierre,
            ]);

            foreach ($ventasDelDia as &$ventaDelDia) {
                $ventaDelDia['cash_register_id'] = $cajaId;
            }
            unset($ventaDelDia);

            DB::table('sales')->insert($ventasDelDia);
        }

        // 5. Notas de proveedor de ejemplo ───────────────────────────────
        $almacenista = $empleados['Almacenista'];

        // Nota pendiente de Coca-Cola (proveedor 6) para hoy.
        $totalPendiente = round(80 * 35 + 12 * 23.60 + 24 * 15.75, 2);
        $notaPendienteId = DB::table('supplier_notes')->insertGetId([
            'supplier_id' => 6,
            'total_amount' => $totalPendiente,
            'status' => 'pending',
            'observations' => null,
            'delivery_date' => $hoy->toDateString(),
            'reminders' => 'Entrega semanal de Coca-Cola. Prueba el botón "Probar con ticket de ejemplo".',
            'created_by' => $almacenista->id,
            'confirmed_by' => null,
            'confirmed_at' => null,
            'paid_by' => null,
            'paid_at' => null,
            'created_at' => $ahora,
            'updated_at' => $ahora,
        ]);

        $detallesPendientes = [
            ['product_id' => 25, 'quantity_agreed' => 80, 'price_agreed' => 35],
            ['product_id' => 22, 'quantity_agreed' => 12, 'price_agreed' => 23.60],
            ['product_id' => 24, 'quantity_agreed' => 24, 'price_agreed' => 15.75],
        ];
        foreach ($detallesPendientes as $detalle) {
            DB::table('supplier_note_details')->insert([
                'supplier_note_id' => $notaPendienteId,
                'product_id' => $detalle['product_id'],
                'quantity_agreed' => $detalle['quantity_agreed'],
                'quantity_received' => null,
                'price_agreed' => $detalle['price_agreed'],
                'discount' => 0,
                'is_gift' => false,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        }

        // Nota confirmada de Sabritas (proveedor 7) de hace 7 días.
        $haceSieteDias = $hoy->copy()->subDays(7);
        $totalConfirmada = round(10 * 20 + 8 * 20, 2);
        $notaConfirmadaId = DB::table('supplier_notes')->insertGetId([
            'supplier_id' => 7,
            'total_amount' => $totalConfirmada,
            'status' => 'confirmed',
            'observations' => 'Nota de ejemplo ya confirmada.',
            'delivery_date' => $haceSieteDias->toDateString(),
            'reminders' => null,
            'created_by' => $almacenista->id,
            'confirmed_by' => $almacenista->id,
            'confirmed_at' => $haceSieteDias->copy()->setTime(10, 30, 0),
            'paid_by' => null,
            'paid_at' => null,
            'created_at' => $haceSieteDias->copy()->setTime(9, 0, 0),
            'updated_at' => $haceSieteDias->copy()->setTime(10, 30, 0),
        ]);

        $detallesConfirmados = [
            ['product_id' => 41, 'quantity' => 10, 'price' => 20],
            ['product_id' => 42, 'quantity' => 8, 'price' => 20],
        ];
        foreach ($detallesConfirmados as $detalle) {
            DB::table('supplier_note_details')->insert([
                'supplier_note_id' => $notaConfirmadaId,
                'product_id' => $detalle['product_id'],
                'quantity_agreed' => $detalle['quantity'],
                'quantity_received' => $detalle['quantity'],
                'price_agreed' => $detalle['price'],
                'discount' => 0,
                'is_gift' => false,
                'created_at' => $haceSieteDias->copy()->setTime(9, 0, 0),
                'updated_at' => $haceSieteDias->copy()->setTime(10, 30, 0),
            ]);
        }

        // 6. Claves del ticket ya aprendidas para Coca-Cola (proveedor 6) ─
        DB::table('product_supplier_codes')->insert([
            ['supplier_id' => 6, 'product_id' => 25, 'code' => 'CC2.50LRTP8', 'units_per_package' => 8, 'created_at' => $ahora, 'updated_at' => $ahora],
            ['supplier_id' => 6, 'product_id' => 22, 'code' => 'CC1.25LNRP12', 'units_per_package' => 12, 'created_at' => $ahora, 'updated_at' => $ahora],
            ['supplier_id' => 6, 'product_id' => 24, 'code' => 'CC235MLNRL24', 'units_per_package' => 24, 'created_at' => $ahora, 'updated_at' => $ahora],
        ]);

        // 7. Resumen ─────────────────────────────────────────────────────
        $this->command?->info('Demo sembrada correctamente.');
        $this->command?->info('  Catálogo: ' . count($productos) . ' productos, ' . count($proveedores) . ' proveedores y ' . count($clientes) . ' clientes.');
        $this->command?->info('  Historial: ventas de los últimos 30 días en 30 cajas cerradas.');
        $this->command?->info('  Cuentas de la demo (contraseña: demo1234):');
        foreach ($cuentas as $cuenta) {
            $this->command?->info('   - ' . $cuenta['role'] . ': ' . $cuenta['email']);
        }
    }
}
