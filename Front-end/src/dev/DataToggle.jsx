import { DATA_STATES, currentDataState } from './breakFixtures';

// Selector de datos de /break-ui. Solo se monta en desarrollo (ver AppLayout).
// Recarga la página con ?data=... para que cada pantalla lea el dataset al montar.
export default function DataToggle() {
  const active = currentDataState();
  const pick = (key) => {
    const url = new URL(window.location.href);
    if (key === 'demo') url.searchParams.delete('data');
    else url.searchParams.set('data', key);
    window.location.assign(url.toString());
  };
  return (
    <div
      style={{
        position: 'fixed', bottom: 12, left: '50%', transform: 'translateX(-50%)', zIndex: 9999,
        display: 'flex', gap: 2, padding: 3, borderRadius: 999, background: '#d4d4d8',
        font: '12px/1 system-ui, sans-serif', boxShadow: '0 2px 8px rgba(0,0,0,.25)',
      }}
    >
      {DATA_STATES.map((s) => (
        <button
          key={s.key}
          type="button"
          onClick={() => pick(s.key)}
          style={{
            border: 0, borderRadius: 999, padding: '6px 10px', cursor: 'pointer',
            background: s.key === active ? '#fff' : 'transparent',
            color: '#18181b', fontWeight: s.key === active ? 600 : 400,
          }}
        >
          {s.label}
        </button>
      ))}
    </div>
  );
}
