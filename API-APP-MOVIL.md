# Abarrotes Katy: API para la app móvil

El back-end **ya tiene** crear, editar, borrar y lectura de fotos de tickets.
Si la app muestra "próximamente", falta conectarla a estas rutas.

Roles: **A** = Administrador, **C** = Cajero, **Al** = Almacenista.
En los campos, `*` = obligatorio.

## 1. Conexión e inicio de sesión

Servidor: `https://api2.yahirdev.dev/api/` (publica la rama `main`).

La app móvil usa **token Bearer**:

1. `POST /api/login` con `{ "email": "...", "password": "..." }`, **sin** cabeceras
   `Origin` ni `Referer`. La respuesta trae `token` y `user`.
2. En las siguientes peticiones: `Authorization: Bearer <token>` y
   `Accept: application/json`.

Otras rutas: `GET /api/me`, `POST /api/logout`.

| Código | Significa | Qué hacer |
|---|---|---|
| 401 | Sin sesión o credenciales incorrectas | Ir al login |
| 403 | El rol no tiene permiso | Ocultar la opción |
| 422 | Datos inválidos | Mostrar `message` y `errors` |
| 429 | Demasiados intentos | Esperar un minuto |

Límite: login 5 intentos por minuto.

## 2. Crear, editar y borrar

`GET /api/<recurso>` lista y `GET /api/<recurso>/{id}` muestra uno.
`PUT` pide **todos** los campos obligatorios, no solo los que cambian.

### Productos (A, C, Al)

| Acción | Ruta |
|---|---|
| Crear | `POST /api/products` |
| Editar | `PUT /api/products/{id}` |
| Borrar (a papelera) | `DELETE /api/products/{id}` |
| Ver papelera | `GET /api/products/trashed` |
| Restaurar | `POST /api/products/{id}/restore` |
| Borrar definitivo | `DELETE /api/products/{id}/force-delete` |

Campos: `name*`, `description*`, `price*` (mín. 0.01), `purchase_price*`,
`category_id*`, `stock`, `min_stock`, `barcode`, `supplier_id`,
`sale_units[]` (`unit_type*`: `package` o `weight`, `unit_price*`, `package_size`).

- La respuesta trae `sale_units` (con guion bajo).
- Un producto con `unit_type: weight` se vende a granel: stock en **gramos** y
  `unit_price` por **kilo**.
- Al editar, **enviar `sale_units: []` borra esos precios**. Si no los vas a
  cambiar, no mandes el campo.

### Categorías (A, Al)

`POST`, `PUT /{id}`, `DELETE /{id}` en `/api/categories`.
Campos: `name*` (único), `description`.
No se borra si tiene productos.

### Clientes y crédito (A, C)

`POST`, `PUT /{id}`, `DELETE /{id}` en `/api/clients`.
Campos: `first_name*`, `last_name*`, `email*` (único), `phone*`, `credit_limit`.
Papelera: `GET /api/clients/trashed`, `POST /api/clients/{id}/restore`.
No se borra con deudas pendientes o vencidas.

Deudas en `/api/client-debts` (`POST`, `PUT /{id}`, `DELETE /{id}`):
`client_id*`, `start_date*`, `due_date*` (posterior a `start_date`),
`balance_due*`, `status*` (`pending`, `paid`, `overdue`), `sale_group_id`,
`original_amount` (solo al crear).
Abonar: `POST /api/client-debts/{id}/pay` con `amount*`.

### Ventas (A, C)

Antes de vender debe haber una caja abierta (ver "Caja").

`POST /api/sales`

```json
{
  "products": [
    { "product_id": 1, "quantity": 2 },
    { "product_id": 9, "sale_unit_type": "weight", "weight_grams": 500 }
  ],
  "payment_method": "cash",
  "cash_amount": 100
}
```

- `payment_method*`: `cash`, `card`, `mixed`, `transfer`, `credit`.
- `cash_amount` en `cash` y `mixed`; `card_amount` en `card` y `mixed`;
  `transfer_amount` en `transfer`; `card_reference` y `client_id` opcionales.
- **Venta a crédito:** son dos llamadas. Primero `POST /api/sales` con
  `client_id`; luego `POST /api/client-debts` con el `sale_group_id` y el total
  de la respuesta. Sin la segunda, la deuda no queda registrada.
- Si la venta supera el crédito disponible (límite menos deudas sin pagar)
  responde 422 con `message` y `credito_disponible`. *(Aplica cuando se publique
  esta versión del back-end.)*

**Paquete y agregar a un ticket** *(requieren publicar los cambios de la rama
`app-movil-ventas`)*:

- `sale_unit_type: "package"` con `quantity` = número de paquetes. Cobra el precio
  del paquete y descuenta las piezas; el renglón guarda `quantity` en **piezas**.
  Ofrecerlo solo si el `sale_unit` trae `sale_supported: true`.
