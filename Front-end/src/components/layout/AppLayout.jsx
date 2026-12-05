import { useState, useEffect } from 'react';
import { Navigate, Outlet } from 'react-router-dom';
import { PanelLeftClose, PanelLeftOpen, Menu } from 'lucide-react';
import { useAuth } from '../../context/useAuth';
import Sidebar from './Sidebar';
import DataToggle from '../../dev/DataToggle';

export default function AppLayout() {
  const { user, loading } = useAuth();
  const [collapsed, setCollapsed] = useState(() => localStorage.getItem('sidebarCollapsed') === 'true');
  const [mobileOpen, setMobileOpen] = useState(false);

  useEffect(() => {
    localStorage.setItem('sidebarCollapsed', String(collapsed));
  }, [collapsed]);

  if (loading) {
    return (
      <div className="bg-bg min-h-screen flex items-center justify-center">
        <span className="material-symbols-outlined text-accent animate-spin" style={{ fontSize: '40px' }}>
          progress_activity
        </span>
      </div>
    );
  }

  if (!user) {
    return <Navigate to="/login" replace />;
  }

  return (
    <div className="bg-bg min-h-screen text-on-surface antialiased">
      <Sidebar collapsed={collapsed} mobileOpen={mobileOpen} onNavigate={() => setMobileOpen(false)} />
      {mobileOpen && (
        <div className="md:hidden fixed inset-0 z-40 bg-black/50" onClick={() => setMobileOpen(false)} aria-hidden="true" />
      )}
      <button
        onClick={() => setMobileOpen(true)}
        aria-label="Abrir menú"
        aria-expanded={mobileOpen}
        className="md:hidden fixed bottom-4 left-4 z-40 w-11 h-11 flex items-center justify-center rounded-full bg-surface border border-border text-text-secondary shadow-lg hover:text-accent hover:border-accent"
      >
        <Menu size={20} aria-hidden="true" />
      </button>
      <button
        onClick={() => setCollapsed((prev) => !prev)}
        title={collapsed ? 'Mostrar menú' : 'Ocultar menú'}
        className={`hidden md:flex fixed top-5 z-40 w-7 h-7 items-center justify-center rounded-full bg-surface border border-border text-text-secondary hover:text-accent hover:border-accent transition-all duration-200 ${
          collapsed ? 'left-2' : 'left-[228px]'
        }`}
      >
        {collapsed ? <PanelLeftOpen size={16} /> : <PanelLeftClose size={16} />}
      </button>
      <main className={`ml-0 min-h-screen transition-all duration-200 ${collapsed ? 'md:ml-0 md:pl-11' : 'md:ml-60'}`}>
        <Outlet />
      </main>
      {import.meta.env.DEV && <DataToggle />}
    </div>
  );
}
