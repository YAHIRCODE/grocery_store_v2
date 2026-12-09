import { useState } from 'react';
import { FlaskConical, ShieldCheck, ShoppingCart, Package } from 'lucide-react';

// Cuentas de la demostración pública. La contraseña es la misma para las tres.
const DEMO_PASSWORD = 'Katy-udmqg-sm6xz';

const ACCOUNTS = [
  {
    role: 'Administrador',
    email: 'admin@abarroteskaty.test',
    sees: 'Ve todos los módulos.',
    Icon: ShieldCheck,
  },
  {
    role: 'Cajero',
    email: 'cajero@abarroteskaty.test',
    sees: 'Ve punto de venta, corte de caja y clientes.',
    Icon: ShoppingCart,
  },
  {
    role: 'Almacenista',
    email: 'almacen@abarroteskaty.test',
    sees: 'Ve inventario, notas de proveedor y proveedores.',
    Icon: Package,
  },
];

/**
 * Tarjeta con cuentas de prueba para el login. "Usar" solo rellena el formulario
 * (onUse recibe { email, password }); nunca lo envía.
 * Solo se muestra con VITE_DEMO_ACCOUNTS=true.
 */
export default function DemoAccounts({ onUse }) {
  const [lastUsed, setLastUsed] = useState(null);

  if (import.meta.env.VITE_DEMO_ACCOUNTS !== 'true') return null;

  function use(account) {
    onUse({ email: account.email, password: DEMO_PASSWORD });
    setLastUsed(account.role);
  }

  return (
    <section
      aria-labelledby="demo-accounts-title"
      className="bg-surface border border-border rounded-xl p-5 shadow-2xl flex flex-col gap-4"
    >
      <header className="flex items-start gap-3">
        <span className="flex items-center justify-center w-10 h-10 shrink-0 rounded-full bg-structural/20 border border-border">
          <FlaskConical size={20} className="text-accent" aria-hidden="true" />
        </span>
        <div className="min-w-0">
          <h2 id="demo-accounts-title" className="text-[16px] leading-[24px] font-semibold text-white">
            Cuentas de prueba
          </h2>
          <p className="text-[13px] leading-[18px] text-text-secondary">
            Datos de demostración; se restablecen cada noche.
          </p>
        </div>
      </header>

      <ul className="flex flex-col gap-2">
        {ACCOUNTS.map(({ role, email, sees, Icon }) => (
          <li
            key={role}
            className={`flex items-center gap-3 rounded-lg border bg-bg p-3 transition-colors ${
              lastUsed === role ? 'border-accent' : 'border-border'
            }`}
          >
            <Icon size={20} className="shrink-0 text-structural" aria-hidden="true" />
            <div className="min-w-0 flex-1">
              <p className="text-sm font-semibold text-white">{role}</p>
              <p className="text-[12px] leading-[16px] text-text-secondary">{sees}</p>
              <p className="mt-1 text-[12px] leading-[16px] text-text-secondary font-mono break-all">{email}</p>
            </div>
            <button
              type="button"
              onClick={() => use({ role, email })}
              aria-label={`Usar la cuenta de ${role} (${email})`}
              className="shrink-0 min-h-11 min-w-16 px-4 rounded-lg border border-accent/60 text-accent text-sm font-semibold hover:bg-accent/10 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent focus-visible:ring-offset-2 focus-visible:ring-offset-surface transition-colors"
            >
              Usar
            </button>
          </li>
        ))}
      </ul>

      <p role="status" className="sr-only">
        {lastUsed ? `Cuenta de ${lastUsed} cargada en el formulario. Falta presionar Iniciar sesión.` : ''}
      </p>
    </section>
  );
}
