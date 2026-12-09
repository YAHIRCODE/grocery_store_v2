<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Sale;
use App\Models\Product;
use App\Models\ProductSaleUnit;
use App\Models\Client;
use App\Models\ClientDebt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;


class SaleController extends Controller
{
    //
    public function index()
    {
        $sales = Sale::with(['product', 'employee', 'client'])->orderBy('created_at', 'desc')->get();
        return response()->json(['message' => 'ventas disponibles', 'data' => $sales], 200);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'products' => 'required|array|min:1',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.sale_unit_type' => 'nullable|string|in:unit,package,weight',
            'products.*.quantity' => 'required_unless:products.*.sale_unit_type,weight|integer|min:1',
            'products.*.weight_grams' => 'required_if:products.*.sale_unit_type,weight|integer|min:1',
            'client_id' => 'nullable|exists:clients,id',
            'payment_method' => 'required|in:cash,card,mixed,credit,transfer',
            'cash_amount' => 'required_if:payment_method,cash,mixed|numeric|min:0',
            'card_amount' => 'required_if:payment_method,card,mixed|numeric|min:0',
            'card_reference' => 'nullable|string|max:50',
            'transfer_amount' => 'required_if:payment_method,transfer|numeric|min:0',
        ]);

        DB::beginTransaction();
        try {
            $employee = auth()->user()->employee;
            if (!$employee) {
                DB::rollBack();
                return response()->json(['message' => 'No se encontró el empleado asociado al usuario autenticado'], 404);
            }

            // El turno de caja ya NO se recibe del cliente — el backend resuelve
            // el turno activo del empleado autenticado, evitando ventas contra
            // turnos cerrados o equivocados.
            $turnoActivo = \App\Models\CashRegister::where('employee_id', $employee->id)
                ->whereNull('closed_at')
                ->first();

            if (!$turnoActivo) {
                DB::rollBack();
                return response()->json(['message' => 'No tienes un turno de caja abierto. Abre un turno antes de vender.'], 400);
            }

            // 1. Cargar productos, validar stock y calcular el total de cada línea
            $lines = [];
            $apartado = [];
            $ticketTotal = 0;

            foreach ($validated['products'] as $item) {
                $line = $this->buildLine($item, $apartado);
                if (isset($line['error'])) {
                    DB::rollBack();
                    return response()->json(['message' => $line['error']], $line['status']);
                }

                $ticketTotal += $line['total_price'];
                $lines[] = $line;
            }

            // 2. Validar que el pago cubra el total (RF-14)
            $cashAmount = $validated['cash_amount'] ?? 0;
            $cardAmount = $validated['card_amount'] ?? 0;
            $transferAmount = $validated['transfer_amount'] ?? 0;

            if ($validated['payment_method'] !== 'credit') {
                $pagado = $cashAmount + $cardAmount + $transferAmount;
                if ($pagado < $ticketTotal) {
                    DB::rollBack();
                    return response()->json(['message' => 'El monto pagado no cubre el total de la venta'], 422);
                }
            } else {
                // El fiado no puede pasar de lo disponible: límite menos lo que ya debe.
                // El bloqueo evita que dos cobros simultáneos lean el mismo saldo.
                $cliente = Client::lockForUpdate()->find($validated['client_id'] ?? null);
                if (!$cliente) {
                    DB::rollBack();
                    return response()->json(['message' => 'Elige un cliente para vender fiado'], 422);
                }

                $adeudo = ClientDebt::where('client_id', $cliente->id)
                    ->whereIn('status', ['pending', 'overdue'])
                    ->sum('balance_due');
                $disponible = max(round($cliente->credit_limit - $adeudo, 2), 0);

                if (round($ticketTotal, 2) > $disponible) {
                    DB::rollBack();
                    return response()->json([
                        'message' => 'El crédito no alcanza: ' . $cliente->first_name . ' tiene disponibles $'
                            . number_format($disponible, 2) . ' y la venta es de $' . number_format($ticketTotal, 2),
                        'credito_disponible' => $disponible,
                    ], 422);
                }

                $pagado = 0;
                $cashAmount = 0;
                $cardAmount = 0;
                $transferAmount = 0;
            }

            $changeAmount = round(max($pagado - $ticketTotal, 0), 2);
            $cashCobrado = round($cashAmount - $changeAmount, 2);
            $cardCobrado = round($cardAmount, 2);
            $transferCobrado = round($transferAmount, 2);

            // 3. Identificador único para agrupar el ticket
            $saleGroupId = (string) Str::uuid();
            $createdSales = [];
            $sumaCashAsignada = 0;
            $sumaCardAsignada = 0;
            $sumaTransferAsignada = 0;
            $lastIndex = count($lines) - 1;

            foreach ($lines as $i => $line) {
                $proportion = $ticketTotal > 0 ? $line['total_price'] / $ticketTotal : 0;

                if ($i === $lastIndex) {
                    $lineCash = round($cashCobrado - $sumaCashAsignada, 2);
                    $lineCard = round($cardCobrado - $sumaCardAsignada, 2);
                    $lineTransfer = round($transferCobrado - $sumaTransferAsignada, 2);
                } else {
                    $lineCash = round($cashCobrado * $proportion, 2);
                    $lineCard = round($cardCobrado * $proportion, 2);
                    $lineTransfer = round($transferCobrado * $proportion, 2);
                    $sumaCashAsignada += $lineCash;
                    $sumaCardAsignada += $lineCard;
                    $sumaTransferAsignada += $lineTransfer;
                }

                $sale = Sale::create([
                    'sale_group_id' => $saleGroupId,
                    'product_id' => $line['product']->id,
                    'quantity' => $line['quantity'],
                    'unit_type' => $line['sale_unit_type'],
                    'unit_price' => $line['unit_price'],
                    'total_price' => $line['total_price'],
                    'employee_id' => $employee->id,
                    'client_id' => $validated['client_id'] ?? null,
                    'cash_register_id' => $turnoActivo->id,
                    'payment_method' => $validated['payment_method'],
                    'cash_amount' => $lineCash,
                    'card_amount' => $lineCard,
                    'transfer_amount' => $lineTransfer,
                    'card_reference' => $validated['card_reference'] ?? null,
                    'change_amount' => $i === $lastIndex ? $changeAmount : 0,
                    'status' => 'completed',
                ]);

                $line['product']->decrement('stock', $line['quantity']);
                $createdSales[] = $sale;
            }

            DB::commit();
            try {
                Log::info('Venta registrada: ' . $saleGroupId);
            } catch (\Throwable $e) {
                // Un fallo de logging nunca debe afectar la respuesta al cliente.
            }

            return response()->json([
                'message' => 'Venta registrada exitosamente',
                'sale_group_id' => $saleGroupId,
                'total' => $ticketTotal,
                'change_amount' => $changeAmount,
                'data' => $createdSales,
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al registrar venta: ' . $e->getMessage());
            return response()->json(['message' => 'Error al registrar la venta: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $sale = Sale::with(['product', 'employee', 'client'])->findOrFail($id);
        return response()->json(['message' => 'Venta encontrada', 'data' => $sale], 200);
    }


    /**
     * Cambia el cliente asociado a TODAS las líneas de un ticket (sale_group_id).
     * El cliente no afecta precios ni pagos, así que no requiere recalcular nada.
     */
    public function updateClient(Request $request, string $saleGroupId)
    {
        $validated = $request->validate([
            'client_id' => 'nullable|exists:clients,id',
        ]);

        $lineas = Sale::where('sale_group_id', $saleGroupId)->get();

        if ($lineas->isEmpty()) {
            return response()->json(['message' => 'No se encontró ningún ticket con ese identificador'], 404);
        }

        Sale::where('sale_group_id', $saleGroupId)->update(['client_id' => $validated['client_id'] ?? null]);

        return response()->json(['message' => 'Cliente actualizado exitosamente']);
    }

    /**
     * Update the specified resource in storage.
     */
    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'sale_unit_type' => 'nullable|string|in:unit,package,weight',
            'quantity' => 'required_unless:sale_unit_type,weight|integer|min:1',
            'weight_grams' => 'required_if:sale_unit_type,weight|integer|min:1',
            'additional_cash' => 'nullable|numeric|min:0',
            'additional_card' => 'nullable|numeric|min:0',
        ]);

        DB::beginTransaction();
        try {
            // lockForUpdate() bloquea esta fila en la base de datos mientras dura
            // la transacción: si otra petición llega casi al mismo tiempo sobre
            // la misma venta, espera a que esta termine en vez de leer datos
            // que están a punto de cambiar (evita condiciones de carrera).
            $sale = Sale::lockForUpdate()->findOrFail($id);

            if ($sale->isCancelled()) {
                DB::rollBack();
                return response()->json(['message' => 'No se puede editar una venta cancelada'], 400);
            }

            if ($sale->payment_method === 'credit') {
                DB::rollBack();
                return response()->json(['message' => 'No se puede cambiar una venta fiada. Cancélala y regístrala de nuevo.'], 422);
            }

            $oldProduct = Product::findOrFail($sale->product_id);
            // Devolver stock del producto anterior (la cantidad ya está en la unidad
            // en que se vendió originalmente: piezas o gramos si era venta por peso).
            $oldProduct->increment('stock', $sale->quantity);

            $apartado = [];
            $linea = $this->buildLine($validated, $apartado);
            if (isset($linea['error'])) {
                DB::rollBack();
                return response()->json(['message' => $linea['error']], $linea['status']);
            }
            $linea['product']->decrement('stock', $linea['quantity']);

            $saleUnitType = $linea['sale_unit_type'];
            $newQuantity = $linea['quantity'];
            $newUnitPrice = $linea['unit_price'];
            $newLineTotal = $linea['total_price'];

            // Recalcular el ticket completo — también bloqueamos las líneas hermanas
            // del mismo grupo, por la misma razón: evitar que se lean a medio actualizar.
            $otrasLineas = Sale::where('sale_group_id', $sale->sale_group_id)
                ->where('id', '!=', $sale->id)
                ->lockForUpdate()
                ->get();

            // Cambio que YA se había entregado antes de esta edición (histórico del ticket)
            $cambioYaEntregadoAntes = round($sale->change_amount + $otrasLineas->sum('change_amount'), 2);

            $ticketTotal = $newLineTotal + $otrasLineas->sum('total_price');
            $cashTotalTicket = $sale->cash_amount + $otrasLineas->sum('cash_amount');
            $cardTotalTicket = $sale->card_amount + $otrasLineas->sum('card_amount');
            $yaPagado = $cashTotalTicket + $cardTotalTicket;

            $diferencia = round($ticketTotal - $yaPagado, 2);
            $cambioAEntregar = 0;

            if ($diferencia > 0) {
                // El nuevo producto es más caro: falta cobrar
                $extra = ($validated['additional_cash'] ?? 0) + ($validated['additional_card'] ?? 0);
                if ($extra < $diferencia) {
                    DB::rollBack();
                    return response()->json([
                        'message' => "El nuevo producto cuesta más. Faltan \${$diferencia} por cobrar.",
                        'faltante' => $diferencia,
                    ], 422);
                }
                $cashTotalTicket += $validated['additional_cash'] ?? 0;
                $cardTotalTicket += $validated['additional_card'] ?? 0;
            } elseif ($diferencia < 0) {
                // El nuevo producto es más barato: hay que devolver cambio.
                // Se descuenta del efectivo primero (es lo que se puede devolver físicamente).
                $cambioAEntregar = abs($diferencia);
                $descuentoCash = min($cambioAEntregar, $cashTotalTicket);
                $cashTotalTicket -= $descuentoCash;
                $restante = $cambioAEntregar - $descuentoCash;
                if ($restante > 0) {
                    $cardTotalTicket -= $restante;
                }
            }

            // Actualizar la línea editada
            $sale->update([
                'product_id' => $linea['product']->id,
                'quantity' => $newQuantity,
                'unit_type' => $saleUnitType,
                'unit_price' => $newUnitPrice,
                'total_price' => $newLineTotal,
                'cash_amount' => $ticketTotal > 0 ? round($cashTotalTicket * ($newLineTotal / $ticketTotal), 2) : 0,
                'card_amount' => $ticketTotal > 0 ? round($cardTotalTicket * ($newLineTotal / $ticketTotal), 2) : 0,
            ]);

            // Reprorratear el resto de las líneas del mismo ticket
            foreach ($otrasLineas as $otra) {
                $proportion = $ticketTotal > 0 ? $otra->total_price / $ticketTotal : 0;
                $otra->update([
                    'cash_amount' => round($cashTotalTicket * $proportion, 2),
                    'card_amount' => round($cardTotalTicket * $proportion, 2),
                ]);
            }

            // Solo reportar como "nuevo" el cambio que excede lo ya entregado antes de esta edición
            $cambioNuevoAEntregar = max(0, round($cambioAEntregar - $cambioYaEntregadoAntes, 2));

            DB::commit();
            return response()->json([
                'message' => 'Venta actualizada exitosamente',
                'data' => $sale->fresh(),
                'cambio_a_entregar' => $cambioNuevoAEntregar,
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => 'Error al actualizar la venta: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Agrega productos a un ticket ya cobrado y cobra solo lo nuevo, en el turno
     * de caja abierto de quien lo hace.
     */
    public function addItems(Request $request, string $saleGroupId)
    {
        $validated = $request->validate([
            'products' => 'required|array|min:1',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.sale_unit_type' => 'nullable|string|in:unit,package,weight',
            'products.*.quantity' => 'required_unless:products.*.sale_unit_type,weight|integer|min:1',
            'products.*.weight_grams' => 'required_if:products.*.sale_unit_type,weight|integer|min:1',
            'additional_cash' => 'nullable|numeric|min:0',
            'additional_card' => 'nullable|numeric|min:0',
        ]);

        DB::beginTransaction();
        try {
            $employee = auth()->user()->employee;
            $turnoActivo = $employee
                ? \App\Models\CashRegister::where('employee_id', $employee->id)->whereNull('closed_at')->first()
                : null;
            if (!$turnoActivo) {
                DB::rollBack();
                return response()->json(['message' => 'No tienes un turno de caja abierto. Abre un turno antes de vender.'], 400);
            }

            $existentes = Sale::where('sale_group_id', $saleGroupId)->lockForUpdate()->get();
            if ($existentes->isEmpty()) {
                DB::rollBack();
                return response()->json(['message' => 'No se encontró ningún ticket con ese identificador'], 404);
            }

            $vigentes = $existentes->reject(fn (Sale $s) => $s->isCancelled());
            if ($vigentes->isEmpty()) {
                DB::rollBack();
                return response()->json(['message' => 'El ticket está cancelado'], 400);
            }
            // La deuda del cliente se registra aparte; sumar aquí la dejaría incompleta.
            if ($vigentes->contains('payment_method', 'credit')) {
                DB::rollBack();
                return response()->json(['message' => 'No se pueden agregar productos a una venta a crédito. Registra una venta nueva.'], 422);
            }

            $lines = [];
            $apartado = [];
            $totalNuevo = 0;
            foreach ($validated['products'] as $item) {
                $line = $this->buildLine($item, $apartado);
                if (isset($line['error'])) {
                    DB::rollBack();
                    return response()->json(['message' => $line['error']], $line['status']);
                }
                $totalNuevo += $line['total_price'];
                $lines[] = $line;
            }
            $totalNuevo = round($totalNuevo, 2);

            $efectivo = round($validated['additional_cash'] ?? 0, 2);
            $tarjeta = round($validated['additional_card'] ?? 0, 2);
            $faltante = round($totalNuevo - $efectivo - $tarjeta, 2);
            if ($faltante > 0) {
                DB::rollBack();
                return response()->json([
                    'message' => 'Faltan $' . number_format($faltante, 2) . ' por cobrar',
                    'faltante' => $faltante,
                ], 422);
            }

            $cambio = round(-$faltante, 2);
            if ($cambio > $efectivo) {
                DB::rollBack();
                return response()->json(['message' => 'El cobro con tarjeta no puede pasar del total'], 422);
            }
            $efectivoCobrado = round($efectivo - $cambio, 2);
            $metodo = $tarjeta == 0 ? 'cash' : ($efectivoCobrado == 0 ? 'card' : 'mixed');

            $nuevas = [];
            $sumaEfectivo = 0;
            $sumaTarjeta = 0;
            $ultimo = count($lines) - 1;

            foreach ($lines as $i => $line) {
                $proporcion = $totalNuevo > 0 ? $line['total_price'] / $totalNuevo : 0;
                $lineaEfectivo = round($i === $ultimo ? $efectivoCobrado - $sumaEfectivo : $efectivoCobrado * $proporcion, 2);
                $lineaTarjeta = round($i === $ultimo ? $tarjeta - $sumaTarjeta : $tarjeta * $proporcion, 2);
                $sumaEfectivo += $lineaEfectivo;
                $sumaTarjeta += $lineaTarjeta;

                $nuevas[] = Sale::create([
                    'sale_group_id' => $saleGroupId,
                    'product_id' => $line['product']->id,
                    'quantity' => $line['quantity'],
                    'unit_type' => $line['sale_unit_type'],
                    'unit_price' => $line['unit_price'],
                    'total_price' => $line['total_price'],
                    'employee_id' => $employee->id,
                    'client_id' => $vigentes->first()->client_id,
                    'cash_register_id' => $turnoActivo->id,
                    'payment_method' => $metodo,
                    'cash_amount' => $lineaEfectivo,
                    'card_amount' => $lineaTarjeta,
                    'change_amount' => $i === $ultimo ? $cambio : 0,
                    'status' => 'completed',
                ])->load('product');

                $line['product']->decrement('stock', $line['quantity']);
            }

            DB::commit();

            return response()->json([
                'message' => 'Productos agregados al ticket',
                'sale_group_id' => $saleGroupId,
                'gran_total' => round($vigentes->sum('total_price') + $totalNuevo, 2),
                'cambio_a_entregar' => $cambio,
                'nuevas_lineas' => $nuevas,
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al agregar productos al ticket: ' . $e->getMessage());
            return response()->json(['message' => 'Error al agregar productos: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Calcula un renglón de venta. 'quantity' queda en la unidad del inventario:
     * piezas, o gramos si es por peso. En paquetes son las piezas que salen y
     * 'unit_price' es el precio del paquete.
     *
     * $apartado lleva lo ya pedido de cada producto en esta misma petición.
     */
    private function buildLine(array $item, array &$apartado): array
    {
        $product = Product::findOrFail($item['product_id']);
        $type = $item['sale_unit_type'] ?? 'unit';

        if ($type === 'unit') {
            $quantity = (int) $item['quantity'];
            $unitPrice = $product->price;
            $total = $unitPrice * $quantity;
        } else {
            $saleUnit = ProductSaleUnit::where('product_id', $product->id)->where('unit_type', $type)->first();

            if (!$saleUnit || ($type === 'package' && $saleUnit->package_size < 1)) {
                $forma = $type === 'weight' ? 'peso' : 'paquete';
                return ['error' => "{$product->name} no tiene un precio por {$forma} configurado", 'status' => 422];
            }

            $unitPrice = $saleUnit->unit_price;
            if ($type === 'weight') {
                $quantity = (int) $item['weight_grams'];
                $total = round(($unitPrice / 1000) * $quantity, 2);
            } else {
                $quantity = (int) $item['quantity'] * $saleUnit->package_size;
                $total = round($unitPrice * (int) $item['quantity'], 2);
            }
        }

        $disponible = $product->stock - ($apartado[$product->id] ?? 0);
        if ($disponible < $quantity) {
            $unidad = $type === 'weight' ? 'g' : ' piezas';
            return ['error' => "No hay suficiente stock de {$product->name} (disponible: {$disponible}{$unidad})", 'status' => 400];
        }
        $apartado[$product->id] = ($apartado[$product->id] ?? 0) + $quantity;

        return [
            'product' => $product,
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'sale_unit_type' => $type,
            'total_price' => $total,
        ];
    }

    private function cancelSaleLine(Sale $sale): array
    {
        if ($sale->isCancelled()) {
            return ['ok' => false, 'reason' => 'ya_cancelada'];
        }

        if ($sale->cancel()) {
            return ['ok' => true];
        }

        return ['ok' => false, 'reason' => 'error'];
    }

    public function cancel(string $id)
    {
        $sale = Sale::findOrFail($id);

        DB::beginTransaction();
        try {
            $resultado = $this->cancelSaleLine($sale);

            if (!$resultado['ok'] && $resultado['reason'] === 'ya_cancelada') {
                DB::rollBack();
                return response()->json(['message' => 'Esta venta ya está cancelada'], 400);
            }
            if (!$resultado['ok']) {
                DB::rollBack();
                return response()->json(['message' => 'No se pudo cancelar la venta'], 400);
            }

            DB::commit();
            Log::info('Venta cancelada: ' . $sale->id);
            return response()->json(['message' => 'Venta cancelada exitosamente. Stock devuelto al inventario.'], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al cancelar venta: ' . $e->getMessage());
            return response()->json(['message' => 'Error al cancelar la venta: ' . $e->getMessage()], 500);
        }
    }

    public function cancelGroup(string $saleGroupId)
    {
        $lineas = Sale::where('sale_group_id', $saleGroupId)->get();

        if ($lineas->isEmpty()) {
            return response()->json(['message' => 'No se encontró ningún ticket con ese identificador'], 404);
        }

        DB::beginTransaction();
        try {
            $canceladas = 0;
            $yaCanceladas = 0;

            foreach ($lineas as $sale) {
                $resultado = $this->cancelSaleLine($sale);
                if ($resultado['ok']) {
                    $canceladas++;
                } elseif ($resultado['reason'] === 'ya_cancelada') {
                    $yaCanceladas++;
                }
            }

            DB::commit();
            Log::info("Ticket cancelado: {$saleGroupId} ({$canceladas} líneas canceladas, {$yaCanceladas} ya lo estaban)");

            return response()->json([
                'message' => 'Ticket cancelado exitosamente. Stock devuelto al inventario.',
                'lineas_canceladas' => $canceladas,
                'lineas_ya_canceladas_previamente' => $yaCanceladas,
            ], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al cancelar ticket: ' . $e->getMessage());
            return response()->json(['message' => 'Error al cancelar el ticket: ' . $e->getMessage()], 500);
        }
    }
    /**
     * REVERTIR CANCELACIÓN (opcional)
     */
    public function revert(string $id)
    {
        // Solo administradores pueden revertir
        if (!auth()->user()->isAdmin()) {
            return response()->json(['message' => 'No tienes permisos para revertir ventas canceladas'], 403);
        }

        $sale = Sale::findOrFail($id);

        if (!$sale->isCancelled()) {
            return response()->json(['message' => 'Esta venta no está cancelada'], 400);
        }

        DB::beginTransaction();
        try {
            // Revertir cancelación
            if ($sale->revert()) {
                DB::commit();
                Log::info('Venta revertida: ' . $sale->id);
                return response()->json(['message' => 'Venta revertida exitosamente. Stock ajustado.'], 200);
            } else {
                DB::rollBack();
                return response()->json(['message' => 'No hay stock suficiente para revertir la cancelación'], 400);
            }
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error al revertir venta: ' . $e->getMessage());

            return response()->json(['message' => 'Error al revertir la venta: ' . $e->getMessage()], 500);
        }
    }



    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        DB::beginTransaction();
        try {
            $sale = Sale::findOrFail($id);

            // Solo devolver stock si la venta seguía activa (no se había cancelado ya)
            if (!$sale->isCancelled()) {
                $product = Product::findOrFail($sale->product_id);
                $product->increment('stock', $sale->quantity);
            }

            $sale->delete();

            DB::commit();
            return response()->json(['message' => 'Venta eliminada exitosamente'], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['message' => 'Error al eliminar la venta: ' . $e->getMessage()], 500);
        }
    }
}
