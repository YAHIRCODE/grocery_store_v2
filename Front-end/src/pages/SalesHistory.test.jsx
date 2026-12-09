import { render, screen, fireEvent, cleanup } from '@testing-library/react';
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { MemoryRouter } from 'react-router-dom';
import SalesHistory from './SalesHistory';
import api from '../services/api';

vi.mock('../services/api', () => ({ default: { get: vi.fn() } }));

const line = {
  id: 1, sale_group_id: 'abcdef12-0000', created_at: '2026-03-10T18:30:00Z',
  payment_method: 'cash', status: 'completed', total_price: '36.00', quantity: 2,
};

const salesParams = () => api.get.mock.calls.filter(([url]) => url === '/sales').map(([, c]) => c.params);

describe('SalesHistory', () => {
  beforeEach(() => {
    api.get.mockReset();
    api.get.mockImplementation((url) => Promise.resolve(url === '/sales'
      ? { data: { data: [line], meta: { last_page: 3, total: 31 } } }
      : { data: [] }));
  });
  afterEach(cleanup);

  const renderPage = () => render(<MemoryRouter><SalesHistory /></MemoryRouter>);

  it('pide una página y avanza a la siguiente', async () => {
    renderPage();
    expect(await screen.findByText('Página 1 de 3')).toBeInTheDocument();
    expect(salesParams()).toEqual([{ page: 1, per_page: 15 }]);

    fireEvent.click(screen.getByLabelText('Página siguiente'));
    expect(await screen.findByText('Página 2 de 3')).toBeInTheDocument();
    expect(salesParams().at(-1)).toEqual({ page: 2, per_page: 15 });
  });

  it('filtra por fecha y vuelve a la primera página', async () => {
    renderPage();
    fireEvent.click(await screen.findByLabelText('Página siguiente'));
    fireEvent.change(screen.getByLabelText('Desde'), { target: { value: '2026-03-10' } });

    expect(await screen.findByText('Página 1 de 3')).toBeInTheDocument();
    expect(salesParams().at(-1)).toEqual({ page: 1, per_page: 15, desde: '2026-03-10' });
  });
});