- `POST /api/sales/group/{sale_group_id}/add-items`: `products*[]`,
  `additional_cash`, `additional_card`. Cobra solo lo nuevo. No aplica a ventas
  a crédito ni canceladas.

| Acción | Ruta |
|---|---|
| Editar un renglón | `PUT /api/sales/{id}`: `product_id*`, `quantity` o `weight_grams`, `sale_unit_type`, `additional_cash`, `additional_card` |
| Cambiar cliente del ticket | `PATCH /api/sales/group/{sale_group_id}/client`: `client_id` |
| Cancelar un renglón | `POST /api/sales/{id}/cancel` |
| Cancelar el ticket | `POST /api/sales/group/{sale_group_id}/cancel` |
| Revertir cancelación (solo A) | `POST /api/sales/{id}/revert` |
| Borrar un renglón | `DELETE /api/sales/{id}` (mejor cancelar: borrar no deja rastro) |
| Historial | `GET /api/sales?desde=YYYY-MM-DD&hasta=YYYY-MM-DD&page=1&per_page=20` |

*(Los filtros del historial también requieren publicar esta versión.)*

### Caja (A, C)

| Acción | Ruta |
|---|---|
| Caja abierta del usuario | `GET /api/cash-registers/active` |
| Abrir | `POST /api/cash-registers/open`: `opening_cash*` |
| Cerrar | `POST /api/cash-registers/{id}/close`: `closed_cash*` |
| Historial | `GET /api/cash-registers` |

### Inventario: ajustes (A, Al)

`POST`, `PUT /{id}`, `DELETE /{id}` en `/api/inventory-adjustments`.
Campos: `product_id*`, `quantity*`, `adjustment_type*` (`addition`,
`subtraction`), `reason*`.

### Proveedores (ver: A, Al; crear, editar y borrar: A)

`POST`, `PUT /{id}`, `DELETE /{id}` en `/api/suppliers`.
Campos: `company_name*`, `contact_name*`, `phone`, `email`.
No se borra si tiene notas.

Deudas (solo A) en `/api/supplier-debts`: `supplier_id*`, `amount*`,
`status*` (usar solo `pending` o `paid`).

### Notas de proveedor (A, C, Al)

| Acción | Ruta |
|---|---|
| Crear | `POST /api/supplier-notes` |
| Editar | `PUT /api/supplier-notes/{id}`: `supplier_id*`, `total_amount*`, `delivery_date*`, `reminders` |
| Borrar (solo pendientes) | `DELETE /api/supplier-notes/{id}` |
| Confirmar entrega | `PUT /api/supplier-notes/{id}/confirm` |
| Pagar | `PUT /api/supplier-notes/{id}/pay` |
| Historial | `GET /api/supplier-notes/historial` |

Crear: `supplier_id*`, `delivery_date*`, `reminders`, `products*[]`
(`product_id*`, `quantity_agreed*`, `price_agreed*`, `discount`, `is_gift`).

### Fondo de proveedores (A, Al)

`GET /api/provider-funds`, `PUT /api/provider-funds/{id}` (`defined_amount`,
`extraction_limit`, `available_balance`), `POST /api/provider-funds/{id}/extract`
(`amount*`, `reason`). No hay ruta para crear ni borrar fondos.

### Empleados y roles (solo A)

`POST`, `PUT /{id}`, `DELETE /{id}` en `/api/employees`: `first_name*`,
`last_name*`, `email*`, `payroll_id*`, `hourly_rate*`, `role_id*`.
Al crear, la respuesta trae `temporary_password`: **mostrarla**, no se puede
consultar después. No se borra un empleado con ventas.

`POST`, `PUT /{id}`, `DELETE /{id}` en `/api/roles`: `name*`, `description*`.

## 3. Fotos

La única función con foto es **leer el ticket del proveedor**. Los productos no
tienen campo de imagen.

`POST /api/supplier-notes/{id}/scan` como `multipart/form-data`:

- `image*`: una foto JPG, PNG o WEBP (máx. 10 MB según el código; el servidor
  puede tener un límite menor, conviene enviar menos de 2 MB).

Respuesta: `message` y `products[]` con `nombre`, `codigo`, `cantidad`,
`precio_unitario`. Para vincularlos con el catálogo: `POST /api/products/match`
con `supplier_id` y `products[]`.

La foto **no cambia el inventario**. Flujo:

1. Tomar la foto y enviarla a `scan`.
2. Enviar las líneas a `products/match`.
3. Mostrar el resultado para que la persona lo revise.
4. Enviar `PUT /api/supplier-notes/{id}/confirm` con `products*[]`
   (`product_id*`, `quantity_received*`) y `observations`.
