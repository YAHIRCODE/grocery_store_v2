# 05 · Diagramas de Actividades (UML)

Flujos operativos completos del negocio modelados con `flowchart TD` y nodos validados.

## 5.1 Proceso de Venta en Caja

```mermaid
flowchart TD
    I(["Inicio"]) --> A{"¿Turno de caja abierto?"}
    A -->|"No"| A1["Abrir turno capturando efectivo inicial"] --> B
    A -->|"Sí"| B["Agregar productos por código, búsqueda, peso o paquete"]
    B --> C{"¿Hay stock y precio válido?"}
    C -->|"No"| C1["Mostrar alerta en POS"] --> B
    C -->|"Sí"| D["Seleccionar método de pago"]
    D --> E{"Tipo de pago"}
    E -->|"Efectivo, tarjeta, transferencia o mixto"| F{"¿Monto cubre el total?"}
    E -->|"Crédito (Fiado)"| G{"¿Crédito disponible alcanza?"}
    G -->|"No"| G1["Rechazar venta por límite de crédito"] --> D
    G -->|"Sí"| H["Registrar venta a crédito y crear cargo en ClientDebt"]
    F -->|"No"| D
    F -->|"Sí"| K["Calcular cambio exacto"]
    H --> L["Agrupar partidas bajo el mismo sale_group_id"]
    K --> L
    L --> M["Descontar stock en transacción"]
    M --> N["Emitir resumen de ticket"]
    N --> O(["Fin"])
```

## 5.2 Cierre y Arqueo de Turno

```mermaid
flowchart TD
    I(["Inicio"]) --> A["Cajero cuenta el efectivo físico en caja"]
    A --> B["Sistema totaliza ventas en efectivo, tarjeta y transferencia del turno"]
    B --> C["Calcula esperado = efectivo inicial + ventas en efectivo"]
    C --> D["Guarda cierre con efectivo real, esperado y hora de cierre"]
    D --> E{"¿Existe diferencia?"}
    E -->|"Sí"| F["Reporta faltante o sobrante para auditoría"]
    E -->|"No"| G["Turno cerrado con caja cuadrada"]
    F --> H(["Fin"])
    G --> H
```

## 5.3 Recepción de Mercancía con Nota de Proveedor y OCR

```mermaid
flowchart TD
    I(["Inicio"]) --> A["Crear nota de proveedor con productos y precios pactados"]
    A --> B["Nota queda en pending y envía correo a almacenistas"]
    B --> C["Arriba el proveedor con mercancía y ticket físico"]
    C --> D["Fotografiar ticket desde App Kotlin o Web"]
    D --> E["TicketScanner ejecuta cadena OCR (Ollama -> Claude -> FreeOCR -> Groq)"]
    E --> F{"¿OCR transcribió el ticket?"}
    F -->|"No"| F1["Capturar cantidades manualmente"] --> H
    F -->|"Sí"| G["TicketTextParser extrae partidas y montos"]
    G --> G1["Vincular claves del proveedor y unidades por paquete"]
    G1 --> H["Comparar lado a lado lo pactado vs ticket vs entregado"]
    H --> J["Confirmar recepción de nota"]
    J --> K["Incrementar stock y registrar usuario/fecha de confirmación"]
    K --> L["Notificar por correo al Administrador con diferencias"]
    L --> M["Liquidar nota (con fondo disponible o pago directo)"]
    M --> N(["Fin"])
```

## 5.4 Gestión de Crédito (Fiado) y Cobranza

```mermaid
flowchart TD
    I(["Inicio"]) --> A["Cliente dado de alta con límite de crédito asignado"]
    A --> B["Solicita compra a crédito en caja"]
    B --> C{"¿Total menor o igual al crédito disponible?"}
    C -->|"No"| C1["Operación rechazada por límite excedido"] --> Z(["Fin"])
    C -->|"Sí"| D["Se registra ClientDebt en estado pending con fecha límite"]
    D --> E{"¿Cliente realiza abono?"}
    E -->|"Sí"| F["Descontar abono de balance_due"]
    F --> G{"¿Saldo llegó a cero?"}
    G -->|"Sí"| H["Cambiar deuda a estado paid"] --> Z
    G -->|"No"| E
    E -->|"No y vence la fecha"| J["Tarea automática marca deuda como overdue"]
    J --> E
```

## 5.5 Ajuste de Inventario y Alertas de Reposición

```mermaid
flowchart TD
    I(["Inicio"]) --> A["Almacenista detecta merma o sobrante físico"]
    A --> B{"Tipo de ajuste"}
    B -->|"Entrada"| C["Registrar addition con cantidad y motivo"]
    B -->|"Salida / Merma"| D["Registrar subtraction con cantidad y motivo"]
    C --> E["Actualizar stock actual del producto"]
    D --> E
    E --> F{"¿Stock quedó debajo de min_stock?"}
    F -->|"Sí"| G["Activar alerta visual de stock bajo en Dashboard"]
    F -->|"No"| H(["Fin"])
    G --> H
```
