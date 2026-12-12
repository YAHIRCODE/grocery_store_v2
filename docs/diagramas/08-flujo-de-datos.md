# 08 · Diagramas de Flujo de Datos (DFD)

## Nivel 0 · Diagrama de Contexto

```mermaid
flowchart LR
    ADM["Administrador"]
    CAJ["Cajero"]
    ALM["Almacenista"]
    OCR["Cadena de Servicios OCR"]
    COR["Servidor de Correo SMTP"]

    SYS(["0 Sistema Grocery Store v2 - Abarrotes Katy"])

    ADM -->|"Configuración, proveedores, pagos y consultas"| SYS
    SYS -->|"Dashboard financiero, reportes PDF/CSV y alertas"| ADM
    CAJ -->|"Apertura/cierre de turno, ventas POS y abonos"| SYS
    SYS -->|"Ticket, cambio y saldo de crédito disponible"| CAJ
    ALM -->|"Catálogo, ajustes, fotos de tickets y recepción"| SYS
    SYS -->|"Comparativa OCR, stock actual y notas pendientes"| ALM
    SYS -->|"Imagen del ticket físico"| OCR
    OCR -->|"Transcripción de partidas y montos"| SYS
    SYS -->|"Avisos de nota creada y confirmada"| COR
```

## Nivel 1 · Procesos Principales y Almacenes de Datos

```mermaid
flowchart TB
    ADM["Administrador"]
    CAJ["Cajero"]
    ALM["Almacenista"]
    OCR["Servicios OCR"]
    COR["Correo SMTP"]

    P1(["1. Autenticación, 2FA y Roles"])
    P2(["2. Turnos de Caja y Ventas POS"])
    P3(["3. Cartera de Clientes y Fiado"])
    P4(["4. Catálogo, Presentaciones y Mermas"])
    P5(["5. Notas de Proveedor y Escaneo OCR"])
    P6(["6. Fondo Revolvente de Proveedores"])
    P7(["7. Dashboard y Exportación PDF/CSV"])

    D1[("D1 Usuarios, Roles y Empleados")]
    D2[("D2 Productos, Unidades y Códigos")]
    D3[("D3 Turnos de Caja y Ventas")]
    D4[("D4 Clientes y Deudas")]
    D5[("D5 Proveedores y Notas")]
    D6[("D6 Fondo y Movimientos")]

    ADM & CAJ & ALM -->|"Credenciales / Token"| P1
    P1 -->|"Valida y registra sesión"| D1
    D1 -->|"Perfil Employee y permisos"| P1

    CAJ -->|"Cobro y turno"| P2
    D2 -->|"Precio y stock por unidad"| P2
    P2 -->|"Guarda ticket y corte"| D3
    P2 -->|"Descuenta stock"| D2

    CAJ -->|"Venta a crédito y abonos"| P3
    P2 -->|"Cargo con sale_group_id"| P3
    P3 -->|"Actualiza saldo"| D4
    D4 -->|"Límite de crédito y vencimientos"| P3

    ALM -->|"Altas, mermas y restauraciones"| P4
    P4 -->|"Actualiza inventario"| D2

    ALM -->|"Foto del ticket y confirmación"| P5
    P5 -->|"Envía imagen"| OCR
    OCR -->|"Texto transcrito"| P5
    P5 -->|"Guarda nota y claves"| D5
    P5 -->|"Incrementa stock recibido"| D2
    P5 -->|"Notifica diferencias"| COR

    ALM & ADM -->|"Extracción autorizada"| P6
    P6 -->|"Registra movimiento y saldo"| D6

    D2 & D3 & D4 & D5 -->|"Métricas consolidadas"| P7
    P7 -->|"Gráficas, PDF y CSV"| ADM
```
