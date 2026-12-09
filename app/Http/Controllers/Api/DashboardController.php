<?php

namespace App\Http\Controllers\Api;

use App\Support\BusinessDay;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Sale;
use App\Models\Product;
use App\Models\Client;
use App\Models\ClientDebt;
use App\Models\Category;
use App\Models\SupplierDebt;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index()
    {
        // 1. Estadísticas básicas.
        // Se cuentan TICKETS únicos (sale_group_id), no líneas: un ticket
        // con 3 productos es UNA venta, no tres.
        // El filtro status=completed excluye las ventas canceladas: sin él,
        // una devolución seguiría contando como ingreso.
        $ventasHoy = Sale::whereBetween('created_at', BusinessDay::range())
            ->where('status', 'completed')
            ->distinct('sale_group_id')
            ->count('sale_group_id');

        $ventasHoyTotal = Sale::whereBetween('created_at', BusinessDay::range())
            ->where('status', 'completed')
            ->sum('total_price');

        // Las líneas vendidas por peso guardan gramos en sales.quantity y
        // products.purchase_price representa el costo por KILOGRAMO para esos
        // productos, así que su costo se calcula distinto al de unidad/paquete.
        $costoVentasHoy = Sale::where('sales.status', 'completed')
            ->whereBetween('sales.created_at', BusinessDay::range())
            ->join('products', 'sales.product_id', '=', 'products.id')
            ->selectRaw("SUM(CASE WHEN sales.unit_type = 'weight' THEN (products.purchase_price / 1000) * sales.quantity ELSE products.purchase_price * sales.quantity END) as total")
            ->value('total') ?? 0;

        $productosStockBajo = Product::with('saleUnits')
            ->whereColumn('stock', '<=', 'min_stock')
            ->orderBy('stock')
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'nombre' => $p->name,
                'stock' => $p->stock,
                'stock_minimo' => $p->min_stock,
                // A granel, stock y mínimo están en gramos.
                'a_granel' => $p->saleUnits->contains('unit_type', 'weight'),
            ]);
        $productosConBajoStock = $productosStockBajo->count();
        $productosAgotados = Product::where('stock', '<=', 0)->count();

        // Tickets de hoy en los que ya no queda ninguna línea vigente.
        $canceladosHoy = Sale::whereBetween('created_at', BusinessDay::range())
            ->whereNotNull('sale_group_id')
            ->select('sale_group_id')
            ->groupBy('sale_group_id')
            ->havingRaw("SUM(status = 'completed') = 0")
            ->get()
            ->count();

        $masVendidosHoy = Sale::with('product')
            ->where('status', 'completed')
            ->whereBetween('created_at', BusinessDay::range())
            ->select('product_id', 'unit_type', DB::raw('SUM(quantity) as cantidad'), DB::raw('SUM(total_price) as importe'))
            ->groupBy('product_id', 'unit_type')
            ->orderByDesc('importe')
            ->limit(10)
            ->get()
            ->map(fn ($v) => [
                'product_id' => $v->product_id,
                'producto' => $v->product?->name ?? 'N/A',
                'sale_unit_type' => $v->unit_type,
                'cantidad' => (int) $v->cantidad,
                'importe' => (float) $v->importe,
            ]);
        $deudasPendientes = ClientDebt::whereIn('status', ['pending', 'overdue'])->sum('balance_due');
        $clientesActivos = Client::count();

        // 2. Series de los últimos 7 días.
        // startOfDay() en el límite inferior: sin él el rango arrancaría a la
        // hora actual de hace 6 días, dejando fuera ventas tempranas.
        $diasLabels = [];
        $gananciasData = [];
        $gastosData = [];
        $deudas_Proveedor = [];

        [$desde, $hasta] = BusinessDay::range(6);

        $ventas = Sale::where('status', 'completed')
            ->whereBetween('created_at', [$desde, $hasta])
            ->selectRaw(BusinessDay::sqlDate('created_at') . ' as fecha, SUM(total_price) as total')
            ->groupBy('fecha')
            ->pluck('total', 'fecha');

        $deudas = SupplierDebt::whereBetween('created_at', [$desde, $hasta])
            ->selectRaw(BusinessDay::sqlDate('created_at') . ' as fecha, SUM(amount) as total')
            ->groupBy('fecha')
            ->pluck('total', 'fecha');

        // El prefijo sales. es necesario aquí porque hay un join con products
        // y ambas tablas podrían tener columnas con el mismo nombre.
        $gastos = Sale::where('sales.status', 'completed')
            ->whereBetween('sales.created_at', [$desde, $hasta])
            ->join('products', 'sales.product_id', '=', 'products.id')
            ->selectRaw(BusinessDay::sqlDate('sales.created_at') . " as fecha, SUM(CASE WHEN sales.unit_type = 'weight' THEN (products.purchase_price / 1000) * sales.quantity ELSE products.purchase_price * sales.quantity END) as total")
            ->groupBy('fecha')
            ->pluck('total', 'fecha');

        for ($i = 6; $i >= 0; $i--) {
            $fecha = BusinessDay::now()->subDays($i);
            $fechaKey = $fecha->format('Y-m-d');

            $diasLabels[] = $fecha->locale('es')->translatedFormat('d M');
            $gananciasData[] = (float) ($ventas[$fechaKey] ?? 0);
            $deudas_Proveedor[] = (float) ($deudas[$fechaKey] ?? 0);
            $gastosData[] = (float) ($gastos[$fechaKey] ?? 0);
        }

        // 3. Inventario por categoría
        $categorias = Category::withCount('products')->get();
        $labelsCategorias = $categorias->pluck('name');
        $conteoProductos = $categorias->pluck('products_count');
        $totalProductos = $conteoProductos->sum();

        // 4. Últimos 5 TICKETS completos, incluidos los cancelados (van con status).
        // Primero se eligen los grupos y luego se traen TODAS sus líneas, para
        // que ningún ticket quede cortado.
        $gruposRecientes = Sale::whereNotNull('sale_group_id')
            ->select('sale_group_id', DB::raw('MAX(created_at) as ultima_fecha'))
            ->groupBy('sale_group_id')
            ->orderByDesc('ultima_fecha')
            ->limit(5)
            ->pluck('sale_group_id');

        $ultimasVentas = Sale::with(['product', 'employee', 'client'])
            ->whereIn('sale_group_id', $gruposRecientes)
            ->orderBy('created_at', 'desc')
            ->get()
            ->groupBy('sale_group_id')
            ->map(function ($lineas) {
                $vigentes = $lineas->where('status', 'completed');
                $cancelado = $vigentes->isEmpty();
                // Un ticket cancelado muestra lo que se canceló; los demás, solo lo vigente.
                $items = $cancelado ? $lineas : $vigentes;
                $primerItem = $items->first();

                return [
                    'sale_group_id' => $primerItem->sale_group_id,
                    'status' => $cancelado ? 'cancelled' : 'completed',
                    'fecha' => BusinessDay::local($primerItem->created_at)->toIso8601String(),
                    'total' => (float) $items->sum('total_price'),
                    'cash_amount' => (float) $items->sum('cash_amount'),
                    'card_amount' => (float) $items->sum('card_amount'),
                    'transfer_amount' => (float) $items->sum('transfer_amount'),
                    'change_amount' => (float) $items->sum('change_amount'),
                    'payment_method' => $primerItem->payment_method,
                    'empleado' => $primerItem->employee
                        ? $primerItem->employee->first_name . ' ' . $primerItem->employee->last_name
                        : 'N/A',
                    // El modelo Client usa first_name / last_name, no 'name'.
                    'cliente' => $primerItem->client
                        ? $primerItem->client->first_name . ' ' . $primerItem->client->last_name
                        : 'Público General',
                    // items_count suma gramos con piezas; se conserva por compatibilidad.
                    'items_count' => (int) $items->sum('quantity'),
                    'renglones' => $items->count(),
                    'productos' => $items->map(fn ($item) => [
                        'producto' => $item->product ? $item->product->name : 'N/A',
                        'cantidad' => $item->quantity,
                        'sale_unit_type' => $item->unit_type,
                        'importe' => (float) $item->total_price,
                        'precio' => (float) $item->total_price, // compatibilidad: igual a importe
                    ])->values(),
                ];
            })
            ->values();

        return response()->json([
            'message' => 'Dashboard',
            'ventasHoy' => $ventasHoy,
            'ventasHoyTotal' => (float) $ventasHoyTotal,
            'costoVentasHoy' => (float) $costoVentasHoy,
            'productosConBajoStock' => $productosConBajoStock,
            'productosStockBajo' => $productosStockBajo,
            'productosAgotados' => $productosAgotados,
            'canceladosHoy' => $canceladosHoy,
            'masVendidosHoy' => $masVendidosHoy,
            'deudasPendientes' => (float) $deudasPendientes,
            'clientesActivos' => $clientesActivos,
            'ultimasVentas' => $ultimasVentas,
            'diasLabels' => $diasLabels,
            'ventasData' => $gananciasData,
            'gananciaData' => array_map(fn ($v, $c) => round($v - $c, 2), $gananciasData, $gastosData),
            'gananciasData' => $gananciasData, // compatibilidad: son ventas, igual a ventasData
            'gastosData' => $gastosData,
            'labelsCategorias' => $labelsCategorias,
            'conteoProductos' => $conteoProductos,
            'totalProductos' => $totalProductos,
            'ventas' => (object) $ventas->all(),
            'deudasProveedor' => $deudas_Proveedor,
        ]);
    }

