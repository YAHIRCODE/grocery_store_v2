import { useState, useEffect, useCallback } from 'react';
import { Link, Navigate } from 'react-router-dom';
import { RefreshCw, ArrowRight } from 'lucide-react';
import { useAuth } from '../context/useAuth';
import api from '../services/api';
import { formatMoney as fmt, formatTime } from '../utils/format';
import { homeFor } from '../utils/roles';

const PAYMENT_LABEL = { cash: 'Efectivo', card: 'Tarjeta', transfer: 'Transferencia', mixed: 'Mixto', credit: 'Crédito' };

const longDate = new Intl.DateTimeFormat('es-MX', { weekday: 'long', day: 'numeric', month: 'long' });
const pct = (part, whole) => (whole > 0 ? Math.round((part / whole) * 100) : 0);

function Stat({ label, value, hint }) {
  return (
    <div className="min-w-0">
      <div className="text-sm text-label">{label}</div>
      <div className="mt-1 text-2xl font-semibold text-text-primary font-mono tabular-nums truncate">{value}</div>
      {hint && <div className="mt-0.5 text-xs text-text-secondary">{hint}</div>}
    </div>
  );
}

function Skeleton() {
  return (
    <div className="p-4 sm:p-8 space-y-6 animate-pulse" role="status" aria-live="polite" aria-busy="true">
      <span className="sr-only">Cargando resumen…</span>
      <div className="h-8 w-48 rounded bg-border/60" />
      <div className="h-40 rounded-lg bg-surface border border-border" />
      <div className="grid lg:grid-cols-3 gap-4">
        <div className="lg:col-span-2 h-72 rounded-lg bg-surface border border-border" />
        <div className="h-72 rounded-lg bg-surface border border-border" />
      </div>
    </div>
  );
}

