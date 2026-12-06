<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductSupplierCode;
use App\Models\SupplierNote;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Lee la foto de un ticket de entrega de proveedor y la convierte en líneas
 * verificadas y vinculadas a productos del catálogo.
 *
 * Tres pasos, en este orden:
 *  1. Transcribir (Ollama local -> Claude -> FreeOCR -> Groq; basta con uno).
 *  2. Verificar las cuentas: cajas × precio = importe en cada línea, y que la
 *     suma de líneas y descuentos cuadre con los totales impresos del ticket.
 *     Un modelo de visión puede inventar números que "cuadran" entre sí, así
 *     que la verificación nunca sustituye la revisión humana: solo la guía.
 *  3. Vincular cada clave del proveedor con un producto (tabla
 *     product_supplier_codes, que aprende de cada confirmación) y marcar si
 *     el producto ya estaba en la nota o llegó sin estar pactado.
 */
class TicketScanner
{
    private const TOLERANCIA = 0.05; // pesos: redondeos de centavos del ticket

    /** 'limite' si el servicio de IA rechazó por cuota/uso; null en otro caso */
    private ?string $ultimoFallo = null;

    /** Texto crudo del último OCR de texto (para diagnóstico) */
    public ?string $textoOcr = null;

    private const PROMPT = <<<'TXT'
Eres un capturista que transcribe tickets de entrega de proveedores (por ejemplo Arca Continental / Coca-Cola, Bimbo, Sabritas) para una tienda de abarrotes en México.

Transcribe el ticket EXACTAMENTE, renglón por renglón, sin inventar nada. Si la imagen viene en varios trozos, son partes consecutivas de arriba hacia abajo con un pequeño traslape: no repitas renglones que aparezcan en dos trozos.

Estructura típica:
- Uno o varios bloques que empiezan con "Ref: <número>". Cada renglón de producto tiene: Descripción (una clave como XX2.50LRTP8), Caj/Bot (cajas y botellas sueltas, ej. "3 0" = 3 cajas y 0 botellas), Precio (por caja) e Importe/Total.
- Un renglón "Promocion" o con importe negativo es un DESCUENTO, no un producto.
- Cada bloque cierra con "SubTotal Cajas/Bot", "SubTotal", "SubTotal Descuento" y el total del bloque.
- Al final: "Total Cajas/Bot", "Total venta producto", "Total Descuentos", "Total a Cobrar".
- La sección "Prestamo de envase/plastico solicitado" NO son compras: ignórala. Ignora también saldos, cobros y pagaré.
- Si un número impreso fue corregido a mano, usa el valor escrito a mano.

Los ceros impresos llevan una diagonal (Ø) y siguen siendo 0. Los precios llevan dos decimales.

Devuelve SOLO un objeto JSON compacto, en una sola línea. Cada renglón de "lineas" es una lista
[ref, clave, cajas, botellas, precio_por_caja, importe, corregido_a_mano(0 o 1)]
y cada bloque es [ref, subtotal_cajas, subtotal]. Ejemplo (valores inventados):
{"lineas":[["1234567","XX1.00LNRP6",3,0,120.50,361.50,0]],"descuentos":[["1234567",-10.00]],"bloques":[["1234567",3,361.50]],"total_cajas":3,"total_venta_producto":361.50,"total_descuentos":-10.00,"total_a_cobrar":351.50}
Usa null en lo que no puedas leer. No agregues texto fuera del JSON.
TXT;

