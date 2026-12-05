import { useState, useEffect } from 'react';
import { AlertTriangle, Clock, DollarSign } from 'lucide-react';
import api from '../../services/api';
import { effectiveStatus, formatDate, daysUntil } from '../../utils/debts';
import { formatMoney as fmt } from '../../utils/format';


const STATUS_STYLE = {
  pending: { label: 'Pendiente', className: 'bg-warning/10 text-warning border border-warning/30' },
  overdue: { label: 'Vencido', className: 'bg-error/10 text-error border border-error/30' },
};

export default function DebtsReport() {
  const [debts, setDebts] = useState([]);
  const [loading, setLoading] = useState(true);
  const [filter, setFilter] = useState('all');

  useEffect(() => {
    api.get('/dashboard/reportes/deudas')
      .then((res) => setDebts((res.data?.data || []).map((d) => ({ ...d, status: effectiveStatus(d) }))))
      .catch(() => setDebts([]))
      .finally(() => setLoading(false));
  }, []);

  const filtered = debts.filter((d) => {
    if (filter === 'all') return true;
    return d.status === filter;
  });

  const totalPending = debts.filter((d) => d.status === 'pending').reduce((s, d) => s + Number(d.balance_due || 0), 0);
  const totalOverdue = debts.filter((d) => d.status === 'overdue').reduce((s, d) => s + Number(d.balance_due || 0), 0);
  const totalAll = totalPending + totalOverdue;

  return (
    <div className="space-y-6">
      <div className="flex items-end justify-between">
        <div>
          <h2 className="text-[32px] leading-[40px] tracking-tight font-bold text-text-primary">Reporte de Deudas</h2>
          <p className="text-sm text-text-secondary mt-1">{debts.length} deudas pendientes y vencidas de clientes.</p>
        </div>
        <div className="flex bg-surface p-1 rounded-lg border border-border w-fit">
          {[
            { key: 'all', label: 'Todas' },
            { key: 'pending', label: 'Pendientes' },
            { key: 'overdue', label: 'Vencidas' },
          ].map((f) => (
            <button
              key={f.key}
              onClick={() => setFilter(f.key)}
              className={`px-3 py-1 rounded text-[12px] leading-[16px] tracking-widest uppercase font-bold transition-colors ${
                filter === f.key
                  ? 'bg-structural/30 text-text-primary shadow-sm'
                  : 'text-text-secondary hover:text-text-primary'
              }`}
            >
              {f.label}
            </button>
          ))}
        </div>
      </div>

      <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div className="bg-surface p-4 rounded-lg border border-border hover:border-accent transition-colors group">
          <div className="flex justify-between items-start mb-3">
            <span className="text-[12px] leading-[16px] tracking-widest uppercase font-bold text-label">Total Deudas</span>
            <DollarSign size={20} className="text-text-secondary group-hover:text-accent transition-colors" />
          </div>
          <div className="font-mono text-[32px] leading-[40px] tracking-tight text-text-primary">{fmt(totalAll)}</div>
          <div className="text-sm text-text-secondary mt-1">{debts.length} deudas registradas</div>
        </div>

        <div className="bg-surface p-4 rounded-lg border border-border hover:border-accent transition-colors group">
          <div className="flex justify-between items-start mb-3">
            <span className="text-[12px] leading-[16px] tracking-widest uppercase font-bold text-label">Pendientes</span>
            <Clock size={20} className="text-text-secondary group-hover:text-accent transition-colors" />
          </div>
          <div className="font-mono text-[32px] leading-[40px] tracking-tight text-text-primary">{fmt(totalPending)}</div>
          <div className="text-sm text-text-secondary mt-1">{debts.filter((d) => d.status === 'pending').length} deudas</div>
        </div>

        <div className="bg-surface p-4 rounded-lg border border-border hover:border-error transition-colors group">
          <div className="flex justify-between items-start mb-3">
            <span className="text-[12px] leading-[16px] tracking-widest uppercase font-bold text-label">Vencidas</span>
            <AlertTriangle size={20} className="text-error group-hover:text-error transition-colors" />
          </div>
          <div className="font-mono text-[32px] leading-[40px] tracking-tight text-error">{fmt(totalOverdue)}</div>
          <div className="text-sm text-text-secondary mt-1">{debts.filter((d) => d.status === 'overdue').length} deudas</div>
        </div>
      </div>

      {loading ? (
        <div className="flex items-center justify-center h-64">
          <div className="text-text-secondary text-sm">Cargando deudas...</div>
        </div>
      ) : (
        <div className="bg-surface rounded-xl border border-border overflow-hidden">
          <div className="bg-border/30 px-6 py-3 grid grid-cols-12 gap-4 text-[12px] leading-[16px] tracking-widest uppercase font-bold text-label border-b border-border">
            <div className="col-span-3">Cliente</div>
            <div className="col-span-2">Venta</div>
            <div className="col-span-2">Inicio</div>
            <div className="col-span-2">Vencimiento</div>
            <div className="col-span-1 text-right">Saldo</div>
            <div className="col-span-2 text-center">Estado</div>
          </div>

          {filtered.length === 0 ? (
            <div className="py-12 text-center text-text-secondary">
              {filter === 'all' ? 'No hay deudas registradas' : `No hay deudas ${filter === 'pending' ? 'pendientes' : 'vencidas'}`}
            </div>
          ) : (
            filtered.map((d) => {
              const style = STATUS_STYLE[d.status] || STATUS_STYLE.pending;
              const clientName = d.client
                ? `${d.client.first_name || ''} ${d.client.last_name || ''}`
                : `Cliente #${d.client_id}`;
              const daysUntilDue = daysUntil(d.due_date) ?? 0;
              const isUrgent = d.status === 'overdue' || (d.status === 'pending' && daysUntilDue <= 7 && daysUntilDue >= 0);

              return (
                <div
                  key={d.id}
                  className={`grid grid-cols-12 gap-4 px-6 py-4 border-b border-border/50 hover:bg-border/20 transition-colors items-center ${isUrgent ? 'border-l-2 border-l-error' : ''}`}
                >
                  <div className="col-span-3">
                    <div className="text-sm text-text-primary font-medium truncate">{clientName}</div>
                    <div className="text-xs text-text-secondary font-mono">Deuda #{d.id}</div>
                  </div>
                  <div className="col-span-2 font-mono text-xs text-text-secondary truncate" title={d.sale_group_id}>
                    {d.sale_group_id ? d.sale_group_id.slice(0, 8) + '…' : '—'}
                  </div>
                  <div className="col-span-2 text-sm text-text-secondary">{formatDate(d.start_date)}</div>
                  <div className="col-span-2 text-sm text-text-secondary">{formatDate(d.due_date)}</div>
                  <div className="col-span-1 text-right font-mono text-sm text-error font-bold">{fmt(d.balance_due)}</div>
                  <div className="col-span-2 text-center">
                    <span className={`px-2 py-0.5 rounded text-[10px] font-bold ${style.className}`}>
                      {style.label}
                    </span>
                  </div>
                </div>
              );
            })
          )}
        </div>
      )}
    </div>
  );
}