export default function Dashboard() {
  const { user } = useAuth();
  const isAdmin = user?.role?.name === 'Administrador';
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null); // { forbidden: bool }
  const [updatedAt, setUpdatedAt] = useState(null);

  const fetchData = useCallback(() =>
    api.get('/dashboard')
      .then((res) => { setData(res.data); setUpdatedAt(new Date()); setError(null); })
      .catch((err) => setError({ forbidden: err.response?.status === 403 }))
      .finally(() => setLoading(false)), []);

  useEffect(() => { if (isAdmin) fetchData(); }, [isAdmin, fetchData]);

  const load = () => { setLoading(true); fetchData(); };

  // Solo el Administrador puede leer este resumen (la API responde 403 a los demás).
  if (user && !isAdmin) return <Navigate to={homeFor(user)} replace />;
  if (loading && !data) return <Skeleton />;

  if (error && !data) {
    return (
      <div className="p-8">
        <div role="alert" className="max-w-lg rounded-lg border border-border bg-surface p-6">
          <h1 className="text-lg font-semibold text-text-primary">
            {error.forbidden ? 'Tu usuario no puede ver el resumen' : 'No se pudo cargar el resumen'}
          </h1>
          <p className="mt-2 text-sm text-text-secondary">
            {error.forbidden
              ? 'El resumen de ventas solo está disponible para administradores.'
              : 'Revisa que el servidor esté encendido y tu conexión a internet, y vuelve a intentarlo.'}
          </p>
          <div className="mt-4 flex gap-3">
            {error.forbidden ? (
              <Link to={homeFor(user)} className="rounded bg-accent px-4 py-2 text-sm font-semibold text-bg">Ir a mi pantalla</Link>
            ) : (
              <button onClick={load} className="rounded bg-accent px-4 py-2 text-sm font-semibold text-bg">Reintentar</button>
            )}
          </div>
        </div>
      </div>
    );
  }

  const labels = data.diasLabels || [];
  // Laravel manda decimal:2 como texto; sin Number() la suma concatena
  const sales7 = (data.ventasData || []).map((v) => Number(v) || 0);
  const cost7 = (data.gastosData || []).map((v) => Number(v) || 0); // costo de la mercancía vendida por día
  const salesToday = Number(data.ventasHoyTotal || 0);
  const salesYesterday = Number(sales7[sales7.length - 2] || 0);
  const tickets = Number(data.ventasHoy || 0);
  const costToday = Number(data.costoVentasHoy || 0);
  const grossToday = salesToday - costToday;
  const avgTicket = tickets > 0 ? salesToday / tickets : 0;

  const totalSales7 = sales7.reduce((s, v) => s + v, 0);
  const totalCost7 = cost7.reduce((s, v) => s + v, 0);
  const gross7 = totalSales7 - totalCost7;

  const delta = salesToday - salesYesterday;
  const deltaPct = salesYesterday > 0 ? Math.round((delta / salesYesterday) * 100) : null;

  const lowStock = Number(data.productosConBajoStock || 0);
  const owed = Number(data.deudasPendientes || 0);
  const maxBar = Math.max(...sales7, 1);
  const transactions = data.ultimasVentas || [];

  return (
    <div className="p-8 space-y-6 max-w-[1400px]">
      <header className="flex flex-wrap items-end justify-between gap-4">
        <div>
          <h1 className="text-[28px] leading-9 font-bold text-text-primary tracking-tight">Resumen</h1>
          <p className="text-sm text-text-secondary first-letter:uppercase">
            {longDate.format(new Date())}
            {updatedAt && <> · Actualizado a las {formatTime(updatedAt.toISOString())}</>}
          </p>
        </div>
        <button
          onClick={load}
          disabled={loading}
          className="flex items-center gap-2 rounded border border-border px-3 py-2 text-sm font-semibold text-text-secondary hover:text-text-primary hover:border-text-secondary transition-colors disabled:opacity-60"
        >
          <RefreshCw size={16} className={loading ? 'animate-spin' : ''} aria-hidden="true" /> Actualizar
        </button>
      </header>

      {error && <p role="alert" className="text-sm text-error">No se pudo actualizar; se muestran los datos anteriores.</p>}

      <section aria-labelledby="hoy" className="rounded-lg border border-border bg-surface p-6">
        <h2 id="hoy" className="text-sm font-semibold text-label">Hoy</h2>
        <div className="mt-2 grid gap-6 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,2fr)] lg:items-end">
          <div>
            <div className="text-sm text-text-secondary">Vendiste</div>
            <div className="text-[44px] leading-[52px] font-bold text-text-primary font-mono tabular-nums tracking-tight">{fmt(salesToday)}</div>
            {tickets === 0 && <div className="text-sm text-text-secondary">Aún no hay ventas hoy.</div>}
            <div className="mt-1 text-sm">
              {deltaPct === null ? (
                <span className="text-text-secondary">Ayer no hubo ventas para comparar.</span>
              ) : (
                <span className={delta >= 0 ? 'text-success' : 'text-error'}>
                  {delta >= 0 ? '+' : '−'}{fmt(Math.abs(delta))} ({delta >= 0 ? '+' : '−'}{Math.abs(deltaPct)}%)
                  <span className="text-text-secondary"> contra ayer ({fmt(salesYesterday)})</span>
                </span>
              )}
            </div>
          </div>
          <div className="grid grid-cols-1 sm:grid-cols-3 gap-6 border-t border-border pt-4 lg:border-t-0 lg:border-l lg:pl-6 lg:pt-0">
            <Stat label="Tickets" value={tickets.toLocaleString('es-MX')} />
            <Stat label="Ticket promedio" value={fmt(avgTicket)} />
            <Stat label="Ganancia bruta" value={fmt(grossToday)} hint={`${pct(grossToday, salesToday)}% de margen`} />
          </div>
        </div>
      </section>

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <section aria-labelledby="semana" className="lg:col-span-2 rounded-lg border border-border bg-surface p-6">
          <div className="flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="semana" className="text-sm font-semibold text-label">Ventas de los últimos 7 días</h2>
            <span className="text-sm text-text-secondary">Total <span className="font-mono tabular-nums text-text-primary">{fmt(totalSales7)}</span></span>
          </div>
          {totalSales7 === 0 ? (
            <p className="mt-6 py-16 text-center text-sm text-text-secondary">Sin ventas en los últimos 7 días.</p>
          ) : (<>
          <div className="mt-6 flex h-56 items-end gap-3" role="img" aria-label={`Ventas por día: ${labels.map((l, i) => `${l} ${fmt(sales7[i])}`).join(', ')}`}>
            {sales7.map((v, i) => {
              const isToday = i === sales7.length - 1;
              return (
                <div key={labels[i] || i} className="flex h-full flex-1 flex-col items-center justify-end gap-1.5 min-w-0">
                  <span className={`hidden sm:block text-[11px] font-mono tabular-nums whitespace-nowrap ${isToday ? 'text-text-primary font-semibold' : 'text-text-secondary'}`}>
                    {v > 0 ? fmt(v).replace('.00', '') : '—'}
                  </span>
                  <div className={`w-full rounded-t ${isToday ? 'bg-label' : 'bg-structural'}`} style={{ height: `${Math.max((v / maxBar) * 100, v > 0 ? 2 : 0)}%` }} />
                </div>
              );
            })}
          </div>
          <div className="mt-2 flex gap-3 border-t border-border pt-2">
            {labels.map((l, i) => (
              <span key={l} className={`flex-1 text-center text-xs ${i === labels.length - 1 ? 'text-text-primary font-semibold' : 'text-text-secondary'}`}>
                {i === labels.length - 1 ? 'Hoy' : l}
              </span>
            ))}
          </div>
          </>)}
          <dl className="mt-6 grid grid-cols-1 sm:grid-cols-3 gap-6 border-t border-border pt-4">
            <div><dt className="text-sm text-label">Ventas</dt><dd className="font-mono tabular-nums text-text-primary">{fmt(totalSales7)}</dd></div>
            <div><dt className="text-sm text-label">Costo de mercancía</dt><dd className="font-mono tabular-nums text-text-primary">{totalCost7 > 0 ? '−' : ''}{fmt(totalCost7)}</dd></div>
            <div><dt className="text-sm text-label">Ganancia bruta</dt><dd className={`font-mono tabular-nums ${gross7 > 0 ? 'text-success' : gross7 < 0 ? 'text-error' : 'text-text-primary'}`}>{fmt(gross7)} <span className="text-text-secondary text-sm">({pct(gross7, totalSales7)}%)</span></dd></div>
          </dl>
        </section>

        <section aria-labelledby="atencion" className="rounded-lg border border-border bg-surface p-6 flex flex-col">
          <h2 id="atencion" className="text-sm font-semibold text-label">Requiere atención</h2>
          <ul className="mt-3 divide-y divide-border">
            <li>
              <Link to="/inventory?stock=low" className="group flex items-center justify-between gap-4 py-4">
                <div>
                  <div className={`text-2xl font-semibold font-mono tabular-nums ${lowStock > 0 ? 'text-warning' : 'text-text-primary'}`}>{lowStock}</div>
                  <div className="text-sm text-text-secondary">{lowStock === 1 ? 'producto por resurtir' : 'productos por resurtir'}</div>
                </div>
                <ArrowRight size={18} className="text-text-secondary group-hover:text-text-primary transition-colors" aria-hidden="true" />
              </Link>
            </li>
            <li>
              <Link to="/clients/debts" className="group flex items-center justify-between gap-4 py-4">
                <div>
                  <div className="text-2xl font-semibold font-mono tabular-nums text-text-primary">{fmt(owed)}</div>
                  <div className="text-sm text-text-secondary">te deben por fiado</div>
                </div>
                <ArrowRight size={18} className="text-text-secondary group-hover:text-text-primary transition-colors" aria-hidden="true" />
              </Link>
            </li>
          </ul>
        </section>
      </div>

      <section aria-labelledby="ultimas" className="rounded-lg border border-border bg-surface overflow-hidden">
        <div className="flex items-center justify-between px-6 py-4 border-b border-border">
          <h2 id="ultimas" className="text-sm font-semibold text-label">Últimas ventas</h2>
          <Link to="/sales-history" className="inline-flex min-h-6 items-center py-1 text-sm font-semibold text-accent hover:underline">Ver historial</Link>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead>
              <tr className="border-b border-border text-label">
                <th scope="col" className="px-6 py-2.5 font-semibold">Hora</th>
                <th scope="col" className="px-6 py-2.5 font-semibold">Cliente</th>
                <th scope="col" className="px-6 py-2.5 font-semibold">Forma de pago</th>
                <th scope="col" className="px-6 py-2.5 font-semibold text-right">Productos</th>
                <th scope="col" className="px-6 py-2.5 font-semibold text-right">Total</th>
              </tr>
            </thead>
            <tbody>
              {transactions.map((tx, i) => (
                <tr key={tx.sale_group_id ?? `${tx.fecha}-${i}`} className="border-b border-border last:border-0">
                  <td className="px-6 py-3 font-mono tabular-nums text-text-secondary">{formatTime(tx.fecha)}</td>
                  <td className="px-6 py-3 text-text-primary">
                    {tx.cliente || 'Público en general'}
                    {tx.status === 'cancelled' && <span className="ml-2 text-xs font-semibold text-error">Cancelada</span>}
                  </td>
                  <td className="px-6 py-3 text-text-secondary">{PAYMENT_LABEL[tx.payment_method] || tx.payment_method}</td>
                  <td className="px-6 py-3 text-right font-mono tabular-nums text-text-secondary">{tx.renglones}</td>
                  <td className={`px-6 py-3 text-right font-mono tabular-nums font-semibold ${tx.status === 'cancelled' ? 'text-text-secondary line-through' : 'text-text-primary'}`}>{fmt(tx.total)}</td>
                </tr>
              ))}
              {transactions.length === 0 && (
                <tr><td colSpan={5} className="px-6 py-8 text-center text-text-secondary">Todavía no hay ventas registradas.</td></tr>
              )}
            </tbody>
          </table>
        </div>
      </section>
    </div>
  );
}