    /**
     * @param  array<int, array{data: string, mime: string}>  $images  trozos del ticket, en orden
     */
    public function scan(SupplierNote $note, array $images): array
    {
        [$raw, $proveedorIa] = $this->transcribir($images);
        if ($raw === null) {
            return ['ok' => false, 'motivo' => $this->ultimoFallo];
        }

        $ticket = $this->normalizar($raw);
        $ticket['verificacion'] = $this->verificar($ticket);
        $ticket['lecturas'] = 1;

        // Si las cuentas no cuadran se pide una segunda lectura señalando qué
        // bloque no cuadra. Solo se acepta si queda con menos problemas: así un
        // reintento nunca empeora lo que ya se tenía. Solo con Claude: el plan
        // gratuito de Groq admite ~1 lectura por minuto y el reintento haría
        // fallar el siguiente ticket por límite de uso.
        if (!$ticket['verificacion']['ok'] && $proveedorIa === 'Claude') {
            [$raw2] = $this->transcribir($images, $this->pistaDeRelectura($raw, $ticket['verificacion']['problemas']), $proveedorIa);
            if ($raw2 !== null) {
                $segundo = $this->normalizar($raw2);
                $segundo['verificacion'] = $this->verificar($segundo);
                if (count($segundo['verificacion']['problemas']) < count($ticket['verificacion']['problemas'])) {
                    $ticket = $segundo;
                }
                $ticket['lecturas'] = 2;
            }
        }

        $ticket['lineas'] = $this->vincular($note, $ticket['lineas']);
        $ticket['leido_con'] = $proveedorIa;
        // Solo en desarrollo: el texto crudo del OCR ayuda a ajustar el lector por reglas
        $ticket['texto_ocr'] = config('app.debug') ? $this->textoOcr : null;

        return ['ok' => true, 'ticket' => $ticket];
    }

    /**
     * Igual que scan(), pero partiendo de un texto ya leído (por ejemplo, una
     * transcripción guardada de GLM-OCR). No llama a ningún servicio externo.
     */
    public function scanTexto(SupplierNote $note, string $texto, string $origen): array
    {
        $raw = TicketTextParser::parse($texto);
        if ($raw === null) {
            return ['ok' => false, 'motivo' => null];
        }

        $ticket = $this->normalizar($raw);
        $ticket['verificacion'] = $this->verificar($ticket);
        $ticket['lecturas'] = 1;
        $ticket['lineas'] = $this->vincular($note, $ticket['lineas']);
        $ticket['leido_con'] = $origen;
        $ticket['texto_ocr'] = null;

        return ['ok' => true, 'ticket' => $ticket];
    }

    // ── 1. Transcripción ────────────────────────────────────────────────

    private function pistaDeRelectura(array $raw, array $problemas): string
    {
        return "\n\nYA LEÍSTE ESTE TICKET UNA VEZ y las cuentas no cuadran:\n- " . implode("\n- ", $problemas)
            . "\n\nTu lectura anterior fue:\n" . json_encode($raw, JSON_UNESCAPED_UNICODE)
            . "\n\nVuelve a leer con mucho cuidado los precios e importes de los bloques señalados, dígito por dígito "
            . "(confusiones comunes: 0/8, 3/8, 5/6, 1/7), y revisa si hay números corregidos a mano encima de los impresos. "
            . "No cambies lo que ya cuadraba. Devuelve el JSON completo corregido.";
    }

    /**
     * Transcribe el ticket con el primer proveedor disponible:
     * Ollama local -> Claude -> FreeOCR -> Groq.
     */
    private function transcribir(array $images, string $pista = '', ?string $solo = null): array
    {
        // OCR local con Ollama (GLM-OCR): primero, porque no tiene costo ni límite
        if (config('services.ollama.url') && $solo === null) {
            $json = $this->conOllama($images);
            if ($json !== null) {
                return [$json, 'Ollama (GLM-OCR local)'];
            }
        }

        if (config('services.anthropic.key') && $solo !== 'Groq') {
            $json = $this->decodificar($this->conClaude($images, $pista));
            if ($json !== null) {
                return [$json, 'Claude'];
            }
            Log::warning('Claude no devolvió un JSON válido del ticket; se usa Groq');
        }

        // OCR de texto + lector por reglas: no inventa números (si lee mal un
        // dígito, la verificación de cuentas lo marca). Sin segunda lectura.
        if (config('services.freeocr.key') && $solo === null) {
            $json = $this->conFreeOcr($images);
            if ($json !== null) {
                return [$json, 'FreeOCR'];
            }
        }

        if (config('services.groq.key') && $solo !== 'Claude') {
            $json = $this->decodificar($this->conGroq($images, $pista));
            if ($json !== null) {
                return [$json, 'Groq'];
            }
        }

        return [null, null];
    }