public function reporteVentas()
{

    $perPage = 20;

    $gruposIds = Sale::where('status', 'completed')
        ->select('sale_group_id', DB::raw('MAX(created_at) as ultima_fecha'))
        ->groupBy('sale_group_id')
        ->orderByDesc('ultima_fecha')
        ->paginate($perPage);

    $ids = collect($gruposIds->items())->pluck('sale_group_id');

    $ventas = Sale::with(['product', 'employee', 'client'])
        ->where('status', 'completed')
        ->whereIn('sale_group_id', $ids)
        ->orderBy('created_at', 'desc')
        ->get();

    // Reconstruimos un paginador manualmente para conservar current_page,
    // last_page y total (ahora en TICKETS, no en líneas), que el frontend ya espera.
    $paginado = new \Illuminate\Pagination\LengthAwarePaginator(
        $ventas,
        $gruposIds->total(),
        $perPage,
        $gruposIds->currentPage(),
        ['path' => request()->url(), 'query' => request()->query()]
    );

    return response()->json([
        'message' => 'Reporte de ventas',
        'data' => $paginado
    ], 200);
}

    public function reporteProductos()
    {
        $productos = Product::with('category')
            ->orderBy('stock', 'asc')
            ->get();

        return response()->json([
            'message' => 'Reporte de productos',
            'data' => $productos
        ], 200);
    }

    public function reporteClientes()
    {
        $clientes = Client::withCount('debts')
            ->with('debts')
            ->get();

        return response()->json([
            'message' => 'Reporte de clientes',
            'data' => $clientes
        ], 200);
    }

    public function reporteDeudas()
    {
        $deudasClientes = ClientDebt::with('client')
            ->whereIn('status', ['pending', 'overdue'])
            ->orderBy('due_date', 'asc')
            ->get();

        return response()->json([
            'message' => 'Reporte de deudas de clientes',
            'data' => $deudasClientes
        ], 200);
    }
}
