import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Store, User, Lock, ArrowRight } from 'lucide-react';
import { useAuth } from '../context/useAuth';
import { homeFor } from '../utils/roles';

const DEMO_MODE = import.meta.env.VITE_DEMO_MODE === 'true';
// Cuentas públicas de demostración. Se definen al compilar:
// VITE_DEMO_ACCOUNTS = correos de administrador, cajero y almacenista (en ese
// orden, separados por coma) y VITE_DEMO_PASSWORD = su contraseña.
const DEMO_PASSWORD = import.meta.env.VITE_DEMO_PASSWORD || 'demo1234';
const DEMO_EMAILS = (import.meta.env.VITE_DEMO_ACCOUNTS
  || 'admin.demo@abarroteskaty.test,cajero.demo@abarroteskaty.test,almacen.demo@abarroteskaty.test')
  .split(',')
  .map((correo) => correo.trim());
const DEMO_ACCOUNTS = [
  { label: 'Administrador', email: DEMO_EMAILS[0], can: 'Ventas, inventario, reportes, fiado y fondos' },
  { label: 'Cajero', email: DEMO_EMAILS[1], can: 'Punto de venta, cobro y fiado' },
  { label: 'Almacenista', email: DEMO_EMAILS[2], can: 'Inventario y notas de proveedor (OCR de tickets)' },
].filter((account) => account.email);