    private function conClaude(array $images, string $pista = ''): ?string
    {
        $content = [];
        foreach ($images as $img) {
            $content[] = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $img['mime'], 'data' => $img['data']]];
        }
        $content[] = ['type' => 'text', 'text' => self::PROMPT . $pista];

        $response = Http::timeout(120)->withHeaders([
            'x-api-key' => config('services.anthropic.key'),
            'anthropic-version' => '2023-06-01',
        ])->post('https://api.anthropic.com/v1/messages', [
            'model' => config('services.anthropic.model'),
            'max_tokens' => 8000,
            'temperature' => 0,
            'messages' => [['role' => 'user', 'content' => $content]],
        ]);

        if (!$response->successful()) {
            Log::warning('OCR Claude falló', ['status' => $response->status(), 'error' => $response->json('error.message')]);
            if (in_array($response->status(), [429, 529])) {
                $this->ultimoFallo = 'limite';
            }
            return null;
        }

        return $response->json('content.0.text');
    }

    /** FreeOCR.ai devuelve markdown por imagen; se unen los trozos y se interpreta con reglas */
    private function conFreeOcr(array $images): ?array
    {
        $textos = [];
        foreach ($images as $i => $img) {
            $ext = str_contains($img['mime'], 'png') ? 'png' : (str_contains($img['mime'], 'webp') ? 'webp' : 'jpg');
            $response = Http::timeout(90)->withToken(config('services.freeocr.key'))
                ->attach('image', base64_decode($img['data']), "ticket-{$i}.{$ext}", ['Content-Type' => $img['mime']])
                ->post('https://freeocr.ai/api/v1/platform/ocr?format=json');

            if (!$response->successful()) {
                Log::warning('OCR FreeOCR falló', ['status' => $response->status(), 'error' => $response->json('error.message')]);
                if (in_array($response->status(), [402, 429])) {
                    $this->ultimoFallo = 'limite';
                }
                return null;
            }

            $textos[] = (string) $response->json('text');
        }

        $this->textoOcr = $this->unirTrozos($textos);
        $json = TicketTextParser::parse($this->textoOcr);
        if ($json === null) {
            Log::warning('FreeOCR leyó el ticket pero no se reconocieron renglones de producto');
        }

        return $json;
    }

    /** Ollama local con GLM-OCR (misma máquina): une los trozos y los interpreta con reglas */
    private function conOllama(array $images): ?array
    {
        $textos = [];
        foreach ($images as $img) {
            try {
                $response = Http::connectTimeout(3)->timeout(config('services.ollama.timeout'))
                    ->post(rtrim(config('services.ollama.url'), '/') . '/api/generate', [
                        'model' => config('services.ollama.ocr_model'),
                        'prompt' => 'Text Recognition:',
                        'images' => [$img['data']],
                        'stream' => false,
                        'options' => ['temperature' => 0, 'num_ctx' => 8192],
                    ]);
            } catch (\Illuminate\Http\Client\ConnectionException $e) {
                // Ollama apagado o inalcanzable: no es un error de límite, se sigue con otro proveedor
                Log::info('Ollama no disponible para OCR');
                return null;
            }

            if (!$response->successful()) {
                Log::warning('OCR Ollama falló', ['status' => $response->status()]);
                return null;
            }

            $textos[] = (string) $response->json('response');
        }

        $this->textoOcr = $this->unirTrozos($textos);
        $json = TicketTextParser::parse($this->textoOcr);
        if ($json === null) {
            Log::warning('Ollama leyó el ticket pero no se reconocieron renglones de producto');
        }

        return $json;
    }

    /** Une los textos de cada trozo quitando los primeros renglones repetidos por el traslape */
    private function unirTrozos(array $textos): string
    {
        $previas = [];
        $texto = [];
        foreach ($textos as $t) {
            // Los trozos se traslapan: se omiten los primeros renglones que ya
            // aparecieron al final del trozo anterior
            $lineas = preg_split('/\R/u', (string) $t);
            $cola = array_slice($previas, -8);
            $inicio = 0;
            while ($inicio < min(8, count($lineas)) && (trim($lineas[$inicio]) === '' || in_array(trim($lineas[$inicio]), $cola, true))) {
                $inicio++;
            }
            $nuevas = array_slice($lineas, $inicio);
            $texto = array_merge($texto, $nuevas);
            $previas = array_map('trim', array_filter($nuevas, fn ($l) => trim($l) !== ''));
        }

        return implode("\n", $texto);
    }

    private function conGroq(array $images, string $pista = ''): ?string
    {
        $content = [['type' => 'text', 'text' => self::PROMPT . $pista]];
        foreach ($images as $img) {
            $content[] = ['type' => 'image_url', 'image_url' => ['url' => "data:{$img['mime']};base64,{$img['data']}"]];
        }

        $response = Http::timeout(120)->withToken(config('services.groq.key'))
            ->post('https://api.groq.com/openai/v1/chat/completions', [
                'model' => config('services.groq.vision_model'),
                'messages' => [['role' => 'user', 'content' => $content]],
                'temperature' => 0,
                'max_completion_tokens' => 4000,
                'response_format' => ['type' => 'json_object'],
            ]);

        if (!$response->successful()) {
            Log::warning('OCR Groq falló', ['status' => $response->status(), 'error' => $response->json('error.message')]);
            if (in_array($response->status(), [429, 529])) {
                $this->ultimoFallo = 'limite';
            }
            return null;
        }

        return $response->json('choices.0.message.content');
    }

    private function decodificar(?string $text): ?array
    {
        if (!$text) {
            return null;
        }
        $clean = trim(preg_replace('/```(?:json)?/i', '', $text));
        // Algunos modelos anteponen texto: se toma del primer { o [ al último } o ]
        if (preg_match('/[\{\[].*[\}\]]/s', $clean, $m)) {
            $clean = $m[0];
        }
        $json = json_decode($clean, true);

        return is_array($json) ? $json : null;
    }

    // ── 2. Normalización y verificación ─────────────────────────────────

    private static function num($v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_numeric($v)) {
            return (float) $v;
        }
        $s = str_replace([',', '$', ' ', 'Ø', 'ø'], ['', '', '', '0', '0'], (string) $v);

        return is_numeric($s) ? (float) $s : null;
    }

    private function normalizar(array $raw): array
    {
        // Formato viejo: el modelo devolvió solo el arreglo de productos
        if (array_is_list($raw)) {
            $raw = ['lineas' => $raw];
        }

        // Formato compacto (para gastar menos tokens): listas posicionales
        $comoObjeto = fn ($v, array $campos) => is_array($v) && array_is_list($v)
            ? array_combine(array_slice($campos, 0, count($v)), array_slice($v, 0, count($campos)))
            : $v;
        $raw['lineas'] = array_map(fn ($l) => $comoObjeto($l, ['ref', 'codigo', 'cajas', 'botellas', 'precio_unitario', 'importe', 'corregido_a_mano']), $raw['lineas'] ?? []);
        $raw['descuentos'] = array_map(fn ($d) => $comoObjeto($d, ['ref', 'importe']), $raw['descuentos'] ?? []);
        $raw['bloques'] = array_map(fn ($b) => $comoObjeto($b, ['ref', 'subtotal_cajas', 'subtotal']), $raw['bloques'] ?? []);

        $lineas = [];
        foreach ($raw['lineas'] as $l) {
            if (!is_array($l)) {
                continue;
            }
            $codigo = trim((string) ($l['codigo'] ?? $l['descripcion'] ?? $l['nombre'] ?? ''));
            $importe = self::num($l['importe'] ?? null);
            // Un "producto" con importe negativo, o llamado Promoción/Descuento,
            // es en realidad un descuento (los modelos a veces omiten el signo)
            $esDescuento = preg_match('/promoci|descuento|bonificaci/iu', $codigo);
            if ($importe !== null && ($importe < 0 || $esDescuento)) {
                $raw['descuentos'][] = ['ref' => $l['ref'] ?? null, 'descripcion' => $codigo ?: 'Descuento', 'importe' => -abs($importe)];
                continue;
            }
            $lineas[] = [
                'ref' => isset($l['ref']) ? trim((string) $l['ref']) : null,
                'codigo' => $codigo,
                'descripcion' => trim((string) ($l['descripcion'] ?? $l['nombre'] ?? $codigo)),
                'cajas' => self::num($l['cajas'] ?? $l['cantidad'] ?? null) ?? 0,
                'botellas' => self::num($l['botellas'] ?? null) ?? 0,
                'precio_unitario' => self::num($l['precio_unitario'] ?? null),
                'importe' => $importe,
                'corregido_a_mano' => (bool) ($l['corregido_a_mano'] ?? false),
            ];
        }

        $descuentos = [];
        foreach ($raw['descuentos'] ?? [] as $d) {
            $imp = self::num(is_array($d) ? ($d['importe'] ?? null) : $d);
            if ($imp !== null && $imp != 0) {
                $descuentos[] = [
                    'ref' => is_array($d) && isset($d['ref']) ? trim((string) $d['ref']) : null,
                    'descripcion' => is_array($d) ? ($d['descripcion'] ?? 'Descuento') : 'Descuento',
                    'importe' => -abs($imp),
                ];
            }
        }

        $totalDesc = self::num($raw['total_descuentos'] ?? null);

        $bloques = [];
        foreach ($raw['bloques'] ?? [] as $b) {
            if (is_array($b) && !empty($b['ref'])) {
                $bloques[] = [
                    'ref' => trim((string) $b['ref']),
                    'subtotal_cajas' => self::num($b['subtotal_cajas'] ?? null),
                    'subtotal' => self::num($b['subtotal'] ?? null),
                ];
            }
        }

        return [
            'proveedor' => $raw['proveedor'] ?? null,
            'fecha' => $raw['fecha'] ?? null,
            'lineas' => $lineas,
            'descuentos' => $descuentos,
            'bloques' => $bloques,
            'impreso' => [
                'total_cajas' => self::num($raw['total_cajas'] ?? null),
                'total_venta_producto' => self::num($raw['total_venta_producto'] ?? null),
                'total_descuentos' => $totalDesc === null ? null : -abs($totalDesc),
                'total_a_cobrar' => self::num($raw['total_a_cobrar'] ?? null),
            ],
        ];
    }

    private function verificar(array &$ticket): array
    {
        $problemas = [];
        $sumaImportes = 0.0;
        $sumaCajas = 0.0;

        foreach ($ticket['lineas'] as $i => &$l) {
            $esperado = $l['precio_unitario'] !== null ? round($l['cajas'] * $l['precio_unitario'], 2) : null;
            // Sin importe legible se usa cajas × precio, y se avisa
            if ($l['importe'] === null && $esperado !== null) {
                $l['importe'] = $esperado;
                $problemas[] = "Renglón {$l['codigo']}: no se leyó el importe; se calculó {$esperado}.";
            }
            // Con botellas sueltas el importe no es cajas × precio exacto, no se marca
            $l['cuadra'] = $esperado === null || $l['botellas'] > 0
                || abs($esperado - (float) $l['importe']) <= self::TOLERANCIA;
            if (!$l['cuadra']) {
                $problemas[] = sprintf('Renglón %s: %s cajas × $%s = $%s, pero el ticket dice $%s.',
                    $l['codigo'], self::fmt($l['cajas'], 0), self::fmt($l['precio_unitario']), self::fmt($esperado), self::fmt($l['importe']));
            }
            $sumaImportes += (float) $l['importe'];
            $sumaCajas += $l['cajas'];
        }
        unset($l);

        // Subtotal de cada bloque (Ref): ubica en qué parte del ticket está el error
        foreach ($ticket['bloques'] as $b) {
            $deBloque = array_filter($ticket['lineas'], fn ($l) => $l['ref'] === $b['ref']);
            if (!$deBloque) {
                continue;
            }
            $suma = round(array_sum(array_map(fn ($l) => (float) $l['importe'], $deBloque)), 2);
            if ($b['subtotal'] !== null && abs($suma - $b['subtotal']) > self::TOLERANCIA) {
                $dif = $b['subtotal'] - $suma;
                $problemas[] = sprintf('Bloque Ref %s: sus renglones suman $%s y su subtotal impreso es $%s (%s $%s).',
                    $b['ref'], self::fmt($suma), self::fmt($b['subtotal']), $dif > 0 ? 'faltan' : 'sobran', self::fmt(abs($dif)));
            }
        }

        $sumaDescuentos = array_sum(array_column($ticket['descuentos'], 'importe'));
        $calculado = [
            'total_cajas' => $sumaCajas,
            'total_venta_producto' => round($sumaImportes, 2),
            'total_descuentos' => round($sumaDescuentos, 2),
            'total_a_cobrar' => round($sumaImportes + $sumaDescuentos, 2),
        ];

        $impreso = $ticket['impreso'];
        $etiquetas = [
            'total_cajas' => 'Total de cajas',
            'total_venta_producto' => 'Total venta producto',
            'total_descuentos' => 'Total de descuentos',
            'total_a_cobrar' => 'Total a cobrar',
        ];
        $cuadraTotales = true;
        foreach ($etiquetas as $k => $etiqueta) {
            if ($impreso[$k] === null) {
                continue;
            }
            $tol = $k === 'total_cajas' ? 0 : self::TOLERANCIA;
            if (abs($impreso[$k] - $calculado[$k]) > $tol) {
                $cuadraTotales = false;
                $decimales = $k === 'total_cajas' ? 0 : 2;
                $problemas[] = sprintf('%s: la suma de renglones da %s y el ticket dice %s. Puede faltar o sobrar un renglón.',
                    $etiqueta, self::fmt($calculado[$k], $decimales), self::fmt($impreso[$k], $decimales));
            }
        }

        $hayTotales = $impreso['total_a_cobrar'] !== null || $impreso['total_venta_producto'] !== null;
        if (!$hayTotales) {
            $problemas[] = 'No se leyeron los totales del ticket: no se pudo comprobar que estén todos los renglones.';
        }

        return [
            'ok' => empty($problemas),
            'calculado' => $calculado,
            'problemas' => $problemas,
        ];
    }

    private static function fmt(?float $n, int $dec = 2): string
    {
        return $n === null ? '—' : number_format($n, $dec);
    }

    // ── 3. Vinculación con el catálogo ──────────────────────────────────

    /** Unidades por caja sugeridas a partir de la clave: "CC2.50LRTP8" → 8, "CC1.00LTVRT12ETIQ" → 12 */
    public static function unidadesSugeridas(string $codigo): int
    {
        if (preg_match_all('/(?<![\d.])(\d{1,3})(?![\d.])/', $codigo, $m) && $m[1]) {
            $n = (int) end($m[1]);
            if ($n >= 1 && $n <= 200) {
                return $n;
            }
        }

        return 1;
    }

    private function vincular(SupplierNote $note, array $lineas): array
    {
        $codigos = ProductSupplierCode::where('supplier_id', $note->supplier_id)
            ->with('product:id,name')
            ->get()
            ->keyBy(fn ($c) => mb_strtoupper(trim($c->code)));
        $porBarcode = Product::whereNotNull('barcode')->where('barcode', '!=', '')
            ->get(['id', 'name', 'barcode'])->keyBy('barcode');
        $enNota = $note->details->pluck('product_id')->all();

        foreach ($lineas as &$l) {
            $clave = mb_strtoupper(trim($l['codigo']));
            $producto = null;
            $unidades = null;
            $vinculadoPor = null;

            // El OCR marca con "?" o "..." lo que no pudo leer: se usan como comodín
            // contra las claves ya aprendidas, y solo se vincula si hay una sola coincidencia
            $aprendida = $codigos->get($clave);
            if (!$aprendida && $clave !== '' && preg_match('/\?|\.\.\./', $clave)) {
                $patron = '/^' . str_replace(['\.\.\.', '\?'], ['.*', '.'], preg_quote($clave, '/')) . '$/u';
                $candidatas = $codigos->filter(fn ($c, $k) => preg_match($patron, $k));
                $aprendida = $candidatas->count() === 1 ? $candidatas->first() : null;
            }

            if ($aprendida && $aprendida->product) {
                $producto = $aprendida->product;
                $unidades = $aprendida->units_per_package;
                $vinculadoPor = 'codigo';
            } elseif ($clave !== '' && $porBarcode->has($l['codigo'])) {
                $producto = $porBarcode[$l['codigo']];
                $vinculadoPor = 'barcode';
            }

            $l['product_id'] = $producto?->id;
            $l['product_name'] = $producto?->name;
            $l['vinculado_por'] = $vinculadoPor;
            $l['unidades_por_caja'] = $unidades ?: self::unidadesSugeridas($l['codigo']);
            $l['en_nota'] = $producto ? in_array($producto->id, $enNota) : false;
        }

        return $lineas;
    }
}
