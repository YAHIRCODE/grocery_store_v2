<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\SupplierNote;
use App\Models\SupplierNoteDetail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\Product;
use Illuminate\Support\Facades\Mail;
use App\Mail\SupplierNoteConfirmed;
use App\Models\ProductSupplierCode;
use App\Services\TicketScanner;


class SupplierNoteController extends Controller
{
    //

public function index(Request $request)
{
    $notes = SupplierNote::with(['supplier', 'details.product', 'createdBy', 'confirmedBy'])
        ->when($request->status, function ($query, $status) {
            $query->where('status', $status);
        })
        ->orderBy('created_at', 'desc')
        ->get();

    return response()->json([
        'data' => $notes
    ], 200);
}


public function store(Request $request)
{
    $employee = auth()->user()->employee;
    if (!$employee) {
        return response()->json(['message' => 'Empleado no encontrado'], 404);
    }

    $validated = $request->validate([
        'supplier_id' => 'required|exists:suppliers,id',
        'delivery_date' => 'required|date',
        'reminders' => 'nullable|string',
        'products' => 'required|array|min:1',
        'products.*.product_id' => 'required|exists:products,id',
        'products.*.quantity_agreed' => 'required|integer|min:1',
        'products.*.price_agreed' => 'required|numeric|min:0',
        'products.*.discount' => 'nullable|numeric|min:0',
        'products.*.is_gift' => 'nullable|boolean',
    ]);

    // El total nunca se acepta del cliente: se calcula aquí a partir de las
    // líneas reales, igual que cash_register_id dejó de aceptarse en
    // SaleController. Confiar en un total mandado por el cliente permitiría
    // registrar cualquier monto sin relación con los productos capturados.
    $totalAmount = 0;
    foreach ($validated['products'] as $product) {
        $totalAmount += ($product['quantity_agreed'] * $product['price_agreed']) - ($product['discount'] ?? 0);
    }

    DB::beginTransaction();
    try {
        $note = SupplierNote::create([
            'supplier_id' => $validated['supplier_id'],
            'total_amount' => round($totalAmount, 2),
            'delivery_date' => $validated['delivery_date'],
            'reminders' => $validated['reminders'] ?? null,
            'status' => 'pending',
            'created_by' => $employee->id,
        ]);

        foreach ($validated['products'] as $product) {
            SupplierNoteDetail::create([
                'supplier_note_id' => $note->id,
                'product_id' => $product['product_id'],
                'quantity_agreed' => $product['quantity_agreed'],
                'price_agreed' => $product['price_agreed'],
                'discount' => $product['discount'] ?? 0,
                'is_gift' => $product['is_gift'] ?? false,
            ]);
        }

        DB::commit();

        // Fuera de la transacción, con su propio try-catch dentro del método:
        // un fallo de correo nunca debe afectar la respuesta ni revertir
        // la nota, que ya se guardó correctamente.
        $this->notificarAlmacenista($note->fresh(['supplier', 'details.product']), $employee);

        return response()->json([
            'message' => 'Nota de proveedor creada exitosamente',
            'data' => $note->fresh(['supplier', 'details.product']),
        ], 201);
    } catch (\Throwable $e) {
        DB::rollBack();
        Log::error('Error al crear nota de proveedor', ['error' => $e->getMessage()]);
        return response()->json(['message' => 'No se pudo crear la nota, intenta de nuevo'], 500);
    }
}

