# Grocery Store v2 — Sistema Integral POS, Inventario y OCR (Abarrotes Katy)

![Laravel 13](https://img.shields.io/badge/Laravel-13.x-FF2D20?logo=laravel&logoColor=white)
![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)
![React 19](https://img.shields.io/badge/React-19.x-61DAFB?logo=react&logoColor=black)
![Tailwind CSS v4](https://img.shields.io/badge/Tailwind_CSS-v4-06B6D4?logo=tailwindcss&logoColor=white)
![Kotlin](https://img.shields.io/badge/Kotlin-Android-7F52FF?logo=kotlin&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8.x-4479A1?logo=mysql&logoColor=white)

Rediseño integral de un sistema de gestión para una **tienda de abarrotes real (Abarrotes Katy)**, compuesto por una **API REST en Laravel 13**, un **frontend SPA en React 19** y una **aplicación móvil nativa en Kotlin**.

Esta versión (`v2`) parte de una **auditoría técnica propia** y del trabajo directo con el dueño, cajeros y almacenistas del negocio para corregir **fallas reales de integridad de datos, pérdidas operativas y vulnerabilidades de seguridad** heredadas de la primera versión (`v1`).

---

## Documentación Visual Completa (`docs/diagramas/`)

Además del resumen arquitectónico de esta portada, el repositorio incluye las **8 vistas formales de ingeniería de software** en Mermaid listas para visualizarse en GitHub:

| # | Documento | Contenido | Vista |
| :--- | :--- | :--- | :--- |
| **01** | [`01-c4-arquitectura.md`](./docs/diagramas/01-c4-arquitectura.md) | Contexto, Contenedores (Web + Kotlin + API), Componentes (`TicketScanner`, `DemoReadOnly`, `Mailables`) y Despliegue en Railway | **Modelo C4 (Niveles 1–4)** |
| **02** | [`02-casos-de-uso.md`](./docs/diagramas/02-casos-de-uso.md) | Matriz RBAC y diagramas de casos de uso para Administrador, Cajero, Almacenista y Tareas Automáticas | **UML Casos de Uso** |
| **03** | [`03-clases.md`](./docs/diagramas/03-clases.md) | Las 18 entidades Eloquent (`SoftDeletes`) y capa de controladores, middlewares y servicios OCR | **UML Clases** |
| **04** | [`04-secuencia.md`](./docs/diagramas/04-secuencia.md) | 8 secuencias transaccionales: Login, Venta, Fiado (`lockForUpdate`), Abonos, Cancelar/Revertir, OCR, Fondo y Corte | **UML Secuencia** |
| **05** | [`05-actividades.md`](./docs/diagramas/05-actividades.md) | Flujos operativos de caja, arqueo de turno, recepción con OCR, cobranza y mermas | **UML Actividades** |
| **06** | [`06-estados.md`](./docs/diagramas/06-estados.md) | Máquinas de estado de ventas, notas de proveedor, deudas, turnos, `SoftDeletes` y fondo | **UML Estados** |
| **07** | [`07-modelo-entidad-relacion.md`](./docs/diagramas/07-modelo-entidad-relacion.md) | Esquema MySQL completo con columnas, tipos y llaves `PK`/`FK`/`UK` + vistas enfocadas | **ERD Completo** |
| **08** | [`08-flujo-de-datos.md`](./docs/diagramas/08-flujo-de-datos.md) | Diagramas de flujo de datos de contexto y de procesos/almacenes | **DFD (Niveles 0 y 1)** |

---

## 1. Problemática Real y Auditoría Técnica (v1 → v2)

El negocio presentaba fugas de efectivo, descuadres de inventario, pérdida de control en ventas a crédito (*fiado*) y captura manual lenta al recibir proveedores. Además, la revisión técnica de la `v1` reveló brechas de seguridad y consistencia que fueron rediseñadas en software:

| Problemática / Falla Heredada (v1) | Solución de Ingeniería en Software (v2) | Módulos / Clases Clave |
| :--- | :--- | :--- |
| **Fugas de efectivo y errores en cortes de caja** | Turno obligatorio por empleado (`CashRegister`), pagos mixtos (efectivo, tarjeta con referencia, transferencia, fiado), agrupación por ticket (`sale_group_id`), arqueo esperado vs. real y zona horaria `America/Mexico_City`. | `CashRegisterController`, `SaleController` |
| **Olvidos y sobreendeudamiento en ventas a fiado** | Bloqueo pesimista (`lockForUpdate`) del cliente en transacción para validar `credit_limit` menos deudas `pending`/`overdue`, historial de abonos y ajuste automático al cancelar/revertir. | `SaleController`, `ClientDebtController` |
| **Descuadres de stock por presentaciones y mermas** | Equivalencias por paquete o peso (`ProductSaleUnit`, `units_per_package` en `ProductSupplierCode`), papelera con `SoftDeletes`, ajustes/mermas auditadas y alertas de `min_stock`. | `ProductController`, `InventoryAdjustmentController` |
| **Captura manual lenta de notas de proveedores** | Escaneo con `TicketScanner` en cascada (`Ollama glm-ocr` → `Claude` → `FreeOCR` → `Groq`) + `TicketTextParser`, vista comparativa lado a lado (`TicketReview.jsx`), avisos por correo (`SupplierNoteCreated` / `SupplierNoteConfirmed`) y fondo revolvente con límite de extracción (`ProviderFund`). | `SupplierNoteController`, `TicketScanner`, `ProviderFundController` |
| **Brechas de seguridad y protección de entorno Demo** | **Laravel Sanctum** (SPA + tokens Bearer para Kotlin), RBAC por rol, **Google 2FA**, `bepsvpt/secure-headers`, `throttle` en login/OCR, `trustProxies` restringido, `CUENTAS_PASSWORD` y modo **`DemoReadOnly`** con reinicio nocturno (`demo:reset` 04:00). | `AuthController`, `RoleMiddleware`, `DemoReadOnly` |
| **Falta de visibilidad financiera** | Dashboard con métricas e indicadores por periodo y exportación ejecutiva en **PDF y CSV**. | `DashboardController`, `ReportController` |

---

## 2. Arquitectura General del Sistema (Resumen C4)

```mermaid
flowchart TB
    subgraph Roles["Actores del Negocio"]
        R1["Administrador / Dueño"]
        R2["Cajero"]
        R3["Almacenista"]
    end

    subgraph Clients["Clientes (Web + Móvil Nativo)"]
        FE["Front-end SPA (React 19 + Vite 8 + Tailwind v4)"]
        MOB["App Móvil Android (Kotlin - POS, Cámara OCR e Inventario)"]
    end

    subgraph Backend["Backend y Persistencia (Docker Multi-Stage / Railway)"]
        BE["Laravel 13 API REST (Sanctum + RBAC + Google 2FA + DemoReadOnly)"]
        SCH["Scheduler (demo:reset 04:00 y tareas programadas)"]
        DB[("MySQL (grocery_store_2)")]
    end

    subgraph Externos["Servicios Externos"]
        OCR["TicketScanner OCR (1. Ollama -> 2. Claude -> 3. FreeOCR -> 4. Groq)"]
        SMTP["Servidor SMTP (SupplierNoteCreated / Confirmed)"]
    end

    R1 & R2 & R3 -->|"HTTPS"| FE
    R2 & R3 -->|"HTTPS + Cámara"| MOB
    FE -->|"Axios + Sanctum"| BE
    MOB -->|"REST JSON / Multipart + Bearer Token"| BE
    BE -->|"Eloquent ORM + lockForUpdate"| DB
    SCH -->|"Mantenimiento nocturno"| DB
    BE -->|"Transcripción de ticket"| OCR
    BE -->|"Avisos por correo"| SMTP
```

---

## 3. Flujos Principales (Resumen Secuencia UML)

### 3.1 Recepción de Mercancía, `TicketScanner` OCR y Notificaciones

```mermaid
sequenceDiagram
    autonumber
    actor CA as Cajero / Admin
    actor AL as Almacenista
    participant C as App Kotlin / Web React
    participant API as SupplierNoteController
    participant SC as TicketScanner + TicketTextParser
    participant DB as MySQL
    participant ML as Correo SMTP

    CA->>API: POST /api/supplier-notes (productos y precios pactados)
    API->>DB: Crea SupplierNote (pending)
    API->>ML: Envía SupplierNoteCreated a almacenistas

    AL->>C: Toma foto del ticket al recibir al proveedor
    C->>API: POST /api/supplier-notes/{id}/scan (throttle 6/min)
    API->>SC: Transcribe con Ollama/Claude/FreeOCR/Groq y parsea renglones
    SC-->>API: Partidas detectadas, códigos y diferencias
    API-->>C: Comparativa editable lado a lado (ticket vs entrega)

    AL->>C: Confirma cantidades reales y claves de proveedor
    C->>API: PUT /api/supplier-notes/{id}/confirm
    API->>DB: Transacción: guarda detalle, ProductSupplierCode y suma stock
    API->>ML: Envía SupplierNoteConfirmed a administradores

    opt Liquidación de nota
        CA->>API: PUT /api/supplier-notes/{id}/pay
        API->>DB: Marca nota como paid (paid_by, paid_at)
    end
```

### 3.2 Venta POS, Turno Activo y Fiado Concurrency-Safe

```mermaid
sequenceDiagram
    autonumber
    actor CJ as Cajero
    participant POS as POS (Web / Kotlin)
    participant API as SaleController
    participant DB as MySQL

    CJ->>POS: Verifica turno abierto en caja
    POS->>API: GET /api/cash-registers/active
    API-->>POS: CashRegister activo del Employee
    CJ->>POS: Escanea productos (pieza/peso/paquete) y elige método de pago
    POS->>API: POST /api/sales
    API->>DB: BEGIN + valida stock y equivalencia ProductSaleUnit
    alt Venta a crédito (Fiado)
        API->>DB: lockForUpdate en Client y suma deudas pending/overdue
        API->>API: Verifica total <= (credit_limit - adeudo)
    end
    API->>DB: Guarda partidas con mismo sale_group_id, descuenta stock y COMMIT
    API-->>POS: 201 Created + Ticket
    opt Si fue crédito
        POS->>API: POST /api/client-debts (vinculado a sale_group_id)
        API->>DB: Crea ClientDebt (pending)
    end
```

---

## 4. Modelo Entidad-Relación Resumido (ERD)

> Para consultar todas las columnas, tipos de datos y llaves `PK`/`FK`/`UK`, revisa [`docs/diagramas/07-modelo-entidad-relacion.md`](./docs/diagramas/07-modelo-entidad-relacion.md).

```mermaid
erDiagram
    ROLES ||--o{ USERS : asigna
    USERS ||--o| EMPLOYEES : perfil_operativo
    EMPLOYEES ||--o{ CASH_REGISTERS : abre_cierra
    CASH_REGISTERS ||--o{ SALES : agrupa_turno
    EMPLOYEES ||--o{ SALES : registra
    CLIENTS ||--o{ SALES : compra
    CLIENTS ||--o{ CLIENT_DEBTS : adeuda
    CATEGORIES ||--o{ PRODUCTS : clasifica
    SUPPLIERS ||--o{ PRODUCTS : surte
    PRODUCTS ||--o{ PRODUCT_SALE_UNITS : presentaciones
    PRODUCTS ||--o{ PRODUCT_SUPPLIER_CODES : claves_ocr
    SUPPLIERS ||--o{ PRODUCT_SUPPLIER_CODES : codifica
    PRODUCTS ||--o{ INVENTORY_ADJUSTMENTS : ajusta_merma
    PRODUCTS ||--o{ SALES : vendido
    SUPPLIERS ||--o{ SUPPLIER_NOTES : emite
    EMPLOYEES ||--o{ SUPPLIER_NOTES : crea_confirma_paga
    SUPPLIER_NOTES ||--o{ SUPPLIER_NOTE_DETAILS : detalla
    PRODUCTS ||--o{ SUPPLIER_NOTE_DETAILS : ingresa_stock
    SUPPLIERS ||--o{ SUPPLIER_DEBTS : genera_deuda
    PROVIDER_FUNDS ||--o{ PROVIDER_FUND_MOVEMENTS : movimientos
    EMPLOYEES ||--o{ PROVIDER_FUND_MOVEMENTS : extrae_deposita
```

---

## 5. Control de Acceso por Roles (RBAC)

| Módulo / Operación | Administrador | Cajero | Almacenista |
| :--- | :---: | :---: | :---: |
| **Ventas POS (`sales`) y cancelación de ticket** | ✅ | ✅ | ❌ |
| **Reversión administrativa de venta (`sales/{id}/revert`)** | ✅ | ❌ | ❌ |
| **Apertura, consulta y corte de caja (`cash-registers`)** | ✅ | ✅ | ❌ |
| **Clientes y cobro/control de fiados (`clients`, `client-debts`)** | ✅ | ✅ | ❌ |
| **Catálogo de productos y códigos (`products`)** | ✅ | ✅ | ✅ |
| **Categorías y ajustes/mermas (`categories`, `inventory-adjustments`)** | ✅ | ❌ | ✅ |
| **Notas de proveedor y escaneo OCR (`supplier-notes`, `scan`)** | ✅ | ✅ | ✅ |
| **Fondo revolvente de proveedores (`provider-funds`, `extract`)** | ✅ | ❌ | ✅ |
| **Consulta de proveedores (`GET suppliers`)** | ✅ | ❌ | ✅ |
| **Alta/edición de proveedores y sus deudas (`supplier-debts`)** | ✅ | ❌ | ❌ |
| **Empleados, roles, Dashboard y exportación PDF/CSV** | ✅ | ❌ | ❌ |

---

## 6. Stack Tecnológico

* **Backend / API:** PHP 8.3+, Laravel 13, Laravel Sanctum 4, `pragmarx/google2fa-laravel`, `bepsvpt/secure-headers`.
* **Frontend Web (`Front-end/`):** React 19, Vite 8, Tailwind CSS v4, React Router DOM 7, Axios, Lucide React.
* **Aplicación Móvil:** Kotlin (Android nativo consumiendo `/api` vía tokens Bearer de Sanctum; ver [`API-APP-MOVIL.md`](./API-APP-MOVIL.md)).
* **Base de Datos:** MySQL (`grocery_store_2`), con soporte de SQLite para pruebas automatizadas.
* **Pipeline OCR:** `TicketScanner` + `TicketTextParser` con fallback automático: `Ollama (glm-ocr)` → `Anthropic Claude` → `FreeOCR` → `Groq`.
* **Testing y Calidad:** PHPUnit 12 (backend), Vitest 5 + Testing Library (frontend), Laravel Pint, ESLint y GitHub Actions CI.
* **Infraestructura:** Docker multi-stage (`Dockerfile`), Railway (`railway.json`, healthcheck `/up`, `DemoReadOnly` + `demo:reset`), Vercel (`Front-end/vercel.json`).

---

## 7. Instalación, Pruebas y Despliegue

### 1. Backend (Laravel)

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Configura MySQL y al menos un motor OCR en `.env`:

```env
DB_CONNECTION=mysql
DB_DATABASE=grocery_store_2

CUENTAS_PASSWORD=tu_password_seguro

# Pipeline OCR (orden: Ollama -> Claude -> FreeOCR -> Groq)
OLLAMA_URL=http://localhost:11434
OLLAMA_OCR_MODEL=glm-ocr
ANTHROPIC_API_KEY=
FREEOCR_API_KEY=
GROQ_API_KEY=
```

Migra e inicia el servidor:

```bash
php artisan migrate --seed
php artisan serve
```

### 2. Frontend Web (`Front-end/`)

```bash
cd Front-end
cp .env.example .env
npm install
npm run dev
```

### 3. Pruebas Automatizadas y Producción

```bash
# Backend (crédito, paquetes, deudas vencidas, modo demo y autenticación)
php artisan test

# Frontend
cd Front-end && npm test
```

Para despliegue en contenedor y configuración de la demo pública consulta [`DEPLOY-RAILWAY.md`](./DEPLOY-RAILWAY.md).
