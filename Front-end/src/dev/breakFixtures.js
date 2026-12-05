// Datos de prueba de /break-ui (solo desarrollo). Se activan con ?data=worst|empty|one|huge
// y reemplazan la respuesta de la API en el mismo punto donde la pantalla la recibe.
// Límites reales del backend (ProductController / migraciones):
//   name string(255) · barcode string(255) nullable · price decimal(10,2) · stock int ≥ 0
//   categories.name string(255)

export const DATA_STATES = [
  { key: 'demo', label: 'Datos reales' },
  { key: 'worst', label: 'Peor caso' },
  { key: 'empty', label: 'Vacío' },
  { key: 'one', label: 'Uno' },
  { key: 'huge', label: '1,000 filas' },
];

export function currentDataState() {
  if (!import.meta.env.DEV) return 'demo';
  const v = new URLSearchParams(window.location.search).get('data');
  return DATA_STATES.some((s) => s.key === v) ? v : 'demo';
}

const cat = (id, name) => ({ id, name });
const CATS = [
  cat(1, 'Abarrotes, Enlatados y Productos de Despensa Básica'),
  cat(2, 'Lácteos'),
  cat(3, 'Limpieza y Artículos para el Hogar'),
  cat(4, 'Dulcería'),
  cat(5, 'Refrescos'),
];

const p = (id, o) => ({
  id, sku: null, barcode: null, stock: 10, min_stock: 5, price: '10.00',
  category: null, saleUnits: [], ...o,
});

const WORST = [
  // Nombre largo real de etiqueta (bien por debajo de 255), categoría larga, stock de 4 dígitos.
  p(9001, { name: 'Detergente en Polvo Roma Multiusos Aroma Lavanda Bolsa Económica Tamaño Familiar 5 kg + 500 g Gratis', barcode: '7501025403018', stock: 1284, min_stock: 50, price: '289.50', category: CATS[0] }),
  // Nombre de 2 letras, sin código, sin categoría, agotado.
  p(9002, { name: 'Té', stock: 0, min_stock: 0, price: '8.00' }),
  // Producto a granel (precio por kg) con stock bajo.
  p(9003, { name: 'Queso Oaxaca a granel', barcode: '2000000000127', stock: 12, min_stock: 20, price: '189.90', category: CATS[1], saleUnits: [{ unit_type: 'weight', unit_price: '189.90' }] }),
  // Código interno largo sin espacios (el campo acepta 255).
  p(9004, { name: 'Coca-Cola Sin Azúcar 600 ml (Paquete 24 piezas)', barcode: '7501055300075-CAJA-24PZ-PROMO-NAVIDAD-2026', stock: 3, min_stock: 6, price: '384.00', category: CATS[4] }),
  // Exactamente 1 pieza y precio de 5 cifras.
  p(9005, { name: 'Refrigerador exhibidor Imbera 2 puertas (en venta)', barcode: 'IMB-VR17-2P', stock: 1, min_stock: 0, price: '45999.00', category: CATS[2] }),
  // Comillas, ampersand y < > que deben verse literales.
  p(9006, { name: 'Galletas Marías Gamesa "Clásicas" & Co. <Edición Especial>', barcode: '7501000111206', stock: 40, min_stock: 10, price: '23.50', category: CATS[3] }),
  // Stock enorme y precio de centavos.
  p(9007, { name: 'Bolsa camiseta chica', barcode: '0000000000017', stock: 100000, min_stock: 1000, price: '0.50', category: CATS[2] }),
  // Puntos suspensivos y paréntesis, agotado con mínimo 0.
  p(9008, { name: 'Pan dulce (concha, cuerno, oreja…)', stock: 0, min_stock: 0, price: '12.00', category: CATS[0] }),
  // Apóstrofo y diacríticos.
  p(9009, { name: "Chicles Canel's Menta Ñandú", barcode: '7501019000017', stock: 1, min_stock: 1, price: '1.00', category: CATS[3] }),
  // Precio máximo realista del esquema decimal(10,2).
  p(9010, { name: 'Pedido mayoreo cerveza (tarima completa)', barcode: 'TARIMA-2026-0001', stock: 2, min_stock: 0, price: '1234567.89', category: CATS[4] }),
];

const HUGE = Array.from({ length: 1000 }, (_, i) =>
  p(20000 + i, {
    name: `${['Sabritas', 'Bimbo', 'La Costeña', 'Lala', 'Jumex'][i % 5]} producto de prueba ${i + 1}`,
    barcode: String(7500000000000 + i),
    stock: (i * 37) % 120,
    min_stock: 10,
    price: ((i * 13) % 500 + 0.5).toFixed(2),
    category: CATS[i % CATS.length],
  }));

export function productsFixture(state) {
  if (state === 'worst') return WORST;
  if (state === 'empty') return [];
  if (state === 'one') return [WORST[4]];
  if (state === 'huge') return HUGE;
  return null;
}

export function categoriesFixture(state) {
  if (state === 'demo') return null;
  return state === 'empty' ? [] : CATS;
}

// Carrito precargado del POS, como si la cajera ya hubiera escaneado.
export function cartFixture(state) {
  const line = (prod, extra = {}) => ({
    lineId: `fx-${prod.id}-${extra.qty || extra.grams || 1}`,
    product_id: prod.id, name: prod.name, barcode: prod.barcode || '',
    unitType: 'unit', price: Number(prod.price), qty: 1, stock: prod.stock, ...extra,
  });
  if (state === 'worst') {
    return [
      line(WORST[0], { qty: 2 }),
      line(WORST[1], { qty: 1 }),
      { ...line(WORST[2]), unitType: 'weight', pricePerKg: 189.9, grams: 1375 },
      line(WORST[3], { qty: 120 }),
      line(WORST[5], { qty: 1 }),
      line(WORST[6], { qty: 999 }),
      line(WORST[9], { qty: 3 }),
    ];
  }
  if (state === 'one') return [line(WORST[4])];
  if (state === 'huge') return HUGE.slice(0, 60).map((prod, i) => line(prod, { qty: (i % 7) + 1 }));
  return null;
}
