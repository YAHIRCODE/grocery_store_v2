# 02 · Diagramas de Casos de Uso (UML)

Casos de uso representados con óvalos tipo estadio `([...])` para mantener proporciones legibles en GitHub, basados directamente en los grupos de middleware de `routes/api.php`.

## Matriz de Permisos por Rol (RBAC)

| Módulo / Endpoint | Administrador | Cajero | Almacenista |
| :--- | :---: | :---: | :---: |
| Ventas (`sales`: crear, cancelar, agregar partidas, cambiar cliente) | Sí | Sí | No |
| Revertir venta cancelada (`sales/{id}/revert`) | Sí | No | No |
| Turnos de caja (`cash-registers`: abrir, activo, cerrar, historial) | Sí | Sí | No |
| Clientes y préstamos/fiados (`clients`, `client-debts`, `pay`) | Sí | Sí | No |
| Productos (`products`: ver, crear, editar, `match`, códigos proveedor, restaurar) | Sí | Sí | Sí |
| Eliminar producto permanentemente (`force-delete`) | Sí *(bloqueado en demo)* | Sí *(bloqueado en demo)* | Sí *(bloqueado en demo)* |
| Categorías (`categories`) y ajustes/mermas (`inventory-adjustments`) | Sí | No | Sí |
| Consultar proveedores (`GET suppliers`) | Sí | No | Sí |
| Administrar proveedores y sus deudas (`suppliers`, `supplier-debts`) | Sí | No | No |
| Notas de proveedor y escaneo OCR (`supplier-notes`, `scan`, `confirm`, `pay`) | Sí | Sí | Sí |
| Fondo revolvente de proveedores (`provider-funds`, `extract`) | Sí | No | Sí |
| Empleados y roles (`employees`, `roles`) | Sí *(bloqueado en demo)* | No | No |
| Dashboard financiero y exportación PDF/CSV (`dashboard`, `reportes`) | Sí | No | No |

## 2.1 Administrador

```mermaid
flowchart LR
    A["Actor: Administrador"]
    subgraph SIS_ADM["Sistema Abarrotes Katy - Administración y Finanzas"]
        direction TB
        A1(["Consultar dashboard e indicadores financieros"])
        A2(["Exportar reportes ejecutivos en PDF y CSV"])
        A3(["Gestionar empleados, cuentas y roles"])
        A4(["Administrar catálogo de proveedores"])
        A5(["Controlar deudas con proveedores"])
        A6(["Revertir ventas canceladas"])
        A7(["Configurar monto y límite del fondo de proveedores"])
        A8(["Liquidar notas de proveedor"])
        A9(["Recibir alertas de notas confirmadas por correo"])
        A10(["Auditar historial de ventas, cortes y notas"])
    end
    A --- A1 & A2 & A3 & A4 & A5 & A6 & A7 & A8 & A9 & A10
    A2 -.->|"include"| A1
```

## 2.2 Cajero (Web POS y App Móvil Kotlin)

```mermaid
flowchart LR
    C["Actor: Cajero"]
    subgraph SIS_POS["Sistema Abarrotes Katy - Punto de Venta y Crédito"]
        direction TB
        C1(["Iniciar sesión con credenciales / Bearer Token"])
        C2(["Abrir turno de caja con fondo inicial"])
        C3(["Registrar venta por pieza, peso o paquete"])
        C4(["Cobrar en efectivo, tarjeta, transferencia o mixto"])
        C5(["Registrar venta a crédito (fiado)"])
        C6(["Cancelar venta individual o ticket completo"])
        C7(["Agregar productos a un ticket existente"])
        C8(["Reasignar cliente de un ticket"])
        C9(["Registrar abono a deuda de cliente"])
        C10(["Gestionar cartera y límite de crédito de clientes"])
        C11(["Cerrar turno y cuadrar efectivo esperado vs real"])
    end
    C --- C1 & C2 & C3 & C5 & C6 & C7 & C8 & C9 & C10 & C11
    C3 -.->|"include"| C2
    C3 -.->|"include"| C4
    C5 -.->|"extend: pago a crédito"| C3
    C5 -.->|"include"| C10
    C9 -.->|"include"| C10
    C11 -.->|"include"| C2
```

## 2.3 Almacenista (Web e Inventario Móvil con Cámara OCR)

```mermaid
flowchart LR
    L["Actor: Almacenista"]
    OCR["Sistema Externo: Cadena OCR"]
    subgraph SIS_INV["Sistema Abarrotes Katy - Inventario y Recepción"]
        direction TB
        L1(["Gestionar productos, unidades y categorías"])
        L2(["Registrar ajustes de inventario y mermas"])
        L3(["Restaurar productos en papelera (SoftDeletes)"])
        L4(["Crear nota de trato de proveedor"])
        L5(["Fotografiar y escanear ticket con OCR"])
        L6(["Vincular clave de proveedor y unidades por paquete"])
        L7(["Comparar ticket vs entrega y confirmar recepción"])
        L8(["Extraer efectivo autorizado del fondo de proveedores"])
        L9(["Consultar directorio de proveedores"])
    end
    L --- L1 & L2 & L3 & L4 & L5 & L7 & L8 & L9
    L5 --- OCR
    L5 -.->|"extend"| L4
    L6 -.->|"extend"| L7
    L7 -.->|"include"| L5
```

## 2.4 Procesos Automáticos y Modo Demo

```mermaid
flowchart LR
    S["Actor: Scheduler / Middleware"]
    subgraph SIS_SYS["Tareas Automáticas y Protección Demo"]
        direction TB
        S1(["Reiniciar base de datos demo a las 04:00 (demo:reset)"])
        S2(["Sembrar catálogo real y cuentas por rol (DemoSeeder)"])
        S3(["Marcar deudas de clientes vencidas (overdue)"])
        S4(["Bloquear borrados destructivos en modo DemoReadOnly"])
    end
    S --- S1 & S3 & S4
    S1 -.->|"include"| S2
```
