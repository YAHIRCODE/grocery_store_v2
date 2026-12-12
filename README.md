# Grocery Store v2 — Sistema Integral POS, Inventario y OCR (Web + Móvil)

![Laravel 13](https://img.shields.io/badge/Laravel-13.x-FF2D20?logo=laravel&logoColor=white)
![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![React 19](https://img.shields.io/badge/React-19.x-61DAFB?logo=react&logoColor=black)
![Tailwind CSS v4](https://img.shields.io/badge/Tailwind_CSS-v4-06B6D4?logo=tailwindcss&logoColor=white)
![Kotlin](https://img.shields.io/badge/Kotlin-Android-7F52FF?logo=kotlin&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8.x-4479A1?logo=mysql&logoColor=white)

Rediseño integral de un sistema de gestión para una **tienda de abarrotes real**, compuesto por una **API REST en Laravel 13**, un **frontend SPA en React 19** y una **aplicación móvil nativa en Kotlin**.

Esta versión (`v2`) parte de una **auditoría técnica propia** y del trabajo directo con el dueño, cajeros y almacenistas del negocio para corregir **fallas reales de integridad de datos, pérdidas operativas y vulnerabilidades de seguridad** heredadas de la primera versión (`v1`).

---

## Tabla de Contenidos

1. [Problemática Real y Auditoría Técnica (v1 → v2)](#1-problemática-real-y-auditoría-técnica-v1--v2)
2. [Arquitectura del Sistema (Modelo C4)](#2-arquitectura-del-sistema-modelo-c4)
3. [Flujos Principales (Diagramas de Secuencia UML)](#3-flujos-principales-diagramas-de-secuencia-uml)
4. [Modelo de Base de Datos (ERD)](#4-modelo-de-base-de-datos-erd)
5. [Control de Acceso por Roles (RBAC)](#5-control-de-acceso-por-roles-rbac)
6. [Stack Tecnológico](#6-stack-tecnológico)
7. [Instalación, Pruebas y Despliegue](#7-instalación-pruebas-y-despliegue)

---

## 1. Problemática Real y Auditoría Técnica (v1 → v2)

El negocio presentaba fugas de efectivo, descuadres de inventario, pérdida de control en ventas a crédito (*fiado*) y captura manual lenta al recibir proveedores. Además, la revisión técnica de la `v1` reveló brechas de seguridad y consistencia que fueron rediseñadas desde cero en software:

| Problemática / Falla Heredada (v1) | Solución de Ingeniería en Software (v2) | Módulos / Endpoints Clave |
| :--- | :--- | :--- |
| **Fugas de efectivo y errores en cortes de caja** | Apertura/cierre obligatorio de caja (`CashRegister`), soporte de pagos mixtos (efectivo, tarjeta con referencia, transferencia, fiado), agrupación por ticket (`sale_group_id`) y corte en zona horaria `America/Mexico_City`. | `CashRegisterController`, `SaleController` |
| **Olvidos y sobreendeudamiento en ventas a fiado** | Historial formal de préstamos y abonos (`ClientDebt`), validación automática de **límite de crédito** y bloqueo por **deudas vencidas** antes de autorizar una venta a crédito. | `ClientDebtController` (`/api/client-debts/{id}/pay`) |
| **Descuadres de stock por presentaciones y mermas** | Conversión por unidades de venta y paquetes (`ProductSaleUnit`, `units_per_package` en `ProductSupplierCode`), registro auditado de ajustes/mermas y alertas de stock bajo. | `ProductController`, `InventoryAdjustmentController` |
| **Captura manual lenta de notas de proveedores** | Captura fotográfica desde Web o App Móvil (**Kotlin**) procesada por un **pipeline OCR en cascada** (`Ollama glm-ocr` → `Claude` → `FreeOCR` → `Groq`), vista comparativa lado a lado (ticket vs. entrega) y liquidación con fondo disponible (`ProviderFund`). | `SupplierNoteController` (`scan`, `confirm`, `pay`), `ProviderFundController` |
| **Brechas de seguridad y autenticación débil en v1** | **Laravel Sanctum** (sesiones SPA y tokens Bearer para móvil), middleware RBAC estricto por rol, **Google 2FA**, cabeceras HTTP seguras (`bepsvpt/secure-headers`), `throttle` contra fuerza bruta, restricción de `trustProxies` y credenciales parametrizadas (`CUENTAS_PASSWORD`). | `AuthController` (`/api/login`, `/api/me`, `/api/logout`) |
| **Falta de visibilidad financiera** | Dashboard con métricas operativas, ganancias/utilidades por periodo y exportación directa de reportes ejecutivos en **PDF y CSV**. | `DashboardController`, `ReportController` |

---

## 2. Arquitectura del Sistema (Modelo C4)

Tanto el cliente Web (**React 19** en Vercel) como la aplicación móvil (**Kotlin** en Android) consumen la misma API centralizada en **Laravel 13** desplegada con Docker en **Railway**, conectada a **MySQL** y al motor **OCR multicapa** con tolerancia a fallos.

```mermaid
flowchart TB
    subgraph Roles["Actores del Negocio"]
        R1["Administrador"]
        R2["Cajero"]
        R3["Almacenista"]
    end

    subgraph Clients["Clientes (Web + Móvil Nativo)"]
        FE["App Web SPA (React 19 + Vite 8 + Tailwind v4)"]
        MOB["App Móvil Android (Kotlin - POS, Cámara OCR e Inventario)"]
    end

    subgraph Cloud["Backend y Persistencia (Docker / Railway)"]
        BE["Laravel 13 API REST (Sanctum + RBAC + Google 2FA + SecureHeaders)"]
        DB[("MySQL (grocery_store_2)")]
    end

    subgraph OCR["Pipeline OCR de Tickets con Fallback"]
        O1["1. Ollama Local (glm-ocr)"]
        O2["2. Anthropic Claude API"]
        O3["3. FreeOCR API"]
        O4["4. Groq API"]
    end

    R1 & R2 & R3 -->|HTTPS| FE
    R2 & R3 -->|HTTPS + Cámara| MOB
    FE -->|Axios + Sanctum| BE
    MOB -->|REST JSON / Multipart + Bearer Token| BE
    BE -->|Eloquent ORM| DB
    BE -->|Escaneo de ticket| O1
    O1 -.->|Fallback| O2
    O2 -.->|Fallback| O3
    O3 -.->|Fallback| O4
```

---

## 3. Flujos Principales (Diagramas de Secuencia UML)

### 3.1 Recepción de Mercancía y Lectura OCR de Tickets de Proveedor

Elimina errores de captura manual permitiendo revisar lado a lado lo detectado en el ticket frente a la mercancía física entregada antes de afectar el inventario o el fondo de proveedores.

```mermaid
sequenceDiagram
    autonumber
    actor A as Almacenista / Admin
    participant C as App Kotlin / Web React
    participant API as SupplierNoteController
    participant OCR as Pipeline OCR (Ollama/Claude/FreeOCR/Groq)
    participant DB as MySQL

    A->>C: Crea nota de proveedor y captura foto del ticket
    C->>API: POST /api/supplier-notes
    API-->>C: Nota creada (estado pendiente)
    C->>API: POST /api/supplier-notes/{id}/scan (throttle 6/min)
    API->>OCR: Extrae partidas, códigos, cantidades y costos
    OCR-->>API: Datos estructurados del ticket
    API->>DB: Cruza códigos con ProductSupplierCode y Product
    DB-->>API: Coincidencias y factor units_per_package
    API-->>C: Vista comparativa editable (ticket original vs entrega)
    A->>C: Valida cantidades recibidas y confirma recepción
    C->>API: PUT /api/supplier-notes/{id}/confirm
    API->>DB: Guarda SupplierNoteDetail e incrementa stock en Product
    opt Pago inmediato con fondo o registro de deuda
        C->>API: PUT /api/supplier-notes/{id}/pay
        API->>DB: Descuenta de ProviderFund o actualiza SupplierDebt
    end
    API-->>C: Inventario y finanzas actualizados
```

### 3.2 Venta en Punto de Venta (POS), Caja Activa y Fiado con Límite de Crédito

```mermaid
sequenceDiagram
    autonumber
    actor CJ as Cajero
    participant POS as POS (Web / Kotlin)
    participant API as SaleController
    participant DB as MySQL

    CJ->>POS: Verifica apertura de turno en caja
    POS->>API: GET /api/cash-registers/active
    API-->>POS: Caja activa confirmada
    CJ->>POS: Agrega productos (pieza o paquete) y selecciona método de pago
    POS->>API: POST /api/sales (Bearer Token)
    API->>DB: Valida stock disponible y equivalencia en ProductSaleUnit
    alt Venta a crédito (Fiado) o Pago Mixto
        API->>DB: Verifica límite de crédito y ausencia de deudas vencidas del cliente
        API->>DB: Registra cargo en ClientDebt
    end
    API->>DB: Persiste partidas agrupadas por sale_group_id y descuenta stock
    DB-->>API: Transacción confirmada
    API-->>POS: 201 Created + Resumen de ticket
```

---

## 4. Modelo de Base de Datos (ERD)

```mermaid
erDiagram
    ROLE ||--o{ USER : asigna
    USER ||--o| EMPLOYEE : vincula
    USER ||--o{ CASH_REGISTER : abre_cierra
    USER ||--o{ SALE : registra
    CLIENT ||--o{ SALE : compra
    CLIENT ||--o{ CLIENT_DEBT : adeuda
    CATEGORY ||--o{ PRODUCT : clasifica
    PRODUCT ||--o{ PRODUCT_SALE_UNIT : define_presentaciones
    PRODUCT ||--o{ PRODUCT_SUPPLIER_CODE : mapea_codigo_proveedor
    PRODUCT ||--o{ INVENTORY_ADJUSTMENT : ajusta_merma
    SUPPLIER ||--o{ SUPPLIER_NOTE : emite
    SUPPLIER ||--o{ SUPPLIER_DEBT : genera_deuda
    SUPPLIER ||--o{ PROVIDER_FUND : asocia_fondo
    PROVIDER_FUND ||--o{ PROVIDER_FUND_MOVEMENT : registra_movimientos
    SUPPLIER_NOTE ||--o{ SUPPLIER_NOTE_DETAIL : detalla_partidas
    PRODUCT ||--o{ SUPPLIER_NOTE_DETAIL : ingresa_stock
```

---

## 5. Control de Acceso por Roles (RBAC)

Cada grupo de rutas en `routes/api.php` está protegido con `auth:sanctum` y validación estricta de rol (`role:...`):

| Módulo / Operación | Administrador | Cajero | Almacenista |
| :--- | :---: | :---: | :---: |
| **Ventas POS (`sales`) y cancelación de ticket** | ✅ | ✅ | ❌ |
| **Reversión administrativa de venta (`sales/{id}/revert`)** | ✅ | ❌ | ❌ |
| **Apertura, consulta y corte de caja (`cash-registers`)** | ✅ | ✅ | ❌ |
| **Clientes y cobro/control de fiados (`clients`, `client-debts`)** | ✅ | ✅ | ❌ |
| **Catálogo de productos y códigos (`products`)** | ✅ | ✅ | ✅ |
| **Categorías y ajustes/mermas (`categories`, `inventory-adjustments`)** | ✅ | ❌ | ✅ |
| **Notas de proveedor y escaneo OCR (`supplier-notes`, `scan`)** | ✅ | ✅ | ✅ |
| **Fondos para pago a proveedor (`provider-funds`)** | ✅ | ❌ | ✅ |
| **Consulta de proveedores (`GET suppliers`)** | ✅ | ❌ | ✅ |
| **Alta/edición de proveedores y sus deudas (`supplier-debts`)** | ✅ | ❌ | ❌ |
| **Empleados, roles, Dashboard y exportación PDF/CSV** | ✅ | ❌ | ❌ |

---

## 6. Stack Tecnológico

* **Backend / API:** PHP 8.3, Laravel 13, Laravel Sanctum 4, `pragmarx/google2fa-laravel`, `bepsvpt/secure-headers`.
* **Frontend Web (`Front-end/`):** React 19, Vite 8, Tailwind CSS v4, React Router DOM 7, Axios, Lucide React.
* **Aplicación Móvil:** Kotlin (Android nativo consumiendo la API vía tokens Bearer de Sanctum).
* **Base de Datos:** MySQL (`grocery_store_2`), con soporte de SQLite en memoria/archivo para pruebas automatizadas.
* **Pipeline OCR:** Integración jerárquica con fallback automático: `Ollama (glm-ocr)` → `Anthropic Claude` → `FreeOCR` → `Groq`.
* **Testing y Calidad:** PHPUnit 12 (backend), Vitest 5 + Testing Library (frontend), Laravel Pint, ESLint y GitHub Actions CI.
* **Infraestructura y Gestión:** Docker (`Dockerfile`), Railway (`railway.json`, healthcheck `/up`), Vercel (SPA) y gestión bajo **PMBOK + Jira (`Grocery_Store_2`)**.

---

## 7. Instalación, Pruebas y Despliegue

### Requisitos previos
* PHP >= 8.3 y Composer
* Node.js >= 20 (recomendado Node 24) y npm
* MySQL 8.x (o SQLite para desarrollo rápido)

### 1. Configurar Backend (Laravel)

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Configura tu base de datos en `.env` y al menos un proveedor para el lector OCR de tickets (basta con uno del orden de prioridad):

```env
DB_CONNECTION=mysql
DB_DATABASE=grocery_store_2

# Opcional para sembrar cuentas por rol de forma segura
CUENTAS_PASSWORD=tu_password_seguro

# Pipeline OCR (orden: Ollama -> Claude -> FreeOCR -> Groq)
OLLAMA_URL=http://localhost:11434
OLLAMA_OCR_MODEL=glm-ocr
ANTHROPIC_API_KEY=
FREEOCR_API_KEY=
GROQ_API_KEY=
```

Ejecuta migraciones e inicia el servidor:

```bash
php artisan migrate --seed
php artisan serve
```

### 2. Configurar Frontend Web (`Front-end/`)

```bash
cd Front-end
cp .env.example .env
npm install
npm run dev
```

### 3. Ejecutar Pruebas Automatizadas

```bash
# Pruebas de backend (integridad, límite de crédito, autenticación y rutas)
php artisan test

# Pruebas de frontend
cd Front-end && npm test
```

### 4. Despliegue en Producción
El repositorio incluye `Dockerfile`, configuración en `docker/` y `railway.json` con healthcheck en `/up`. Consulta la guía detallada en [`DEPLOY-RAILWAY.md`](./DEPLOY-RAILWAY.md).
