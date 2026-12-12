# 04 · Diagramas de Secuencia (UML)

Flujos transaccionales reales entre los clientes (**SPA React 19** y **App Móvil Kotlin**), la **API Laravel 13**, **MySQL** y servicios externos.

## 4.1 Inicio de Sesión (Web SPA y Móvil Bearer) y Autorización RBAC

```mermaid
sequenceDiagram
    autonumber
    actor U as Usuario
    participant C as SPA React / App Kotlin
    participant API as AuthController
    participant MW as Middleware Sanctum y Rol
    participant DB as MySQL

    U->>C: Ingresa correo y contraseña
    C->>API: POST /api/login (throttle 5 intentos/min)
    API->>DB: Valida credenciales y estado activo
    alt Credenciales válidas
        API->>DB: Genera sesión Sanctum / Bearer Token
        API-->>C: 200 OK (token, usuario, rol y perfil Employee)
        C->>API: Petición a /api/... con sesión o Authorization Bearer
        API->>MW: Verifica token Sanctum y rol requerido
        alt Rol autorizado
            MW-->>API: Permite acceso al controlador
            API-->>C: 200 OK (respuesta JSON)
        else Rol sin permiso
            MW-->>C: 403 Forbidden
        end
    else Credenciales incorrectas
        API-->>C: 401 Unauthorized / 429 Too Many Requests
    end
```

## 4.2 Apertura de Turno y Registro Transaccional de Venta

```mermaid
sequenceDiagram
    autonumber
    actor CJ as Cajero
    participant POS as POS (Web / Kotlin)
    participant API as SaleController
    participant DB as MySQL

    CJ->>POS: Abre turno capturando efectivo inicial
    POS->>API: POST /api/cash-registers/open
    API->>DB: Crea CashRegister (opening_cash, opened_at)
    CJ->>POS: Agrega productos (pieza, peso o paquete) y cobro
    POS->>API: POST /api/sales (partidas, método de pago, montos)
    API->>DB: BEGIN TRANSACTION
    API->>DB: Verifica Employee y CashRegister activo
    alt Sin turno abierto
        API->>DB: ROLLBACK
        API-->>POS: Error (no existe caja activa)
    else Con turno activo
        API->>DB: Bloquea productos y valida stock según ProductSaleUnit
        alt Stock insuficiente o presentación inválida
            API->>DB: ROLLBACK
            API-->>POS: 400 / 422 Error de validación
        else Stock válido
            API->>DB: Inserta partidas con mismo sale_group_id y desglose de pago
            API->>DB: Descuenta stock de cada Product
            API->>DB: COMMIT
            API-->>POS: 201 Created (ticket y cambio calculado)
        end
    end
```

## 4.3 Venta a Crédito (Fiado) con Bloqueo Concurrency-Safe (`lockForUpdate`)

```mermaid
sequenceDiagram
    autonumber
    actor CJ as Cajero
    participant POS as POS (Web / Kotlin)
    participant API as SaleController / ClientDebtController
    participant DB as MySQL

    CJ->>POS: Selecciona cliente y método de pago crédito
    POS->>API: POST /api/sales (payment_method=credit, client_id)
    API->>DB: BEGIN TRANSACTION
    API->>DB: SELECT Client FOR UPDATE (lockForUpdate)
    API->>DB: Suma saldos ClientDebt en estado pending y overdue
    API->>API: Calcula crédito disponible (credit_limit - adeudo)
    alt Total excede el crédito disponible
        API->>DB: ROLLBACK
        API-->>POS: 422 Crédito insuficiente (informa monto disponible)
    else Crédito suficiente
        API->>DB: Registra partidas con sale_group_id y descuenta stock
        API->>DB: COMMIT
        API-->>POS: Venta a crédito creada (sale_group_id)
        POS->>API: POST /api/client-debts (client_id, sale_group_id, monto, due_date)
        API->>DB: Crea registro ClientDebt en estado pending
        API-->>POS: 201 Deuda vinculada al ticket
    end
```

## 4.4 Abono Parcial o Liquidación de Deuda de Cliente

```mermaid
sequenceDiagram
    autonumber
    actor CJ as Cajero
    participant POS as POS (Web / Kotlin)
    participant API as ClientDebtController
    participant DB as MySQL

    CJ->>POS: Captura monto de abono del cliente
    POS->>API: POST /api/client-debts/{id}/pay
    API->>DB: Consulta deuda actual
    alt Deuda ya liquidada
        API-->>POS: 400 La deuda ya está pagada
    else Abono mayor al saldo pendiente
        API-->>POS: 422 El abono excede balance_due
    else Abono válido
        API->>DB: Actualiza balance_due = balance_due - abono
        opt balance_due llega a 0
            API->>DB: Cambia status = paid
        end
        API-->>POS: 200 OK (nuevo saldo pendiente)
    end
```

