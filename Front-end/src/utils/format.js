// Formato de moneda único para toda la app: "$1,234.50" (pesos mexicanos).
const money = new Intl.NumberFormat('es-MX', {
  style: 'currency',
  currency: 'MXN',
  minimumFractionDigits: 2,
  maximumFractionDigits: 2,
});

export const formatMoney = (n) => money.format(Number(n || 0));

const time = new Intl.DateTimeFormat('es-MX', { hour: '2-digit', minute: '2-digit' });

// Laravel manda "2026-12-04 08:02:11" o ISO; ambos los entiende Date si se
// cambia el espacio por "T".
export const formatTime = (value) => {
  if (!value) return '';
  const d = new Date(String(value).replace(' ', 'T'));
  return Number.isNaN(d.getTime()) ? '' : time.format(d);
};
