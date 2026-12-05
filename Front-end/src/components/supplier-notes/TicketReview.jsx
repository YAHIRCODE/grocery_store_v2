import { Fragment, useEffect, useMemo, useState } from 'react';
import { AlertTriangle, CheckCircle, PenLine } from 'lucide-react';
import api from '../../services/api';
import { formatMoney as fmt } from '../../utils/format';
import { checkTicket, lineAmount, linePieces } from '../../utils/ticketCheck';

const inputCls =
  'bg-bg border border-border rounded px-2 py-1 text-right font-mono text-[13px] text-text-primary focus:outline-none focus:border-accent focus:ring-1 focus:ring-accent';

const labelCls = 'text-[11px] leading-[14px] tracking-widest uppercase font-bold text-text-secondary';

const selectCls =
  'bg-bg border border-border rounded px-2 py-1 text-[13px] text-text-primary max-w-[15rem] focus:outline-none focus:border-accent';

const primaryBtnCls = 'press bg-accent text-bg text-[12px] tracking-widest font-bold uppercase px-4 py-2 rounded hover:opacity-90 disabled:opacity-50';

const secondaryBtnCls = 'text-xs text-text-secondary hover:text-text-primary px-3 py-2';

const claveIlegible = (codigo) => typeof codigo === 'string' && (codigo.includes('?') || codigo.includes('...'));

/**
 * Revisión humana del ticket leído por OCR. La IA puede equivocarse en un
 * dígito: aquí cada renglón se puede corregir y las cuentas se vuelven a
 * comprobar contra los subtotales y totales impresos en cada cambio.
 */