    public function show($id)
    {
        $note = SupplierNote::with(['supplier', 'details.product', 'createdBy', 'confirmedBy'])->findOrFail($id);
        return response()->json([
            'data' => $note
        ], 200);
    }
    public function update(Request $request, $id)
    {
        $note = SupplierNote::findOrFail($id);

        // Solo se puede editar el contenido de una nota mientras sigue pendiente.
        // Una vez confirmada o pagada, su historial no debe alterarse por aquí.
        if ($note->status !== 'pending') {
            return response()->json([
                'message' => 'Solo se pueden editar notas en estado pendiente. Usa /confirm o /pay para avanzar el estado.'
            ], 400);
        }

        $validated = $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'total_amount' => 'required|numeric|min:0',
            'delivery_date' => 'required|date',
            'reminders' => 'nullable|string',
        ]);

        $note->update($validated);

        return response()->json([
            'message' => 'Nota de proveedor actualizada exitosamente',
            'data' => $note
        ], 200);
    }
    public function destroy($id)
    {
        $note = SupplierNote::findOrFail($id);

        // Una nota confirmada ya incrementó stock de productos reales: borrarla
        // por completo destruiría la evidencia de por qué cambió ese stock,
        // igual que update() ya protege el contenido de notas no pendientes.
        if ($note->status !== 'pending') {
            return response()->json([
                'message' => 'Solo se pueden eliminar notas en estado pendiente. Una nota confirmada o pagada ya afectó el inventario y debe conservarse como registro.'
            ], 400);
        }

        $note->delete();

        return response()->json([
            'message' => 'Nota de proveedor eliminada exitosamente'
        ], 200);
    }

    public function confirm(Request $request, $id)
    {
        $employee = auth()->user()->employee;
        if (!$employee) {
            return response()->json(['message' => 'Empleado no encontrado'], 404);
        }

        $note = SupplierNote::with(['details.product', 'supplier'])->findOrFail($id);

        if ($note->status !== 'pending') {
            return response()->json(['message' => 'Solo se pueden confirmar notas pendientes'], 400);
        }

        $validated = $request->validate([
            'products' => 'required|array|min:1',
            'products.*.product_id' => 'required|exists:products,id',
            'products.*.quantity_received' => 'required|numeric|min:0',
            // Solo para productos que llegaron sin estar en la nota (los agrega el ticket):
            // costo por pieza según el ticket del proveedor
            'products.*.price_agreed' => 'nullable|numeric|min:0',
            'observations' => 'nullable|string|max:1000',
            // Claves del ticket que el usuario vinculó a un producto: se recuerdan para el próximo ticket
            'code_links' => 'nullable|array',
            'code_links.*.code' => 'required|string|max:50',
            'code_links.*.product_id' => 'required|exists:products,id',
            'code_links.*.units_per_package' => 'required|integer|min:1|max:500',
        ]);

        // Rechazar product_id repetidos: si vinieran duplicados, el increment
        // de stock correría dos veces sobre el mismo producto (bug silencioso).
        $ids = array_column($validated['products'], 'product_id');
        if (count($ids) !== count(array_unique($ids))) {
            return response()->json([
                'message' => 'Hay productos repetidos. Agrupa las cantidades en una sola línea por producto.'
            ], 422);
        }

        DB::beginTransaction();
        try {
            $diferencias = [];
            $costoNoPactado = 0;

            foreach ($validated['products'] as $item) {
                $detail = $note->details->firstWhere('product_id', $item['product_id']);

                if (!$detail) {
                    // Llegó en el ticket pero no estaba en la nota: se agrega como
                    // "no pactado" (cantidad acordada 0) si trae su costo; sin costo
                    // no se puede registrar la deuda real con el proveedor.
                    if (!isset($item['price_agreed'])) {
                        DB::rollBack();
                        return response()->json([
                            'message' => "El producto ID {$item['product_id']} no pertenece a esta nota de trato"
                        ], 422);
                    }
                    $detail = SupplierNoteDetail::create([
                        'supplier_note_id' => $note->id,
                        'product_id' => $item['product_id'],
                        'quantity_agreed' => 0,
                        'price_agreed' => $item['price_agreed'],
                        'discount' => 0,
                        'is_gift' => false,
                    ]);
                    $detail->load('product');
                    $costoNoPactado += $item['quantity_received'] * $item['price_agreed'];
                }

                // quantity_received se guarda exacto (decimal) para auditoría de la nota.
                $detail->update(['quantity_received' => $item['quantity_received']]);

                // stock es INT a propósito: truncamos hacia abajo, nunca redondeamos
                // hacia arriba, para no reportar más inventario físico del que en
                // realidad llegó (ej. 12.9 solo suma 12; el .9 restante no se contabiliza
                // como stock disponible, aunque sí queda registrado en quantity_received).
                $cantidadStock = (int) floor($item['quantity_received']);

                Product::where('id', $item['product_id'])->increment('stock', $cantidadStock);

                $diferencias[] = [
                    'producto' => $detail->product->name ?? "ID {$item['product_id']}",
                    'pactado' => $detail->quantity_agreed,
                    'recibido' => $item['quantity_received'],
                    'stock_aplicado' => $cantidadStock,
                    'diferencia' => $item['quantity_received'] - $detail->quantity_agreed,
                ];
            }

            foreach ($validated['code_links'] ?? [] as $link) {
                ProductSupplierCode::updateOrCreate(
                    ['supplier_id' => $note->supplier_id, 'code' => mb_strtoupper(trim($link['code']))],
                    ['product_id' => $link['product_id'], 'units_per_package' => $link['units_per_package']]
                );
            }

            $note->update([
                'total_amount' => round($note->total_amount + $costoNoPactado, 2),
                'status' => 'confirmed',
                'confirmed_by' => $employee->id,
                'confirmed_at' => now(),
                'observations' => $validated['observations'] ?? null,
            ]);

            DB::commit();


            $this->notificarAlDueno($note, $diferencias, $validated['observations'] ?? null, $employee);

            return response()->json([
                'message' => 'Nota confirmada y stock actualizado',
                'diferencias' => $diferencias,
                'data' => $note->fresh(['details.product', 'supplier']),
            ], 200);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('Error al confirmar nota de proveedor', ['note_id' => $note->id, 'error' => $e->getMessage()]);
            return response()->json(['message' => 'No se pudo confirmar la nota, intenta de nuevo'], 500);
        }
    }

    private function notificarAlDueno($note, array $diferencias, ?string $observaciones, $employee): void
    {
        try {
            $admins = \App\Models\User::whereHas('role', function ($q) {
                $q->where('name', 'Administrador');
            })->get();

            foreach ($admins as $admin) {
                \Illuminate\Support\Facades\Mail::to($admin->email)->send(
                    new \App\Mail\SupplierNoteConfirmed($note, $diferencias, $observaciones, $employee)
                );
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Error al notificar confirmación de nota', [
                'note_id' => $note->id,
                'error' => $e->getMessage(),
            ]);
        }
    }


    
