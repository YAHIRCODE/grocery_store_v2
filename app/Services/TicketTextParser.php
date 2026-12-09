<?php

namespace App\Services;

/**
 * Convierte el TEXTO de un ticket (lo que devuelve un OCR clásico como
 * FreeOCR.ai) en la misma estructura que piden los modelos de visión.
 *
 * Es deterministico: solo toma números que aparecen escritos en el texto,
 * nunca los inventa. Si un renglón se lee mal, la verificación de
 * TicketScanner lo detecta al no cuadrar con los subtotales impresos.
 *
 * Formato esperado (ticket de entrega tipo Arca Continental):
 *   Ref: 6242763921
 *   CC2.50LRTP8   10 0   280.00   2800.00
 *   Promocion :                    -15.27
 *   SubTotal Cajas/Bot : 29/0
 *   SubTotal :           7763.75
 *   ...
 *   Total Cajas/Bot : 37/0
 *   Total venta producto : 8788.75
 *   Total Descuentos : -15.27
 *   Total a Cobrar : 8773.48
 *   Prestamo de envase/plastico solicitado:   <- desde aquí ya no hay compras
 */
class TicketTextParser
{
    private const NUM = '-?\$?\s?\d{1,3}(?:,\d{3})*(?:\.\d{1,2})|-?\$?\s?\d+(?:\.\d{1,2})';

    public static function parse(string $text): ?array
    {
        $lines = self::limpiar($text);

        $ref = null;
        $out = ['lineas' => [], 'descuentos' => [], 'bloques' => []];
        $bi = null; // índice del bloque (Ref) actual

        foreach ($lines as $line) {
            if (preg_match('/prestamo\s+de\s+envase|saldo\s+anterior|pagar[eé]/iu', $line)) {
                break;
            }

            if (preg_match('/\bRef\s*[:.]?\s*(\d{6,})/i', $line, $m)) {
                $ref = $m[1];
                // Si el Ref ya apareció (traslape entre trozos de la foto), la
                // lectura nueva reemplaza a la anterior, que suele venir cortada
                $previo = array_search($ref, array_column($out['bloques'], 'ref'), true);
                if ($previo !== false) {
                    $out['lineas'] = array_values(array_filter($out['lineas'], fn ($l) => $l['ref'] !== $ref));
                    $out['descuentos'] = array_values(array_filter($out['descuentos'], fn ($d) => $d['ref'] !== $ref));
                    $out['bloques'][$previo] = ['ref' => $ref, 'subtotal_cajas' => null, 'subtotal' => null];
                    $bi = $previo;
                } else {
                    $out['bloques'][] = ['ref' => $ref, 'subtotal_cajas' => null, 'subtotal' => null];
                    $bi = array_key_last($out['bloques']);
                }
                continue;
            }

            // Totales del ticket (antes que los subtotales: "Total" vs "SubTotal")
            if (preg_match('/^\s*Total\s+Cajas\s*\/?\s*Bot\D*(\d+)/i', $line, $m)) {
                $out['total_cajas'] = (int) $m[1];
                continue;
            }
            if (preg_match('/^\s*Total\s+venta\s+producto\D*?(' . self::NUM . ')/iu', $line, $m)) {
                $out['total_venta_producto'] = self::num($m[1]);
                continue;
            }
            if (preg_match('/^\s*Total\s+Descuentos?\D*?(' . self::NUM . ')/iu', $line, $m)) {
                $out['total_descuentos'] = -abs(self::num($m[1]));
                continue;
            }
            if (preg_match('/^\s*Total\s+a\s+Cobrar\D*?(' . self::NUM . ')/iu', $line, $m)) {
                $out['total_a_cobrar'] = self::num($m[1]);
                continue;
            }

            if (preg_match('/Sub\s*Total\s+Cajas\s*\/?\s*Bot\D*(\d+)/i', $line, $m)) {
                if ($bi !== null) {
                    $out['bloques'][$bi]['subtotal_cajas'] = (int) $m[1];
                }
                continue;
            }
            if (preg_match('/Sub\s*Total\s+Descuento/i', $line)) {
                continue; // ya se cuenta con los renglones "Promocion"
            }
            if (preg_match('/Sub\s*Total\s*:?\s*(' . self::NUM . ')/i', $line, $m)) {
                if ($bi !== null && $out['bloques'][$bi]['subtotal'] === null) {
                    $out['bloques'][$bi]['subtotal'] = self::num($m[1]);
                }
                continue;
            }

            if (preg_match('/Promo|Descuento|Bonifica/iu', $line) && preg_match_all('/' . self::NUM . '/', $line, $m)) {
                $imp = self::num(end($m[0]));
                if ($imp != 0) {
                    $out['descuentos'][] = ['ref' => $ref, 'descripcion' => 'Promoción', 'importe' => -abs($imp)];
                }
                continue;
            }

            // Renglón de producto: CLAVE  cajas botellas  precio  importe
            // La clave puede traer un espacio ("CC2.50LRTP 8"): se toma todo lo que
            // queda antes de los 4 números finales y se le quitan los espacios.
            // El OCR pone "?" o "..." donde no pudo leer un carácter de la clave
            // Cajas/botellas llegan como "10 0" (FreeOCR) o como "10.0" (GLM-OCR)
            if (preg_match('/^\s*([A-Z.?][A-Z0-9.\-\/? ]{2,}?)\s+(\d{1,4})(?:\s+|\.)(\d{1,3})\s+(' . self::NUM . ')\s+(' . self::NUM . ')\s*$/iu', $line, $m)) {
                $out['lineas'][] = [
                    'ref' => $ref,
                    'codigo' => strtoupper(str_replace(' ', '', $m[1])),
                    'cajas' => (int) $m[2],
                    'botellas' => (int) $m[3],
                    'precio_unitario' => self::num($m[4]),
                    'importe' => self::num($m[5]),
                ];
                continue;
            }
            // Variante sin columna de botellas: CLAVE cajas precio importe
            if (preg_match('/^\s*([A-Z.?][A-Z0-9.\-\/?]{2,})\s+(\d{1,4})\s+(' . self::NUM . ')\s+(' . self::NUM . ')\s*$/iu', $line, $m)
                && str_contains($m[3], '.')) {
                $out['lineas'][] = [
                    'ref' => $ref,
                    'codigo' => strtoupper($m[1]),
                    'cajas' => (int) $m[2],
                    'botellas' => 0,
                    'precio_unitario' => self::num($m[3]),
                    'importe' => self::num($m[4]),
                ];
            }
        }

        return $out['lineas'] ? $out : null;
    }

    /** Texto por renglón, sin markdown/HTML, con los ceros tachados (Ø) como 0 */
    private static function limpiar(string $text): array
    {
        $t = str_replace(['Ø', 'ø', '∅', 'θ'], '0', $text);
        // Tablas HTML del OCR: cada fila a un renglón, celdas separadas por espacio
        $t = preg_replace('/<\/(tr|p|div|h\d)>|<br\s*\/?>/i', "\n", $t);
        $t = preg_replace('/<\/t[dh]>/i', '  ', $t);
        $t = strip_tags($t);
        $t = html_entity_decode($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Tablas markdown y énfasis
        $t = preg_replace('/\|/', '  ', $t);
        $t = preg_replace('/^\s*:?-{3,}.*$/m', '', $t);
        $t = preg_replace('/[*_`#>]+/', ' ', $t);

        return array_values(array_filter(array_map('trim', preg_split('/\R/u', $t)), fn ($l) => $l !== ''));
    }

    private static function num(string $s): float
    {
        return (float) str_replace(['$', ',', ' '], '', $s);
    }
}
