// Verificación en vivo de un ticket leído por OCR. Es la misma revisión que hace
// el servidor (TicketScanner::verificar), repetida aquí para que al corregir un
// número en pantalla las cuentas se vuelvan a comprobar al instante.

import { formatMoney as fmt } from './format';

const TOL = 0.05;
const round2 = (n) => Math.round(n * 100) / 100;
const num = (v) => (v === '' || v === null || v === undefined || Number.isNaN(Number(v)) ? null : Number(v));

export function lineAmount(l) {
  const cajas = num(l.cajas) ?? 0;
  const precio = num(l.precio_unitario);
  return precio === null ? num(l.importe) ?? 0 : round2(cajas * precio);
}

/** Piezas que entran al inventario: cajas × piezas por caja + botellas sueltas */
export function linePieces(l) {
  return (num(l.cajas) ?? 0) * Math.max(1, num(l.unidades_por_caja) ?? 1) + (num(l.botellas) ?? 0);
}

export function checkTicket(ticket, lines) {
  const problems = [];
  const active = lines.filter((l) => !l.ignorar);
  const amounts = active.map(lineAmount);
  const totalVenta = round2(amounts.reduce((s, a) => s + a, 0));
  const totalCajas = active.reduce((s, l) => s + (num(l.cajas) ?? 0), 0);
  const totalDesc = round2((ticket.descuentos || []).reduce((s, d) => s + Number(d.importe || 0), 0));
  const calculado = {
    total_cajas: totalCajas,
    total_venta_producto: totalVenta,
    total_descuentos: totalDesc,
    total_a_cobrar: round2(totalVenta + totalDesc),
  };

  const blockDiffs = {};
  for (const b of ticket.bloques || []) {
    if (b.subtotal === null || b.subtotal === undefined) continue;
    const of = active.filter((l) => l.ref === b.ref);
    if (!of.length) continue;
    const sum = round2(of.reduce((s, l) => s + lineAmount(l), 0));
    if (Math.abs(sum - b.subtotal) > TOL) {
      blockDiffs[b.ref] = round2(b.subtotal - sum);
      problems.push({ ref: b.ref, text: `Bloque Ref ${b.ref}: los renglones suman ${fmt(sum)} y su subtotal impreso es ${fmt(b.subtotal)} (diferencia de ${fmt(Math.abs(b.subtotal - sum))}).` });
    }
  }

  const impreso = ticket.impreso || {};
  const labels = {
    total_cajas: 'Total de cajas',
    total_venta_producto: 'Total venta producto',
    total_a_cobrar: 'Total a cobrar',
  };
  let totalsMatch = true;
  for (const [k, label] of Object.entries(labels)) {
    if (impreso[k] === null || impreso[k] === undefined) continue;
    const tol = k === 'total_cajas' ? 0 : TOL;
    if (Math.abs(impreso[k] - calculado[k]) > tol) {
      totalsMatch = false;
      const show = k === 'total_cajas' ? (n) => String(n) : fmt;
      problems.push({ text: `${label}: la suma da ${show(calculado[k])} y el ticket dice ${show(Number(impreso[k]))}.` });
    }
  }
  const hasTotals = impreso.total_a_cobrar != null || impreso.total_venta_producto != null;
  if (!hasTotals) problems.push({ text: 'No se leyeron los totales del ticket: revisa que estén todos los renglones.' });

  return { ok: problems.length === 0, totalsMatch: totalsMatch && hasTotals, calculado, problems, blockDiffs };
}