export default function TicketReview({ ticket, note, products, onApply, onDiscard, onProductCreated }) {
  const [lines, setLines] = useState(() =>
    ticket.lineas.map((l, i) => ({
      ...l,
      key: i,
      codigo_original: l.codigo,
      original: { cajas: l.cajas, precio_unitario: l.precio_unitario },
    })),
  );

  // Renglón que está creando un producto nuevo (solo uno a la vez).
  const [creatingKey, setCreatingKey] = useState(null);
  const [categories, setCategories] = useState([]);
  const [categoriesLoaded, setCategoriesLoaded] = useState(false);
  const [newName, setNewName] = useState('');
  const [newCategoryId, setNewCategoryId] = useState('');
  const [newSalePrice, setNewSalePrice] = useState('');
  const [creatingProduct, setCreatingProduct] = useState(false);
  const [createError, setCreateError] = useState('');

  // Las categorías se cargan una sola vez, la primera vez que se abre el formulario.
  useEffect(() => {
    if (creatingKey === null || categoriesLoaded) return undefined;
    let cancelled = false;
    api.get('/categories')
      .then((res) => {
        if (!cancelled) setCategories(res.data?.data || []);
      })
      .catch(() => {})
      .finally(() => {
        if (!cancelled) setCategoriesLoaded(true);
      });
    return () => { cancelled = true; };
  }, [creatingKey, categoriesLoaded]);

  const openCreate = (key) => {
    setCreatingKey(key);
    setNewName('');
    setNewCategoryId('');
    setNewSalePrice('');
    setCreateError('');
  };

  const createProduct = async (l) => {
    const pieces = linePieces(l);
    if (pieces <= 0) return;
    const costPerPiece = Math.round((lineAmount(l) / pieces) * 100) / 100;
    setCreatingProduct(true);
    setCreateError('');
    try {
      const res = await api.post('/products', {
        name: newName.trim(),
        description: 'Agregado desde ticket: ' + l.codigo,
        price: Number(newSalePrice),
        purchase_price: costPerPiece,
        stock: 0,
        category_id: Number(newCategoryId),
        supplier_id: note.supplier_id,
      });
      onProductCreated?.(res.data);
      update(l.key, { product_id: res.data.id });
      setCreatingKey(null);
    } catch (error) {
      const data = error.response?.data;
      const firstError = data?.errors ? data.errors[Object.keys(data.errors)[0]] : null;
      setCreateError(
        (Array.isArray(firstError) ? firstError[0] : firstError) || data?.message || 'No se pudo crear el producto',
      );
    } finally {
      setCreatingProduct(false);
    }
  };

  const check = useMemo(() => checkTicket(ticket, lines), [ticket, lines]);
  const noteIds = useMemo(() => new Set((note.details || []).map((d) => d.product_id)), [note]);

  const supplierProducts = products.filter((p) => p.supplier_id === note.supplier_id);
  const otherProducts = products.filter((p) => p.supplier_id !== note.supplier_id);

  const update = (key, patch) => setLines((prev) => prev.map((l) => (l.key === key ? { ...l, ...patch } : l)));

  const active = lines.filter((l) => !l.ignorar);
  const unlinked = active.filter((l) => !l.product_id).length;
  const extras = active.filter((l) => l.product_id && !noteIds.has(Number(l.product_id))).length;
  const missing = (note.details || []).filter((d) => !active.some((l) => Number(l.product_id) === d.product_id));

  const apply = () => {
    const received = {};
    const extraMap = {};
    const codeLinks = [];
    for (const l of active) {
      if (!l.product_id) continue;
      const pid = Number(l.product_id);
      const pieces = linePieces(l);
      const amount = lineAmount(l);
      codeLinks.push({ code: l.codigo, product_id: pid, units_per_package: Math.max(1, Number(l.unidades_por_caja) || 1) });
      if (noteIds.has(pid)) {
        received[pid] = (received[pid] || 0) + pieces;
      } else {
        const e = extraMap[pid] || { product_id: pid, name: products.find((p) => p.id === pid)?.name, quantity: 0, amount: 0 };
        e.quantity += pieces;
        e.amount += amount;
        extraMap[pid] = e;
      }
    }
    const extrasList = Object.values(extraMap).map((e) => ({
      product_id: e.product_id,
      name: e.name,
      quantity: e.quantity,
      // costo por pieza según el ticket
      price_agreed: e.quantity > 0 ? Math.round((e.amount / e.quantity) * 100) / 100 : 0,
    }));
    onApply({ received, extras: extrasList, codeLinks, missingIds: missing.map((d) => d.product_id) });
  };

  return (
    <section className="shrink-0 bg-surface rounded-lg border border-border overflow-hidden flex flex-col" aria-labelledby="ticket-review-title">
      <div className="p-3 border-b border-border bg-border/30 flex flex-wrap items-center justify-between gap-2">
        <h3 id="ticket-review-title" className="text-[20px] leading-[28px] font-semibold text-text-primary">
          Ticket leído
        </h3>
        <span className="text-xs text-text-secondary">
          {lines.length} renglones · leído con {ticket.leido_con}
          {ticket.lecturas > 1 ? ' (2 lecturas)' : ''}
        </span>
      </div>

      <div
        role="status"
        className={`mx-3 mt-3 rounded-lg border p-3 text-sm ${
          check.ok ? 'border-success/40 bg-success/10 text-success' : 'border-warning/40 bg-warning/10 text-warning'
        }`}
      >
        {check.ok ? (
          <p className="flex items-center gap-2 font-semibold">
            <CheckCircle size={18} aria-hidden="true" /> Las cuentas cuadran con los totales impresos del ticket.
          </p>
        ) : (
          <>
            <p className="flex items-center gap-2 font-semibold mb-1">
              <AlertTriangle size={18} aria-hidden="true" /> Las cuentas no cuadran: revisa los renglones marcados y corrige el número que esté mal leído.
            </p>
            <ul className="list-disc pl-6 space-y-0.5">
              {check.problems.map((p, i) => (
                <li key={i}>{p.text}</li>
              ))}
            </ul>
          </>
        )}
      </div>

      <div className="overflow-x-auto mt-3">
        <table className="w-full min-w-[56rem] text-left border-collapse">
          <thead className="text-[11px] leading-[16px] tracking-widest uppercase font-bold text-text-secondary border-y border-border bg-bg">
            <tr>
              <th className="py-2 px-3">Clave del ticket</th>
              <th className="py-2 px-3 text-right">Cajas</th>
              <th className="py-2 px-3 text-right">Precio caja</th>
              <th className="py-2 px-3 text-right">Importe</th>
              <th className="py-2 px-3">Producto</th>
              <th className="py-2 px-3 text-right">Pzas/caja</th>
              <th className="py-2 px-3 text-right">Piezas</th>
              <th className="py-2 px-3">Estado</th>
            </tr>
          </thead>
          <tbody className="text-[13px] text-text-primary">
            {lines.map((l) => {
              const badBlock = check.blockDiffs[l.ref] !== undefined;
              const edited =
                Number(l.cajas) !== Number(l.original.cajas) || Number(l.precio_unitario) !== Number(l.original.precio_unitario);
              const pid = Number(l.product_id) || null;
              let estado;
              if (l.ignorar) estado = <span className="text-text-secondary">Ignorado</span>;
              else if (!pid) estado = <span className="text-error font-semibold">Elige el producto</span>;
              else if (noteIds.has(pid)) estado = <span className="text-success">En la nota</span>;
              else estado = <span className="text-accent font-semibold">No pactado · se agregará</span>;

              return (
                <Fragment key={l.key}>
                  <tr
                    className={`border-b border-border/50 ${l.ignorar ? 'opacity-50' : ''} ${badBlock && !l.ignorar ? 'bg-warning/5' : ''}`}
                  >
                    <td className="py-1.5 px-3 font-mono">
                      <span className="flex items-center gap-1.5">
                        {badBlock && !l.ignorar && <AlertTriangle size={14} className="text-warning shrink-0" aria-label="Bloque que no cuadra" />}
                        {claveIlegible(l.codigo_original) ? (
                          <input
                            aria-label={`Clave correcta de ${l.codigo}`}
                            title="El OCR no pudo leer algún carácter: escribe la clave como viene en el ticket"
                            className={`${inputCls.replace('text-right', 'text-left')} w-40`}
                            type="text"
                            value={l.codigo ?? ''}
                            onChange={(e) => update(l.key, { codigo: e.target.value.toUpperCase() })}
                          />
                        ) : (
                          l.codigo
                        )}
                        {(l.corregido_a_mano || edited) && (
                          <PenLine size={13} className="text-text-secondary shrink-0" aria-label={edited ? 'Corregido por ti' : 'Corregido a mano en el ticket'} />
                        )}
                      </span>
                    </td>
                    <td className="py-1.5 px-3 text-right">
                      <input
                        aria-label={`Cajas de ${l.codigo}`}
                        className={`${inputCls} w-16`}
                        type="number"
                        min="0"
                        step="1"
                        value={l.cajas ?? ''}
                        onChange={(e) => update(l.key, { cajas: e.target.value })}
                      />
                    </td>
                    <td className="py-1.5 px-3 text-right">
                      <input
                        aria-label={`Precio por caja de ${l.codigo}`}
                        className={`${inputCls} w-24`}
                        type="number"
                        min="0"
                        step="0.01"
                        value={l.precio_unitario ?? ''}
                        onChange={(e) => update(l.key, { precio_unitario: e.target.value })}
                      />
                    </td>
                    <td className="py-1.5 px-3 text-right font-mono tabular-nums">{fmt(lineAmount(l))}</td>
                    <td className="py-1.5 px-3">
                      <select
                        aria-label={`Producto para ${l.codigo}`}
                        className={selectCls}
                        value={l.product_id ?? ''}
                        onChange={(e) => {
                          if (e.target.value === '__new') {
                            openCreate(l.key);
                            return;
                          }
                          update(l.key, { product_id: e.target.value ? Number(e.target.value) : null });
                        }}
                        disabled={l.ignorar}
                      >
                        <option value="">— Sin vincular —</option>
                        {supplierProducts.length > 0 && (
                          <optgroup label="De este proveedor">
                            {supplierProducts.map((p) => (
                              <option key={p.id} value={p.id}>{p.name}</option>
                            ))}
                          </optgroup>
                        )}
                        <optgroup label="Otros productos">
                          {otherProducts.map((p) => (
                            <option key={p.id} value={p.id}>{p.name}</option>
                          ))}
                        </optgroup>
                        <option value="__new">+ Crear producto nuevo…</option>
                      </select>
                    </td>
                    <td className="py-1.5 px-3 text-right">
                      <input
                        aria-label={`Piezas por caja de ${l.codigo}`}
                        className={`${inputCls} w-14`}
                        type="number"
                        min="1"
                        step="1"
                        value={l.unidades_por_caja ?? 1}
                        onChange={(e) => update(l.key, { unidades_por_caja: e.target.value })}
                      />
                    </td>
                    <td className="py-1.5 px-3 text-right font-mono tabular-nums">{linePieces(l)}</td>
                    <td className="py-1.5 px-3 whitespace-nowrap">
                      <span className="flex items-center gap-2">
                        {estado}
                        <button
                          type="button"
                          onClick={() => update(l.key, { ignorar: !l.ignorar })}
                          className="text-[11px] text-text-secondary hover:text-text-primary underline-offset-2 hover:underline"
                        >
                          {l.ignorar ? 'Incluir' : 'Ignorar'}
                        </button>
                      </span>
                    </td>
                  </tr>
                  {creatingKey === l.key && (
                    <tr className="border-b border-border/50 bg-accent/5">
                      <td colSpan={8} className="py-2 px-3">
                        {(() => {
                          const pieces = linePieces(l);
                          const costPerPiece = pieces > 0 ? lineAmount(l) / pieces : 0;
                          return (
                            <form
                              className="flex flex-wrap items-end gap-2"
                              onSubmit={(e) => { e.preventDefault(); createProduct(l); }}
                            >
                              <div className="flex flex-col gap-1">
                                <label htmlFor={`new-name-${l.key}`} className={labelCls}>Nombre</label>
                                <input
                                  id={`new-name-${l.key}`}
                                  className={`${inputCls.replace('text-right', 'text-left')} w-56`}
                                  type="text"
                                  required
                                  autoFocus
                                  value={newName}
                                  placeholder="Ej. Coca-Cola 2.5 L retornable"
                                  onChange={(e) => setNewName(e.target.value)}
                                />
                              </div>
                              <div className="flex flex-col gap-1">
                                <label htmlFor={`new-category-${l.key}`} className={labelCls}>Categoría</label>
                                <select
                                  id={`new-category-${l.key}`}
                                  className={selectCls}
                                  required
                                  value={newCategoryId}
                                  onChange={(e) => setNewCategoryId(e.target.value)}
                                >
                                  <option value="">— Elegir —</option>
                                  {categories.map((c) => (
                                    <option key={c.id} value={c.id}>{c.name}</option>
                                  ))}
                                </select>
                              </div>
                              <div className="flex flex-col gap-1">
                                <label htmlFor={`new-price-${l.key}`} className={labelCls}>Precio venta / pieza</label>
                                <input
                                  id={`new-price-${l.key}`}
                                  className={`${inputCls} w-24`}
                                  type="number"
                                  step="0.01"
                                  min="0.01"
                                  required
                                  value={newSalePrice}
                                  onChange={(e) => setNewSalePrice(e.target.value)}
                                />
                              </div>
                              <p className="text-xs text-text-secondary py-2">
                                {pieces > 0
                                  ? `Costo por pieza según el ticket: ${fmt(costPerPiece)}`
                                  : 'Indica piezas por caja primero'}
                              </p>
                              <button type="submit" disabled={creatingProduct || pieces <= 0} className={primaryBtnCls}>
                                {creatingProduct ? 'Creando…' : 'Crear producto'}
                              </button>
                              <button type="button" onClick={() => setCreatingKey(null)} className={secondaryBtnCls}>
                                Cancelar
                              </button>
                              {createError && <p className="text-xs text-error w-full">{createError}</p>}
                            </form>
                          );
                        })()}
                      </td>
                    </tr>
                  )}
                </Fragment>
              );
            })}
          </tbody>
          <tfoot className="text-[13px] text-text-primary border-t border-border">
            {(ticket.descuentos || []).map((d, i) => (
              <tr key={`d${i}`}>
                <td className="py-1 px-3 text-text-secondary" colSpan={3}>{d.descripcion}</td>
                <td className="py-1 px-3 text-right font-mono tabular-nums text-error">−{fmt(Math.abs(d.importe))}</td>
                <td colSpan={4} />
              </tr>
            ))}
            <tr className="font-semibold">
              <td className="py-2 px-3" colSpan={3}>Total a cobrar calculado</td>
              <td className="py-2 px-3 text-right font-mono tabular-nums">{fmt(check.calculado.total_a_cobrar)}</td>
              <td className="py-2 px-3 text-text-secondary font-normal" colSpan={4}>
                {ticket.impreso?.total_a_cobrar != null && <>Ticket: {fmt(ticket.impreso.total_a_cobrar)}</>}
              </td>
            </tr>
          </tfoot>
        </table>
      </div>

      <div className="p-3 border-t border-border flex flex-wrap items-center gap-3">
        <p className="text-xs text-text-secondary flex-1 min-w-[14rem]">
          {unlinked > 0 && <span className="text-error font-semibold">{unlinked} sin producto (no se aplicarán). </span>}
          {extras > 0 && <span>{extras} no estaban en la nota y se agregarán. </span>}
          {missing.length > 0 && <span>{missing.length} de la nota no vienen en el ticket.</span>}
        </p>
        <button type="button" onClick={onDiscard} className="text-xs text-text-secondary hover:text-text-primary px-3 py-2">
          Descartar
        </button>
        <button
          type="button"
          onClick={apply}
          className="press bg-accent text-bg text-[12px] tracking-widest font-bold uppercase px-4 py-2 rounded hover:opacity-90"
        >
          {check.ok ? 'Aplicar a la verificación' : 'Aplicar de todos modos'}
        </button>
      </div>
    </section>
  );
}
