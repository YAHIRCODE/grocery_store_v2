import { useState, useEffect, useRef, useMemo } from 'react';
import { useNavigate } from 'react-router-dom';
import {
  Search, Minus, Plus, Trash2, User, X,
  Banknote, CreditCard, Split, CheckCircle, Calendar, History,
  ArrowLeftRight, AlertCircle, AlertTriangle, Clock,
} from 'lucide-react';
import api from '../services/api';
import { formatMoney as fmt, formatTime } from '../utils/format';
import { currentDataState, productsFixture, cartFixture } from '../dev/breakFixtures';

const PAYMENT_METHODS = [
  { key: 'cash', label: 'Efectivo', icon: Banknote },
  { key: 'card', label: 'Tarjeta', icon: CreditCard },
  { key: 'transfer', label: 'Transferencia', icon: ArrowLeftRight },
  { key: 'mixed', label: 'Mixto', icon: Split },
  { key: 'credit', label: 'Crédito', icon: Calendar },
];

const BILLS = [20, 50, 100, 200, 500, 1000];

const round2 = (n) => Math.round(n * 100) / 100;

const fieldLabel = 'text-xs font-semibold text-label';
const moneyInput =
  'w-full bg-surface border border-border rounded pl-7 pr-3 py-2 text-base font-mono tabular-nums text-text-primary focus:outline-none focus:border-accent focus:ring-1 focus:ring-accent';

const nf = new Intl.NumberFormat('es-MX');

