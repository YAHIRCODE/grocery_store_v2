# 01 · Arquitectura con el Modelo C4

Sistema de Gestión para **Tienda de Abarrotes Katy — Grocery Store v2**. Cuatro niveles jerárquicos: **Contexto → Contenedores → Componentes → Despliegue** (representados con `flowchart` estructurado para evitar superposición de flechas en GitHub).

## Nivel 1 · Contexto del Sistema

Quién interactúa con el sistema y con qué servicios externos se comunica.

```mermaid
flowchart TB
    subgraph Actores["Usuarios del Negocio"]
        ADM["Administrador / Dueño (Supervisa ventas, deudas, finanzas y reportes)"]
        CAJ["Cajero (Abre turno, cobra en POS, gestiona fiados y cierra caja)"]
        ALM["Almacenista (Controla stock, mermas y recibe notas con OCR)"]
    end

    KATY["Sistema Grocery Store v2 - Abarrotes Katy (POS Web + Móvil, Inventario, Fiados, Notas OCR y Fondos)"]

    subgraph Externos["Sistemas Externos"]
        OCR["Proveedores IA / OCR (1. Ollama GLM-OCR, 2. Claude, 3. FreeOCR, 4. Groq)"]
        SMTP["Servidor de Correo SMTP (Avisos de notas creadas y confirmadas)"]
        TOTP["Google Authenticator / TOTP (Segundo factor 2FA)"]
    end

    ADM -->|"Administra y exporta PDF/CSV"| KATY
    CAJ -->|"Opera turnos, ventas y abonos"| KATY
    ALM -->|"Escanea tickets y ajusta stock"| KATY
    KATY -->|"Envía imagen de ticket y recibe texto (HTTPS)"| OCR
    KATY -->|"Envía alertas operativas (SMTP)"| SMTP
    KATY -.->|"Valida código 2FA"| TOTP
```

## Nivel 2 · Contenedores

Piezas ejecutables y almacenes de datos que conforman la plataforma Web y Móvil.

```mermaid
flowchart TB
    subgraph Usuarios["Actores"]
        U_WEB["Admin, Cajero y Almacenista (Navegador)"]
        U_MOB["Cajero y Almacenista (Dispositivo Android)"]
    end

    subgraph Clientes["Aplicaciones Cliente"]
        SPA["Front-end SPA (React 19 + Vite 8 + Tailwind v4 + React Router 7 + Axios)"]
        KOT["App Móvil Nativa (Kotlin Android - POS móvil, cámara OCR y catálogo)"]
    end

    subgraph Backend["Backend Grocery Store v2 (Laravel 13 / PHP 8.3+)"]
        API["API REST Laravel 13 (Sanctum, RBAC, Google 2FA, SecureHeaders, Reportes PDF/CSV)"]
        SCHED["Programador Laravel (artisan schedule:work - demo:reset 04:00 y vencimientos)"]
        DB[("MySQL (grocery_store_2 - 18 tablas transaccionales)")]
    end

    OCR["Cadena OCR (Ollama / Claude / FreeOCR / Groq)"]
    SMTP["Servidor SMTP (Mailables Laravel)"]

    U_WEB -->|"HTTPS"| SPA
    U_MOB -->|"HTTPS + Cámara"| KOT
    SPA -->|"JSON + Sesión / Token Sanctum"| API
    KOT -->|"JSON / Multipart + Bearer Token Sanctum"| API
    API -->|"Eloquent ORM + Transacciones SQL"| DB
    SCHED -->|"Mantenimiento y demo:reset"| DB
    API -->|"Transcripción OCR (HTTPS)"| OCR
    API -->|"Notificaciones"| SMTP
```

## Nivel 3 · Componentes Internos de la API (Laravel)

Capas internas dentro de `app/` y `routes/api.php`.

```mermaid
flowchart TB
    CLI["Front-end SPA (React) y App Móvil (Kotlin)"]

    subgraph API_Boundary["API REST Laravel 13"]
        RUT["routes/api.php (Agrupación de endpoints y permisos por rol)"]
        MW["Middlewares (auth:sanctum, RoleMiddleware, DemoReadOnly, SecureHeaders, throttle)"]
        CTRL["Controladores API - 16 clases (Auth, Sale, CashRegister, Product, ClientDebt, SupplierNote, ProviderFund, Dashboard, Report...)"]
        SCAN["TicketScanner (app/Services - Orquesta fallback Ollama -> Claude -> FreeOCR -> Groq)"]
        PARS["TicketTextParser (app/Services - Extrae renglones, cantidades, costos y valida totales)"]
        MOD["Modelos Eloquent - 18 entidades (app/Models con SoftDeletes y reglas de dominio)"]
        MAIL["Mailables (SupplierNoteCreated y SupplierNoteConfirmed)"]
    end

    DB[("MySQL")]
    OCR["APIs Externas OCR"]
    SMTP["Servidor SMTP"]

    CLI -->|"Petición HTTP JSON"| RUT
    RUT -->|"Filtra"| MW
    MW -->|"Autoriza"| CTRL
    CTRL -->|"Transacciones y lockForUpdate"| MOD
    CTRL -->|"POST /supplier-notes/{id}/scan"| SCAN
    SCAN -->|"Texto crudo"| PARS
    SCAN -->|"HTTPS"| OCR
    CTRL -->|"Dispara avisos"| MAIL
    MAIL -->|"SMTP"| SMTP
    MOD -->|"SQL"| DB
```

## Nivel 4 · Despliegue en Producción y Demo

Soporta tanto despliegue unificado en **Railway** (imagen Docker multi-stage con modo demo autolimpiable) como frontend separado en **Vercel** (`Front-end/vercel.json`) y clientes **Android Kotlin**.

```mermaid
flowchart LR
    subgraph Dispositivos["Dispositivos de Usuario"]
        BRW["Navegador Web (SPA React 19)"]
        AND["Teléfono Android (App Kotlin)"]
    end

    subgraph Vercel_Opt["Hosting Estático Opcional"]
        VRC["Vercel CDN (Front-end SPA con vercel.json)"]
    end

    subgraph Railway["Nube Railway (Dockerfile Multi-Stage + railway.json)"]
        subgraph Container["Contenedor Único (Node build + Composer + PHP CLI)"]
            SRV["Laravel Server (Sirve /api, healthcheck /up y public/spa.html)"]
            CRN["Proceso schedule:work (Ejecuta demo:reset diario a las 04:00)"]
        end
        MYSQL[("MySQL Administrado (Sembrado con DemoSeeder y RoleTestUsersSeeder)")]
    end

    BRW -->|"HTTPS"| VRC
    BRW -->|"HTTPS (Mismo dominio sin CORS)"| SRV
    VRC -->|"VITE_API_URL (/api)"| SRV
    AND -->|"HTTPS Bearer Token (/api)"| SRV
    SRV -->|"TCP 3306"| MYSQL
    CRN -->|"Reinicia datos demo"| MYSQL
```
