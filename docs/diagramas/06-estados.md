# 06 · Diagramas de Estados (UML)

Máquinas de estado extraídas de las columnas `enum` y banderas lógicas en `database/migrations`.

## 6.1 Venta (`sales.status`)

```mermaid
stateDiagram-v2
    [*] --> completed : Venta registrada en caja
    completed --> cancelled : Cajero o Admin cancela (devuelve stock y ajusta fiado)
    cancelled --> completed : Solo Admin revierte (si existe stock disponible)
```

## 6.2 Nota de Proveedor (`supplier_notes.status`)

```mermaid
stateDiagram-v2
    [*] --> pending : Se registra nota de trato
    pending --> confirmed : Almacén valida entrega y suma stock
    confirmed --> paid : Se liquida al proveedor
    paid --> [*]
```

## 6.3 Deuda de Cliente (`client_debts.status`)

```mermaid
stateDiagram-v2
    [*] --> pending : Venta fiado autorizada
    pending --> pending : Abono parcial registrado
    pending --> overdue : Supera fecha de vencimiento (due_date)
    overdue --> pending : Reestructuración administrativa
    pending --> paid : Liquidación total (saldo cero)
    overdue --> paid : Liquidación total (saldo cero)
    paid --> [*]
```

## 6.4 Deuda con Proveedor (`supplier_debts.status`)

```mermaid
stateDiagram-v2
    [*] --> pending : Adeudo registrado
    pending --> paid : Pago confirmado
    paid --> [*]
```

## 6.5 Turno de Caja (`cash_registers`)

```mermaid
stateDiagram-v2
    [*] --> abierto : Apertura con fondo inicial (opening_cash)
    abierto --> abierto : Registro de ventas y cobros del turno
    abierto --> cerrado : Corte y arqueo final (closed_at)
    cerrado --> [*]
```

## 6.6 Ciclo de Borrado Lógico (`SoftDeletes` en Catálogos)

```mermaid
stateDiagram-v2
    [*] --> activo : Alta de registro
    activo --> papelera : Eliminación lógica (deleted_at)
    papelera --> activo : Restauración (restore)
    papelera --> [*] : Borrado definitivo (force-delete, bloqueado en demo)
```

## 6.7 Fondo Revolvente de Proveedores (`provider_funds`)

```mermaid
stateDiagram-v2
    [*] --> activo : Saldo inicial configurado
    activo --> activo : Extracción o reposición registrada
    activo --> inactivo : Desactivado por administración
    inactivo --> activo : Reactivado por administración
```
