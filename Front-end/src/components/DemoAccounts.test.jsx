import { render, screen, fireEvent } from '@testing-library/react';
import { describe, it, expect, vi, afterEach } from 'vitest';
import { MemoryRouter } from 'react-router-dom';
import Login from '../pages/Login';
import { AuthContext } from '../context/authContextObject';

function renderLogin(loginMock = vi.fn()) {
  return render(
    <MemoryRouter>
      <AuthContext.Provider value={{ login: loginMock }}>
        <Login />
      </AuthContext.Provider>
    </MemoryRouter>
  );
}

afterEach(() => vi.unstubAllEnvs());

describe('DemoAccounts en el login', () => {
  it('no aparece si VITE_DEMO_ACCOUNTS no es "true"', () => {
    vi.stubEnv('VITE_DEMO_ACCOUNTS', 'false');
    renderLogin();
    expect(screen.queryByText('Cuentas de prueba')).not.toBeInTheDocument();
  });

  it('muestra las 3 cuentas con su nota', () => {
    vi.stubEnv('VITE_DEMO_ACCOUNTS', 'true');
    renderLogin();
    expect(screen.getByText('Cuentas de prueba')).toBeInTheDocument();
    expect(screen.getByText(/se restablecen cada noche/i)).toBeInTheDocument();
    expect(screen.getAllByRole('button', { name: /^usar la cuenta de/i })).toHaveLength(3);
    expect(screen.getByText('cajero@abarroteskaty.test')).toBeInTheDocument();
  });

  it('"Usar" rellena el formulario sin enviarlo', () => {
    vi.stubEnv('VITE_DEMO_ACCOUNTS', 'true');
    const login = vi.fn().mockResolvedValue({});
    renderLogin(login);

    fireEvent.click(screen.getByRole('button', { name: /usar la cuenta de almacenista/i }));

    expect(screen.getByPlaceholderText(/manager@abarroteskaty.com/i)).toHaveValue('almacen@abarroteskaty.test');
    expect(screen.getByPlaceholderText('••••••••')).toHaveValue('Katy-udmqg-sm6xz');
    expect(login).not.toHaveBeenCalled();

    fireEvent.click(screen.getByRole('button', { name: /iniciar sesión/i }));
    expect(login).toHaveBeenCalledWith('almacen@abarroteskaty.test', 'Katy-udmqg-sm6xz');
  });
});