export default function Login() {
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(false);
  const { login } = useAuth();
  const navigate = useNavigate();

  async function handleSubmit(e, credentials) {
    if (e) e.preventDefault();
    const submitEmail = credentials?.email ?? email;
    const submitPassword = credentials?.password ?? password;
    setError('');
    setLoading(true);
    try {
      const loggedUser = await login(submitEmail, submitPassword);
      navigate(homeFor(loggedUser));
    } catch {
      setError('Correo o contraseña incorrectos');
    } finally {
      setLoading(false);
    }
  }

  function handleDemoLogin(account) {
    setEmail(account.email);
    setPassword(DEMO_PASSWORD);
    handleSubmit(null, { email: account.email, password: DEMO_PASSWORD });
  }

  return (
    <div className="bg-bg text-text-primary min-h-screen flex items-center justify-center antialiased overflow-hidden relative">
      {/* Background Texture */}
      <div
        className="absolute inset-0 z-0 pointer-events-none opacity-20"
        style={{
          backgroundImage: 'radial-gradient(circle at 50% 50%, #222C3A 1px, transparent 1px)',
          backgroundSize: '24px 24px',
        }}
      />

      {/* Login Card */}
      <main className="relative z-10 w-full max-w-[440px] px-4 md:px-0">
        <div className="bg-surface border border-border rounded-xl p-8 shadow-2xl flex flex-col gap-6">
          {/* Header */}
          <div className="flex flex-col items-center text-center gap-2">
            <div className="flex items-center justify-center w-16 h-16 rounded-full bg-structural/20 border border-border mb-3">
              <Store size={32} className="text-accent" />
            </div>
            <h1 className="text-[32px] leading-[40px] font-bold text-accent tracking-tight">Abarrotes Katy</h1>
            <div className="flex flex-col gap-1 mt-2">
              <h2 className="text-[20px] leading-[28px] font-semibold text-text-primary">Bienvenido</h2>
              <p className="text-[14px] leading-[20px] text-text-secondary">Inicia sesión para gestionar tu tienda</p>
            </div>
          </div>

          {/* Form */}
          <form onSubmit={handleSubmit} className="flex flex-col gap-4 mt-2">
            {/* Email */}
            <div className="flex flex-col gap-2">
              <label className="text-[12px] leading-[16px] tracking-widest uppercase font-bold text-text-secondary">
                Usuario / Correo
              </label>
              <div className="relative group">
                <span className="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none text-text-secondary group-focus-within:text-accent transition-colors">
                  <User size={20} />
                </span>
                <input
                  type="text"
                  value={email}
                  onChange={(e) => setEmail(e.target.value)}
                  required
                  className="w-full bg-bg border border-border text-text-primary rounded-lg pl-[40px] pr-3 py-3 text-sm focus:outline-none focus:ring-1 focus:ring-accent focus:border-accent transition-all placeholder:text-text-secondary"
                  placeholder="manager@abarroteskaty.com"
                />
              </div>
            </div>

            {/* Password */}
            <div className="flex flex-col gap-2">
              <div className="flex justify-between items-center">
                <label className="text-[12px] leading-[16px] tracking-widest uppercase font-bold text-text-secondary">
                  Contraseña
                </label>
                <a href="#" className="text-sm text-accent hover:opacity-80 transition-colors">
                  ¿Olvidaste tu contraseña?
                </a>
              </div>
              <div className="relative group">
                <span className="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none text-text-secondary group-focus-within:text-accent transition-colors">
                  <Lock size={20} />
                </span>
                <input
                  type="password"
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                  required
                  className="w-full bg-bg border border-border text-text-primary rounded-lg pl-[40px] pr-3 py-3 text-sm focus:outline-none focus:ring-1 focus:ring-accent focus:border-accent transition-all placeholder:text-text-secondary"
                  placeholder="••••••••"
                />
              </div>
            </div>

            {/* Error */}
            {error && <p className="text-error text-sm">{error}</p>}

            {/* Submit */}
            <div className="mt-2">
              <button
                type="submit"
                disabled={loading}
                className="w-full bg-accent hover:opacity-90 text-bg font-semibold text-[20px] leading-[28px] py-3 rounded-lg transition-colors flex items-center justify-center gap-2 disabled:opacity-50"
              >
                {loading ? 'Ingresando...' : 'Iniciar Sesión'}
                <ArrowRight size={20} />
              </button>
            </div>
          </form>

          {/* Demo accounts */}
          {DEMO_MODE && (
            <section aria-labelledby="demo-title" className="border border-border rounded-lg bg-bg p-4 flex flex-col gap-3">
              <div>
                <h3 id="demo-title" className="text-[12px] leading-[16px] tracking-widest uppercase font-bold text-text-secondary">Demo: entra con un clic</h3>
                <p className="text-sm text-text-secondary mt-1">
                  Cuentas y datos de prueba. Cada rol ve solo sus módulos; la gestión de empleados y contraseñas está desactivada.
                </p>
              </div>
              <div className="flex flex-col gap-2">
                {DEMO_ACCOUNTS.map((account) => (
                  <button
                    key={account.email}
                    type="button"
                    onClick={() => handleDemoLogin(account)}
                    disabled={loading}
                    className="w-full text-left py-2.5 px-3 border border-border rounded-lg flex items-center justify-between gap-3 hover:border-accent focus:outline-none focus:ring-1 focus:ring-accent transition-colors disabled:opacity-50 group"
                  >
                    <span className="min-w-0">
                      <span className="block text-sm font-semibold text-text-primary group-hover:text-accent">Probar como {account.label}</span>
                      <span className="block text-[12px] leading-[16px] text-text-secondary">{account.can}</span>
                    </span>
                    <ArrowRight size={16} className="shrink-0 text-text-secondary group-hover:text-accent" aria-hidden="true" />
                  </button>
                ))}
              </div>
            </section>
          )}

          {/* Footer */}
          <div className="mt-4 text-center border-t border-border pt-4">
            <p className="text-sm text-text-secondary">
              ¿Problemas para iniciar sesión?{' '}
              <a href="#" className="text-text-secondary hover:text-text-primary transition-colors underline underline-offset-2">
                Contacta al administrador.
              </a>
            </p>
          </div>
        </div>
      </main>

      {/* Atmospheric glow */}
      <div className="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[600px] h-[600px] bg-accent/5 rounded-full blur-[100px] pointer-events-none z-0" />
    </div>
  );
}