## 4.5 Cancelación y Reversión Administrativa de Ventas

```mermaid
sequenceDiagram
    autonumber
    actor CJ as Cajero
    actor AD as Administrador
    participant API as SaleController
    participant M as Modelo Sale
    participant DB as MySQL

    CJ->>API: POST /api/sales/{id}/cancel (o /sales/group/{saleGroupId}/cancel)
    API->>DB: BEGIN TRANSACTION
    API->>M: cancel()
    M->>DB: Marca status = cancelled
    M->>DB: Si fue crédito, ajusta deuda ligada a sale_group_id
    M->>DB: Reintegra stock al Product correspondiente
    API->>DB: COMMIT
    API-->>CJ: 200 OK (venta cancelada y stock restaurado)

    AD->>API: POST /api/sales/{id}/revert (solo rol Administrador)
    API->>M: revert()
    alt Stock actual menor al requerido
        M-->>API: false
        API-->>AD: 400 Stock insuficiente para revertir
    else Stock disponible
        M->>DB: Restaura status = completed, reactiva deuda y descuenta stock
        API-->>AD: 200 OK (venta reactivada)
    end
```

## 4.6 Nota de Proveedor: Alta, Escaneo OCR, Comparativa, Confirmación y Pago

```mermaid
sequenceDiagram
    autonumber
    actor CA as Cajero o Admin
    actor AL as Almacenista
    participant API as SupplierNoteController
    participant SC as TicketScanner + TicketTextParser
    participant OCR as Cadena OCR (Ollama/Claude/FreeOCR/Groq)
    participant DB as MySQL
    participant ML as Correo SMTP

    CA->>API: POST /api/supplier-notes (proveedor y productos pactados)
    API->>DB: Guarda SupplierNote en estado pending
    API->>ML: Envía SupplierNoteCreated a almacenistas

    AL->>API: POST /api/supplier-notes/{id}/scan (imagen ticket, máx 6/min)
    API->>SC: scan(nota, imagen)
    SC->>OCR: Transcribe en cascada con fallback automático
    OCR-->>SC: Texto crudo del ticket
    SC->>SC: TicketTextParser extrae partidas y verifica totales
    SC-->>API: Renglones detectados, códigos y diferencias
    API-->>AL: Vista comparativa lado a lado (ticket vs entrega)

    AL->>API: PUT /api/supplier-notes/{id}/confirm (cantidades reales y claves)
    API->>DB: BEGIN TRANSACTION
    API->>DB: Actualiza quantity_received e incrementa stock en Product
    API->>DB: Persiste ProductSupplierCode con units_per_package
    API->>DB: Marca status = confirmed (confirmed_by, confirmed_at)
    API->>DB: COMMIT
    API->>ML: Envía SupplierNoteConfirmed a administradores

    CA->>API: PUT /api/supplier-notes/{id}/pay
    API->>DB: Marca status = paid (paid_by, paid_at)
```

## 4.7 Extracción Controlada del Fondo de Proveedores

```mermaid
sequenceDiagram
    autonumber
    actor U as Admin o Almacenista
    participant API as ProviderFundController
    participant DB as MySQL

    U->>API: POST /api/provider-funds/{id}/extract (monto, motivo)
    API->>DB: Consulta ProviderFund activo
    alt Monto supera available_balance
        API-->>U: 400 Saldo insuficiente en el fondo
    else Monto supera extraction_limit por operación
        API-->>U: 400 Excede el límite máximo de extracción
    else Extracción autorizada
        API->>DB: Registra ProviderFundMovement (withdrawal, employee_id)
        API->>DB: Descuenta available_balance
        API-->>U: 200 OK (fondo actualizado)
    end
```

## 4.8 Cierre y Cuadre de Turno de Caja

```mermaid
sequenceDiagram
    autonumber
    actor CJ as Cajero
    participant POS as SPA / App Móvil
    participant API as CashRegisterController
    participant DB as MySQL

    CJ->>POS: Cuenta efectivo físico en gaveta al terminar turno
    POS->>API: POST /api/cash-registers/{id}/close (actual_cash)
    API->>DB: Obtiene turno abierto del Employee
    API->>DB: Suma cash_amount, card_amount y transfer_amount de ventas completadas
    API->>API: Calcula expected_cash = opening_cash + efectivo_ventas
    API->>DB: Guarda closed_at, actual_cash y expected_cash
    API-->>POS: Resumen de corte y diferencia (sobrante / faltante / cuadrado)
```
