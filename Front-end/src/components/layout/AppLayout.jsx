import { useState, useEffect } from 'react';
import { Navigate, Outlet } from 'react-router-dom';
import { PanelLeftClose, PanelLeftOpen } from 'lucide-react';
import { useAuth } from '../../context/useAuth';
import Sidebar from './Sidebar';
import DataToggle from '../../dev/DataToggle';

export default function AppLayout() {
  const { user, loading } = useAuth();
  const [collapsed, setCollapsed] = useState(() => localStorage.getItem('sidebarCollapsed') === 'true');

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
      <Sidebar collapsed={collapsed} />
      <button
        onClick={() => setCollapsed((prev) => !prev)}
        title={collapsed ? 'Mostrar menú' : 'Ocultar menú'}
        className={`hidden md:flex fixed top-5 z-30 w-7 h-7 items-center justify-center rounded-full bg-surface border border-border text-text-secondary hover:text-accent hover:border-accent transition-all duration-200 ${
          collapsed ? 'left-2' : 'left-[228px]'
        }`}
      >
        {collapsed ? <PanelLeftOpen size={16} /> : <PanelLeftClose size={16} />}
      </button>
      <main className={`ml-0 min-h-screen transition-all duration-200 ${collapsed ? 'md:ml-0' : 'md:ml-60'}`}>
        <Outlet />
      </main>
      {import.meta.env.DEV && <DataToggle />}
    </div>
  );
}