export default function PointOfSale() {
  const navigate = useNavigate();
  const searchRef = useRef(null);
  const rowRefs = useRef({});
  const pickerRef = useRef(null);

  const [catalog, setCatalog] = useState([]);
  const [catalogError, setCatalogError] = useState(false);
  const [cart, setCart] = useState(() => cartFixture(currentDataState()) ?? []);
  const [lastLineId, setLastLineId] = useState(null);
  const [paymentMethod, setPaymentMethod] = useState('cash');
  const [cashAmount, setCashAmount] = useState('');
  const [cardAmount, setCardAmount] = useState('');
  const [cardRef, setCardRef] = useState('');
  const [transferAmount, setTransferAmount] = useState('');
  const [searchQuery, setSearchQuery] = useState('');
  const [highlight, setHighlight] = useState(-1);
  const [clientId, setClientId] = useState(null);
  const [clientName, setClientName] = useState('Público en General');
  const [submitting, setSubmitting] = useState(false);
  // { type: 'success' | 'error', text, change? }
  const [message, setMessage] = useState(null);
  const [dueDate, setDueDate] = useState('');
  const [defaultDue] = useState(() => new Date(Date.now() + 30 * 86400000).toISOString().slice(0, 10));
  // undefined = verificando, null = sin turno, objeto = turno abierto
  const [shift, setShift] = useState(undefined);

  const [clients, setClients] = useState([]);
  const [clientSearch, setClientSearch] = useState('');
  const [showClientPicker, setShowClientPicker] = useState(false);

  const focusSearch = () => requestAnimationFrame(() => searchRef.current?.focus());

  const loadCatalog = () =>
    api.get('/products')
      .then((res) => { setCatalog(productsFixture(currentDataState()) ?? (Array.isArray(res.data) ? res.data : [])); setCatalogError(false); })
      .catch(() => setCatalogError(true));

  useEffect(() => {
    loadCatalog();
    api.get('/clients').then((res) => setClients(res.data?.data || [])).catch(() => {});
    api.get('/cash-registers/active')
      .then((res) => setShift(res.data?.data?.id ? res.data.data : null))
      // Si no se pudo verificar, no se bloquea el cobro: el backend valida de todos modos.
      .catch(() => setShift(false));
  }, []);

  // Un lector de códigos "teclea" sobre lo que tenga el foco. Si el foco se
  // perdió (quedó en <body>), las teclas imprimibles regresan al buscador.
  useEffect(() => {
    const onKey = (e) => {
      if (e.ctrlKey || e.metaKey || e.altKey) return;
      const tag = document.activeElement?.tagName;
      if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') return;
      if (e.key.length === 1) searchRef.current?.focus();
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, []);

  useEffect(() => {
    if (!showClientPicker) return;
    const onDown = (e) => { if (pickerRef.current && !pickerRef.current.contains(e.target)) setShowClientPicker(false); };
    const onEsc = (e) => { if (e.key === 'Escape') setShowClientPicker(false); };
    document.addEventListener('mousedown', onDown);
    document.addEventListener('keydown', onEsc);
    return () => { document.removeEventListener('mousedown', onDown); document.removeEventListener('keydown', onEsc); };
  }, [showClientPicker]);

  useEffect(() => {
    if (lastLineId) rowRefs.current[lastLineId]?.scrollIntoView({ block: 'nearest' });
  }, [lastLineId, cart]);

  // "3*7501055300075" agrega 3 piezas del código.
  const parsedQuery = useMemo(() => {
    const m = searchQuery.trim().match(/^(\d{1,3})\s*\*\s*(.+)$/);
    return m ? { qty: Math.max(1, parseInt(m[1], 10)), text: m[2].trim() } : { qty: 1, text: searchQuery.trim() };
  }, [searchQuery]);

  const searchResults = useMemo(() => {
    const q = parsedQuery.text.toLowerCase();
    if (!q) return [];
    return catalog
      .filter((p) => p.name?.toLowerCase().includes(q) || p.barcode?.toLowerCase().includes(q) || p.sku?.toLowerCase().includes(q))
      .slice(0, 8);
  }, [catalog, parsedQuery.text]);

  const filteredClients = clients.filter((c) => {
    const q = clientSearch.toLowerCase();
    const full = `${c.first_name || ''} ${c.last_name || ''}`.toLowerCase();
    return full.includes(q) || c.phone?.includes(q) || c.email?.toLowerCase().includes(q);
  });

  const selectClient = (c) => {
    setClientId(c.id);
    setClientName(`${c.first_name} ${c.last_name}`);
    setShowClientPicker(false);
    setClientSearch('');
  };

  const clearClient = () => {
    setClientId(null);
    setClientName('Público en General');
    setShowClientPicker(false);
    setClientSearch('');
  };

  const addToCart = (product, qty = 1) => {
    const weightUnit = product.saleUnits?.find((u) => u.unit_type === 'weight');
    const lineId = `${product.id}-${Date.now()}-${Math.random()}`;
    setMessage(null);

    if (weightUnit) {
      // Cada línea por peso va aparte: los gramos se ajustan por línea.
      setCart((prev) => [...prev, {
        lineId, product_id: product.id, name: product.name, barcode: product.barcode || '',
        unitType: 'weight', pricePerKg: Number(weightUnit.unit_price), grams: 250, qty: 1,
      }]);
      setLastLineId(lineId);
      setSearchQuery('');
      setHighlight(-1);
      // Se enfoca el campo de gramos para capturar el peso real.
      requestAnimationFrame(() => document.getElementById(`grams-${lineId}`)?.select());
      return;
    }

    let touched = lineId;
    setCart((prev) => {
      const existing = prev.find((item) => item.product_id === product.id && item.unitType !== 'weight');
      if (existing) {
        touched = existing.lineId;
        return prev.map((item) => (item.lineId === existing.lineId ? { ...item, qty: item.qty + qty } : item));
      }
      return [...prev, {
        lineId, product_id: product.id, name: product.name, barcode: product.barcode || '',
        unitType: 'unit', price: Number(product.price), qty, stock: product.stock,
      }];
    });
    setLastLineId(touched);
    setSearchQuery('');
    setHighlight(-1);
    focusSearch();
  };

  const handleSearchKey = (e) => {
    if (e.key === 'ArrowDown' && searchResults.length) {
      e.preventDefault();
      setHighlight((h) => (h + 1) % searchResults.length);
    } else if (e.key === 'ArrowUp' && searchResults.length) {
      e.preventDefault();
      setHighlight((h) => (h <= 0 ? searchResults.length - 1 : h - 1));
    } else if (e.key === 'Escape') {
      setSearchQuery('');
      setHighlight(-1);
    } else if (e.key === 'Enter') {
      e.preventDefault();
      const { qty, text } = parsedQuery;
      if (!text) return;
      const exact = catalog.find((p) => p.barcode === text || p.sku === text);
      const pick = exact || (highlight >= 0 ? searchResults[highlight] : null) || (searchResults.length === 1 ? searchResults[0] : null);
      if (pick) addToCart(pick, qty);
      else if (searchResults.length > 1) setHighlight(0);
      else setMessage({ type: 'error', text: `No se encontró ningún producto con "${text}".` });
    }
  };

  const setQty = (lineId, qty) => {
    setCart((prev) => prev.map((item) => (item.lineId === lineId ? { ...item, qty: Math.max(1, qty || 1) } : item)));
  };

  const updateGrams = (lineId, grams) => {
    setCart((prev) => prev.map((item) => (item.lineId === lineId ? { ...item, grams: Math.max(1, parseInt(grams, 10) || 0) } : item)));
  };

  const [removed, setRemoved] = useState(null); // { item, index } para deshacer
  const removeItem = (lineId) => {
    setCart((prev) => {
      const index = prev.findIndex((i) => i.lineId === lineId);
      if (index >= 0) setRemoved({ item: prev[index], index });
      return prev.filter((item) => item.lineId !== lineId);
    });
    focusSearch();
  };
  const undoRemove = () => {
    if (!removed) return;
    setCart((prev) => { const next = [...prev]; next.splice(removed.index, 0, removed.item); return next; });
    setLastLineId(removed.item.lineId);
    setRemoved(null);
    focusSearch();
  };
  useEffect(() => {
    if (!removed) return;
    const t = setTimeout(() => setRemoved(null), 6000);
    return () => clearTimeout(t);
  }, [removed]);

  const clearCart = () => {
    if (cart.length === 0) return;
    if (!window.confirm(`¿Cancelar la venta y quitar ${cart.length} ${cart.length === 1 ? 'producto' : 'productos'}?`)) return;
    setCart([]);
    setRemoved(null);
    setCashAmount('');
    setCardAmount('');
    setTransferAmount('');
    focusSearch();
  };

  const lineTotal = (item) => (item.unitType === 'weight' ? (item.pricePerKg / 1000) * item.grams : item.price * item.qty);

  const subtotal = round2(cart.reduce((sum, item) => sum + lineTotal(item), 0));
  const totalItems = cart.reduce((sum, item) => sum + (item.unitType === 'weight' ? 1 : item.qty), 0);
  const todayStr = new Date().toISOString().slice(0, 10);

  const cashNum = parseFloat(cashAmount) || 0;
  const cardNum = cardAmount === '' ? round2(Math.max(0, subtotal - cashNum)) : parseFloat(cardAmount) || 0;
  const transferNum = transferAmount === '' ? subtotal : parseFloat(transferAmount) || 0;

  const paid =
    paymentMethod === 'cash' ? cashNum
      : paymentMethod === 'card' ? subtotal
        : paymentMethod === 'transfer' ? transferNum
          : paymentMethod === 'mixed' ? round2(cashNum + cardNum)
            : subtotal;
  const missing = round2(Math.max(0, subtotal - paid));
  const change = paymentMethod === 'cash' ? round2(Math.max(0, cashNum - subtotal)) : 0;

  const quickBills = useMemo(() => BILLS.filter((b) => b > subtotal).slice(0, 3), [subtotal]);

  const blockReason =
    cart.length === 0 ? 'Agrega productos para cobrar'
      : shift === null ? 'Abre un turno de caja para cobrar'
        : paymentMethod === 'credit' && !clientId ? 'Elige un cliente para vender a crédito'
          : paymentMethod === 'cash' && cashAmount === '' ? 'Captura cuánto te dio el cliente'
            : missing > 0 ? `Faltan ${fmt(missing)}`
              : null;

  const handleFinalizeSale = async () => {
    if (blockReason || submitting) return;
    setSubmitting(true);
    setMessage(null);
    try {
      const payload = {
        products: cart.map((item) =>
          item.unitType === 'weight'
            ? { product_id: item.product_id, sale_unit_type: 'weight', weight_grams: item.grams }
            : { product_id: item.product_id, quantity: item.qty }
        ),
        payment_method: paymentMethod,
        cash_amount: paymentMethod === 'cash' || paymentMethod === 'mixed' ? cashNum : 0,
        // Tarjeta: el terminal cobra el total exacto.
        card_amount: paymentMethod === 'card' ? subtotal : paymentMethod === 'mixed' ? cardNum : 0,
        transfer_amount: paymentMethod === 'transfer' ? transferNum : 0,
      };
      if ((paymentMethod === 'card' || paymentMethod === 'mixed') && cardRef.trim()) payload.card_reference = cardRef.trim();
      if (clientId) payload.client_id = clientId;
      const res = await api.post('/sales', payload);

      if (paymentMethod === 'credit' && clientId) {
        await api.post('/client-debts', {
          client_id: clientId,
          sale_group_id: res.data.sale_group_id,
          start_date: todayStr,
          due_date: dueDate || defaultDue,
          balance_due: res.data.total,
          original_amount: res.data.total,
          status: 'pending',
        });
      }

      setMessage(paymentMethod === 'credit'
        ? { type: 'success', text: `Crédito registrado a ${clientName}. Vence el ${dueDate || defaultDue}.` }
        : { type: 'success', text: 'Venta registrada.', change: Number(res.data.change_amount || 0) });
      setCart([]);
      setRemoved(null);
      setCashAmount('');
      setCardAmount('');
      setCardRef('');
      setTransferAmount('');
      setDueDate('');
      if (paymentMethod === 'credit') clearClient();
      setPaymentMethod('cash');
      loadCatalog(); // el stock cambió
    } catch (err) {
      setMessage({ type: 'error', text: err.response?.data?.message || 'No se pudo registrar la venta. Revisa la conexión e intenta de nuevo.' });
    } finally {
      setSubmitting(false);
      focusSearch();
    }
  };

  const onAmountKey = (e) => { if (e.key === 'Enter') { e.preventDefault(); handleFinalizeSale(); } };

  const iconBtn = 'w-8 h-8 rounded flex items-center justify-center text-text-secondary hover:text-text-primary hover:bg-border press focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent';

  return (
    <div className="h-screen flex flex-col overflow-hidden">
      <header className="relative w-full h-16 bg-surface border-b border-border flex items-center gap-4 px-6 z-30 shrink-0">
        <h1 className="sr-only">Punto de venta</h1>
        <div className="flex-1 max-w-2xl relative">
          <Search size={20} className="absolute left-3 top-1/2 -translate-y-1/2 text-text-secondary pointer-events-none" aria-hidden="true" />
          <input
            ref={searchRef}
            autoFocus
            role="combobox"
            aria-expanded={searchResults.length > 0}
            aria-controls="pos-search-results"
            aria-label="Escanear código de barras o buscar producto"
            className="w-full bg-bg border border-border rounded-lg pl-10 pr-4 py-2.5 text-base text-text-primary focus:outline-none focus:border-accent focus:ring-1 focus:ring-accent transition-colors placeholder:text-text-secondary"
            placeholder="Escanea o busca un producto  ·  3*código para varias piezas"
            type="text"
            value={searchQuery}
            onChange={(e) => { setSearchQuery(e.target.value); setHighlight(-1); }}
            onKeyDown={handleSearchKey}
          />
          {parsedQuery.text && (
            <div id="pos-search-results" role="listbox" className="absolute top-full left-0 mt-1 w-full min-w-[22rem] bg-surface border border-border rounded-lg shadow-xl z-50 max-h-96 overflow-y-auto">
              {catalogError && <div className="px-4 py-3 text-sm text-error">No se pudo cargar el catálogo de productos.</div>}
              {!catalogError && searchResults.length === 0 && (
                <div className="px-4 py-3 text-sm text-text-secondary">Sin resultados para “{parsedQuery.text}”</div>
              )}
              {searchResults.map((p, i) => {
                const weightUnit = p.saleUnits?.find((u) => u.unit_type === 'weight');
                const stock = Number(p.stock ?? 0);
                const out = !weightUnit && stock <= 0;
                return (
                  <button
                    key={p.id}
                    role="option"
                    aria-selected={i === highlight}
                    onMouseEnter={() => setHighlight(i)}
                    onClick={() => addToCart(p, parsedQuery.qty)}
                    className={`w-full flex items-center justify-between gap-4 px-4 py-2.5 text-left transition-colors ${i === highlight ? 'bg-border/60' : 'hover:bg-border/40'}`}
                  >
                    <div className="min-w-0">
                      <div className="text-sm text-text-primary font-semibold truncate">{p.name}</div>
                      <div className="text-xs text-text-secondary flex gap-3">
                        {p.barcode && <span className="font-mono">{p.barcode}</span>}
                        {!weightUnit && (
                          <span className={out ? 'text-error font-semibold' : stock <= (p.min_stock || 0) ? 'text-warning' : ''}>
                            {out ? 'Sin stock' : `${nf.format(stock)} en stock`}
                          </span>
                        )}
                      </div>
                    </div>
                    <span className="font-mono text-text-primary text-sm tabular-nums whitespace-nowrap shrink-0">
                      {parsedQuery.qty > 1 && <span className="text-text-secondary">{parsedQuery.qty} × </span>}
                      {weightUnit ? `${fmt(weightUnit.unit_price)}/kg` : fmt(p.price)}
                    </span>
                  </button>
                );
              })}
            </div>
          )}
        </div>

        <div className="ml-auto flex items-center gap-3">
          {shift && (
            <span className="hidden lg:flex items-center gap-1.5 text-sm text-text-secondary">
              <Clock size={16} aria-hidden="true" /> Turno abierto desde {formatTime(shift.opened_at || shift.created_at)}
            </span>
          )}
          <button
            onClick={() => navigate('/sales-history')}
            className="flex items-center gap-2 px-3 py-2 rounded text-text-secondary hover:bg-border hover:text-text-primary press text-sm font-semibold"
          >
            <History size={20} aria-hidden="true" /> Historial
          </button>
        </div>
      </header>

      {shift === null && (
        <div role="alert" className="mx-4 mt-4 flex items-center justify-between gap-4 rounded-lg border border-warning/40 bg-warning/10 px-4 py-3 text-sm text-warning">
          <span className="flex items-center gap-2 font-semibold"><AlertTriangle size={18} aria-hidden="true" /> No tienes un turno de caja abierto. Ábrelo para poder cobrar.</span>
          <button onClick={() => navigate('/cash-out')} className="shrink-0 rounded border border-warning/60 px-3 py-1.5 font-semibold hover:bg-warning/15 press">
            Abrir turno
          </button>
        </div>
      )}

      <div className="flex-1 flex flex-col md:flex-row overflow-y-auto md:overflow-hidden p-4 gap-4 min-h-0">
        <section aria-label="Carrito" className="flex-1 min-w-0 min-h-[24rem] md:min-h-0 bg-surface border border-border rounded-lg flex flex-col overflow-hidden">
          <div className="grid grid-cols-[minmax(7rem,1fr)_6.5rem_8rem_2rem] xl:grid-cols-[minmax(10rem,1fr)_7rem_7.5rem_8rem_2rem] gap-2 xl:gap-3 px-4 py-3 border-b border-border text-xs font-semibold text-label items-center">
            <div>Producto</div>
            <div className="text-center">Cantidad</div>
            <div className="text-right hidden xl:block">Precio</div>
            <div className="text-right">Importe</div>
            <div />
          </div>

          <div className="flex-1 overflow-y-auto bg-bg">
            {cart.map((item) => (
              <div
                key={item.lineId}
                ref={(el) => { rowRefs.current[item.lineId] = el; }}
                className={`grid grid-cols-[minmax(7rem,1fr)_6.5rem_8rem_2rem] xl:grid-cols-[minmax(10rem,1fr)_7rem_7.5rem_8rem_2rem] gap-2 xl:gap-3 px-4 py-2.5 border-b border-border items-center transition-colors ${item.lineId === lastLineId ? 'bg-accent/5' : 'hover:bg-surface'}`}
              >
                <div className="min-w-0">
                  <div className="text-sm text-text-primary font-semibold line-clamp-2">{item.name}</div>
                  <div className="text-xs text-text-secondary truncate">
                    <span className="xl:hidden font-mono tabular-nums">{item.unitType === 'weight' ? `${fmt(item.pricePerKg)}/kg` : fmt(item.price)}{item.barcode && ' · '}</span>
                    {item.barcode && <span className="font-mono">{item.barcode}</span>}
                  </div>
                  {item.unitType !== 'weight' && item.stock != null && item.qty > Number(item.stock) && (
                    <div className="text-xs font-semibold text-warning">
                      {Number(item.stock) <= 0 ? 'Sin stock en sistema' : `Solo hay ${nf.format(Number(item.stock))} en sistema`}
                    </div>
                  )}
                </div>
                {item.unitType === 'weight' ? (
                  <label className="flex items-center justify-center gap-1">
                    <input
                      id={`grams-${item.lineId}`}
                      type="number"
                      min="1"
                      step="10"
                      inputMode="numeric"
                      aria-label={`Gramos de ${item.name}`}
                      value={item.grams}
                      onChange={(e) => updateGrams(item.lineId, e.target.value)}
                      onKeyDown={(e) => { if (e.key === 'Enter') focusSearch(); }}
                      className="w-20 bg-surface border border-border rounded px-2 py-1 text-center font-mono tabular-nums text-text-primary text-sm focus:outline-none focus:border-accent"
                    />
                    <span className="text-xs text-text-secondary">g</span>
                  </label>
                ) : (
                  <div className="flex items-center justify-center gap-1">
                    <button onClick={() => setQty(item.lineId, item.qty - 1)} disabled={item.qty <= 1} aria-label={`Quitar una pieza de ${item.name}`} className={`${iconBtn} disabled:opacity-40 disabled:hover:bg-transparent`}>
                      <Minus size={16} />
                    </button>
                    <input
                      type="number"
                      min="1"
                      inputMode="numeric"
                      aria-label={`Cantidad de ${item.name}`}
                      value={item.qty}
                      onChange={(e) => setQty(item.lineId, parseInt(e.target.value, 10))}
                      onFocus={(e) => e.target.select()}
                      onKeyDown={(e) => { if (e.key === 'Enter') focusSearch(); }}
                      className="w-10 h-7 bg-transparent text-center font-mono tabular-nums text-text-primary text-sm rounded focus:outline-none focus:ring-1 focus:ring-accent [appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none"
                    />
                    <button onClick={() => setQty(item.lineId, item.qty + 1)} aria-label={`Agregar una pieza de ${item.name}`} className={iconBtn}>
                      <Plus size={16} />
                    </button>
                  </div>
                )}
                <div className="text-right font-mono tabular-nums text-sm text-text-secondary hidden xl:block whitespace-nowrap">
                  {item.unitType === 'weight' ? `${fmt(item.pricePerKg)}/kg` : fmt(item.price)}
                </div>
                <div className="text-right font-mono tabular-nums text-text-primary whitespace-nowrap">{fmt(lineTotal(item))}</div>
                <button onClick={() => removeItem(item.lineId)} aria-label={`Quitar ${item.name} del carrito`} className={`${iconBtn} hover:text-error hover:bg-error/10`}>
                  <Trash2 size={16} />
                </button>
              </div>
            ))}
            {cart.length === 0 && (
              <div className="flex flex-col items-center justify-center h-full gap-1 text-center px-6">
                <p className="text-text-primary font-semibold">El carrito está vacío</p>
                <p className="text-sm text-text-secondary">Escanea un código o escribe el nombre del producto y presiona Enter.</p>
              </div>
            )}
          </div>

          <div className="flex items-center justify-between gap-3 px-4 py-2 border-t border-border text-sm min-h-11">
            {removed ? (
              <span className="text-text-secondary transition-opacity duration-200 starting:opacity-0">
                Quitaste <span className="text-text-primary">{removed.item.name}</span>.{' '}
                <button onClick={undoRemove} className="font-semibold text-accent hover:underline">Deshacer</button>
              </span>
            ) : (
              <span className="text-text-secondary tabular-nums">{nf.format(totalItems)} {totalItems === 1 ? 'artículo' : 'artículos'}</span>
            )}
            {cart.length > 0 && (
              <button onClick={clearCart} className="py-1 text-text-secondary hover:text-error press font-semibold">Cancelar venta</button>
            )}
          </div>
        </section>

        <aside aria-label="Cobro" className="w-full md:w-[clamp(300px,30%,380px)] shrink-0 bg-surface border border-border rounded-lg flex flex-col overflow-hidden">
          <div ref={pickerRef} className="p-4 border-b border-border relative">
            <div className="flex items-center gap-2">
              <User size={18} className="text-text-secondary shrink-0" aria-hidden="true" />
              <button
                onClick={() => setShowClientPicker((v) => !v)}
                aria-expanded={showClientPicker}
                className="py-1 text-sm text-text-primary hover:text-accent transition-colors text-left truncate flex-1"
              >
                {clientName} <span className="text-text-secondary">· cambiar</span>
              </button>
              {clientId && (
                <button onClick={clearClient} aria-label="Quitar cliente" className={iconBtn}>
                  <X size={16} />
                </button>
              )}
            </div>

            {showClientPicker && (
              <div className="absolute top-full left-0 right-0 mt-1 mx-2 bg-surface border border-border rounded-lg shadow-xl z-50 overflow-hidden">
                <div className="p-2 border-b border-border relative">
                  <Search size={14} className="absolute left-4 top-1/2 -translate-y-1/2 text-text-secondary" aria-hidden="true" />
                  <input
                    autoFocus
                    aria-label="Buscar cliente"
                    className="w-full bg-bg border border-border rounded pl-7 pr-3 py-1.5 text-sm text-text-primary focus:outline-none focus:border-accent"
                    placeholder="Nombre o teléfono"
                    value={clientSearch}
                    onChange={(e) => setClientSearch(e.target.value)}
                  />
                </div>
                <div className="max-h-56 overflow-y-auto">
                  <button onClick={clearClient} className="w-full px-3 py-2 text-sm text-left hover:bg-border/50 transition-colors text-text-secondary">
                    Público en General
                  </button>
                  {filteredClients.map((c) => (
                    <button
                      key={c.id}
                      onClick={() => selectClient(c)}
                      className={`w-full px-3 py-2 text-sm text-left hover:bg-border/50 transition-colors ${c.id === clientId ? 'bg-accent/10 text-text-primary' : 'text-text-primary'}`}
                    >
                      <div>{c.first_name} {c.last_name}</div>
                      {c.phone && <div className="text-xs text-text-secondary font-mono">{c.phone}</div>}
                    </button>
                  ))}
                  {filteredClients.length === 0 && <div className="px-3 py-2 text-sm text-text-secondary text-center">Sin resultados</div>}
                </div>
              </div>
            )}
          </div>

          <div className="px-4 py-4 border-b border-border">
            <div className="flex flex-wrap justify-between items-baseline gap-x-3">
              <span className="text-sm font-semibold text-label whitespace-nowrap">Total a pagar</span>
              <span className="ml-auto text-[34px] leading-[40px] tracking-tight font-bold text-text-primary font-mono tabular-nums whitespace-nowrap">{fmt(subtotal)}</span>
            </div>
          </div>

          <div className="flex-1 overflow-y-auto p-4 flex flex-col gap-4">
            <div role="radiogroup" aria-label="Forma de pago" className="grid grid-cols-3 2xl:grid-cols-5 gap-1.5">
              {PAYMENT_METHODS.map((m) => (
                <button
                  key={m.key}
                  role="radio"
                  aria-checked={paymentMethod === m.key}
                  onClick={() => setPaymentMethod(m.key)}
                  title={m.label}
                  className={`py-2 px-1 border rounded text-xs font-semibold press flex flex-col items-center gap-1 min-w-0 ${
                    paymentMethod === m.key
                      ? 'border-accent bg-accent/10 text-text-primary'
                      : 'border-border bg-bg text-text-secondary hover:border-text-secondary hover:text-text-primary'
                  }`}
                >
                  <m.icon size={18} className={paymentMethod === m.key ? 'text-accent' : ''} aria-hidden="true" />
                  <span className="max-w-full text-center leading-tight">{m.label}</span>
                </button>
              ))}
            </div>

            {paymentMethod === 'cash' && (
              <div className="flex flex-col gap-2">
                <label htmlFor="pos-cash" className={fieldLabel}>Recibido en efectivo</label>
                <div className="relative">
                  <span className="absolute left-3 top-1/2 -translate-y-1/2 text-text-secondary font-mono">$</span>
                  <input id="pos-cash" className={moneyInput} placeholder="0.00" type="number" inputMode="decimal" min="0" value={cashAmount} onChange={(e) => setCashAmount(e.target.value)} onKeyDown={onAmountKey} />
                </div>
                {cart.length > 0 && (
                  <div className="flex gap-1.5">
                    <button onClick={() => setCashAmount(String(subtotal))} className="flex-1 py-1.5 rounded border border-border bg-bg text-xs font-semibold text-text-secondary hover:text-text-primary hover:border-text-secondary press">Exacto</button>
                    {quickBills.map((b) => (
                      <button key={b} onClick={() => setCashAmount(String(b))} className="flex-1 py-1.5 rounded border border-border bg-bg text-xs font-semibold font-mono tabular-nums text-text-secondary hover:text-text-primary hover:border-text-secondary press">${b}</button>
                    ))}
                  </div>
                )}
                {cart.length > 0 && cashAmount !== '' && (
                  missing > 0 ? (
                    <div className="flex justify-between items-baseline rounded bg-warning/10 border border-warning/30 px-3 py-2 text-warning">
                      <span className="text-sm font-semibold">Faltan</span>
                      <span className="text-xl font-bold font-mono tabular-nums">{fmt(missing)}</span>
                    </div>
                  ) : (
                    <div className="flex justify-between items-baseline rounded bg-success/10 border border-success/30 px-3 py-2 text-success">
                      <span className="text-sm font-semibold">Cambio</span>
                      <span className="text-2xl font-bold font-mono tabular-nums">{fmt(change)}</span>
                    </div>
                  )
                )}
              </div>
            )}

            {paymentMethod === 'card' && (
              <div className="flex flex-col gap-2">
                <p className="text-sm text-text-secondary">Cobra <span className="text-text-primary font-semibold font-mono">{fmt(subtotal)}</span> en la terminal.</p>
                <label htmlFor="pos-card-ref" className={fieldLabel}>Folio del voucher (opcional)</label>
                <input id="pos-card-ref" className="w-full bg-surface border border-border rounded px-3 py-2 text-sm font-mono text-text-primary focus:outline-none focus:border-accent" placeholder="Ej. 123456" type="text" maxLength={50} value={cardRef} onChange={(e) => setCardRef(e.target.value)} onKeyDown={onAmountKey} />
              </div>
            )}

            {paymentMethod === 'transfer' && (
              <div className="flex flex-col gap-2">
                <label htmlFor="pos-transfer" className={fieldLabel}>Monto transferido</label>
                <div className="relative">
                  <span className="absolute left-3 top-1/2 -translate-y-1/2 text-text-secondary font-mono">$</span>
                  <input id="pos-transfer" className={moneyInput} placeholder={subtotal.toFixed(2)} type="number" inputMode="decimal" min="0" value={transferAmount} onChange={(e) => setTransferAmount(e.target.value)} onKeyDown={onAmountKey} />
                </div>
                <p className="text-xs text-text-secondary">Si lo dejas vacío se registra el total.</p>
              </div>
            )}

            {paymentMethod === 'mixed' && (
              <div className="grid grid-cols-2 gap-3">
                <div className="flex flex-col gap-1">
                  <label htmlFor="pos-mixed-cash" className={fieldLabel}>Efectivo</label>
                  <div className="relative">
                    <span className="absolute left-3 top-1/2 -translate-y-1/2 text-text-secondary font-mono">$</span>
                    <input id="pos-mixed-cash" className={moneyInput} placeholder="0.00" type="number" inputMode="decimal" min="0" value={cashAmount} onChange={(e) => setCashAmount(e.target.value)} onKeyDown={onAmountKey} />
                  </div>
                </div>
                <div className="flex flex-col gap-1">
                  <label htmlFor="pos-mixed-card" className={fieldLabel}>Tarjeta</label>
                  <div className="relative">
                    <span className="absolute left-3 top-1/2 -translate-y-1/2 text-text-secondary font-mono">$</span>
                    <input id="pos-mixed-card" className={moneyInput} placeholder={Math.max(0, subtotal - cashNum).toFixed(2)} type="number" inputMode="decimal" min="0" value={cardAmount} onChange={(e) => setCardAmount(e.target.value)} onKeyDown={onAmountKey} />
                  </div>
                </div>
                <p className="col-span-2 text-xs text-text-secondary">La tarjeta se completa sola con lo que falta.</p>
              </div>
            )}

            {paymentMethod === 'credit' && (
              <div className="flex flex-col gap-2">
                {!clientId && (
                  <button onClick={() => setShowClientPicker(true)} className="text-left text-sm text-warning font-semibold hover:underline">
                    Elige el cliente al que se le fía →
                  </button>
                )}
                <label htmlFor="pos-due" className={fieldLabel}>Fecha límite de pago</label>
                <input
                  id="pos-due"
                  type="date"
                  className="w-full bg-surface border border-border rounded px-3 py-2 text-sm font-mono text-text-primary focus:outline-none focus:border-accent [color-scheme:dark]"
                  value={dueDate || defaultDue}
                  onChange={(e) => setDueDate(e.target.value)}
                  min={todayStr}
                />
              </div>
            )}
          </div>

          <div className="p-4 border-t border-border flex flex-col gap-3">
            <div aria-live="polite">
              {message && (
                <div
                  role={message.type === 'error' ? 'alert' : 'status'}
                  className={`flex items-start gap-2 rounded px-3 py-2 text-sm border ${
                    message.type === 'error' ? 'bg-error/10 border-error/30 text-error' : 'bg-success/10 border-success/30 text-success'
                  }`}
                >
                  {message.type === 'error' ? <AlertCircle size={18} className="shrink-0 mt-0.5" aria-hidden="true" /> : <CheckCircle size={18} className="shrink-0 mt-0.5" aria-hidden="true" />}
                  <div className="flex-1">
                    <div className="font-semibold">{message.text}</div>
                    {message.change > 0 && <div className="font-mono tabular-nums text-xl font-bold">Cambio: {fmt(message.change)}</div>}
                  </div>
                </div>
              )}
            </div>

            <button
              onClick={handleFinalizeSale}
              disabled={submitting || Boolean(blockReason)}
              className="w-full h-14 bg-accent text-bg rounded-lg text-lg font-bold hover:brightness-110 press press-wide flex items-center justify-center gap-2 disabled:bg-border disabled:text-text-secondary disabled:cursor-not-allowed focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:ring-offset-surface focus-visible:ring-accent"
            >
              <CheckCircle size={22} aria-hidden="true" />
              {submitting ? 'Cobrando…' : paymentMethod === 'credit' ? 'Registrar crédito' : `Cobrar ${cart.length ? fmt(subtotal) : ''}`}
            </button>
            {blockReason && !submitting && <p className="text-center text-xs text-text-secondary -mt-1">{blockReason}</p>}
          </div>
        </aside>
      </div>
    </div>
  );
}