public function scan(Request $request, $id, TicketScanner $scanner)
{
    // El OCR local (Ollama) puede tardar varios minutos
    set_time_limit(600);

    $note = SupplierNote::with('details')->findOrFail($id);

    // "images" son los trozos que manda el navegador ya recortados y ampliados;
    // "image" se mantiene para clientes que suben la foto completa.
    $request->validate([
        'images' => 'required_without:image|array|min:1|max:8',
        'images.*' => 'image|mimes:jpg,jpeg,png,webp|max:10240',
        'image' => 'required_without:images|image|mimes:jpg,jpeg,png,webp|max:10240',
    ]);

    $files = $request->file('images') ?: [$request->file('image')];
    $images = array_map(fn ($f) => [
        'data' => base64_encode(file_get_contents($f->getRealPath())),
        'mime' => $f->getMimeType(),
    ], $files);

    try {
        $result = $scanner->scan($note, $images);
    } catch (\Throwable $e) {
        Log::error('Error al procesar ticket', ['note_id' => $note->id, 'error' => $e->getMessage()]);
        return response()->json(['message' => 'No se pudo procesar el ticket, intenta de nuevo.'], 500);
    }

    if (!$result['ok']) {
        if (($result['motivo'] ?? null) === 'limite') {
            return response()->json([
                'message' => 'El servicio de lectura llegó a su límite de uso. Espera un minuto e intenta de nuevo.',
            ], 429);
        }
        return response()->json([
            'message' => 'No se pudo leer el ticket. Intenta con una foto más clara y de frente.',
        ], 422);
    }

    return response()->json([
        'message' => 'Ticket leído',
        'ticket' => $result['ticket'],
    ], 200);
}

/**
 * Lee el ticket de ejemplo guardado en resources/demo (sin llamar al OCR).
 * Solo existe en la demo pública.
 */
public function scanEjemplo($id, TicketScanner $scanner)
{
    abort_unless(config('app.demo'), 404);

    $note = SupplierNote::with('details')->findOrFail($id);

    $texto = file_get_contents(resource_path('demo/ticket_ejemplo.txt'));

    try {
        $result = $scanner->scanTexto($note, $texto, 'Ticket de ejemplo (lectura guardada de GLM-OCR)');
    } catch (\Throwable $e) {
        Log::error('Error al procesar ticket de ejemplo', ['note_id' => $note->id, 'error' => $e->getMessage()]);

        return response()->json(['message' => 'No se pudo procesar el ticket de ejemplo, intenta de nuevo.'], 500);
    }

    if (!$result['ok']) {
        return response()->json([
            'message' => 'No se pudo leer el ticket. Intenta con una foto más clara y de frente.',
        ], 422);
    }

    return response()->json([
        'message' => 'Ticket leído',
        'ticket' => $result['ticket'],
    ], 200);
}



    public function historial()
    {
        $notes = SupplierNote::with(['supplier', 'details.product', 'confirmedBy'])
            ->whereIn('status', ['confirmed', 'paid'])
            ->orderBy('confirmed_at', 'desc')
            ->get();

        return response()->json(['data' => $notes], 200);
    }
    public function pay($id)
    {
        $employee = auth()->user()->employee;
        if (!$employee) {
            return response()->json(['message' => 'Empleado no encontrado'], 404);
        }

        $note = SupplierNote::findOrFail($id);

        if ($note->status !== 'confirmed') {
            return response()->json(['message' => 'Solo se pueden pagar notas confirmadas'], 400);
        }

        $note->update([
            'status' => 'paid',
            'paid_by' => $employee->id,
            'paid_at' => now(),
        ]);

        return response()->json(['message' => 'Nota marcada como pagada', 'data' => $note], 200);
    }


private function notificarAlmacenista($note, $employee): void
{
    try {
        $almacenistas = \App\Models\User::whereHas('role', function ($q) {
            $q->where('name', 'Almacenista');
        })->get();

        foreach ($almacenistas as $u) {
            \Illuminate\Support\Facades\Mail::to($u->email)->send(
                new \App\Mail\SupplierNoteCreated($note, $employee)
            );
        }
    } catch (\Throwable $e) {
        \Illuminate\Support\Facades\Log::error('Error al notificar nota nueva al almacenista', [
            'note_id' => $note->id,
            'error' => $e->getMessage(),
        ]);
    }
}
}
