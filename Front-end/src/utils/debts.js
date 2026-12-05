// Utilidades de fechas y estado para deudas (clientes y proveedores).
//
// Laravel serializa los campos `date` como "2026-09-18T00:00:00.000000Z".
// `new Date()` lo interpreta como medianoche UTC, que en México (UTC-6) cae
// el día anterior; por eso se toma solo la parte YYYY-MM-DD y se construye
// la fecha en hora local.

export function parseDateOnly(value) {
  if (!value) return null;
  const m = String(value).match(/^(\d{4})-(\d{2})-(\d{2})/);
  if (!m) return null;
  return new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
}

const dateFmt = new Intl.DateTimeFormat('es-MX', { day: 'numeric', month: 'short', year: 'numeric' });

// "18 sept 2026"
export function formatDate(value) {
  const d = parseDateOnly(value);
  return d ? dateFmt.format(d) : '—';
}

// Días que faltan para la fecha (negativo = ya pasó). Hoy = 0.
export function daysUntil(value) {
  const d = parseDateOnly(value);
  if (!d) return null;
  const now = new Date();
  const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
  return Math.round((d - today) / 86400000);
}

// Estado real de la deuda: una deuda "pending" cuya fecha de vencimiento ya
// pasó se muestra y se cuenta como "overdue", aunque el backend todavía no
// la haya marcado (lo hace el comando programado debts:mark-overdue).
export function effectiveStatus(debt) {
  if (debt?.status === 'pending') {
    const days = daysUntil(debt.due_date);
    if (days !== null && days < 0) return 'overdue';
  }
  return debt?.status;
}
