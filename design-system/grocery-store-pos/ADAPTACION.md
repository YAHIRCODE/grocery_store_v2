# Adaptación del design system a este proyecto

`MASTER.md`, `tokens.css`, `tokens.json` y `preview.html` los generó la skill
`ui-ux-pro-max` (consulta: "grocery store point of sale internal dashboard dark",
densidad 8/10, variación 3/10, movimiento 2/10). Son una propuesta genérica para
"tienda de abarrotes"; este archivo dice qué se adopta y qué no, frente a lo que
ya existe en `Front-end/src/index.css`.

## Se adopta

| Del MASTER | Cómo se aplica aquí |
|---|---|
| Patrón *App Shell*: sidebar + barra de filtros + franja de KPIs + tabla + panel de detalle | Es la estructura que ya tienen Inventario, Historial de ventas y POS; se usa como referencia para ordenar cada pantalla. |
| Densidad 8/10 (escala 2·4·8·12·16·24·32 px) | Espaciado de tablas y formularios del POS. Las páginas mantienen `p-8` como margen exterior. |
| Estilo Minimalismo/Swiss: bordes de 1 px, sombras mínimas, jerarquía tipográfica clara | Ya coincide con el tema oscuro actual (superficies `surface` + `border`). |
| Colores semánticos: rojo destructivo, ámbar de alerta, verde de éxito | Se mapean a tokens: `--color-error` (existe), y faltan `success` y `warning` para stock bajo / pagado / pendiente. |
| Checklist: foco visible, `cursor-pointer`, contraste 4.5:1, `prefers-reduced-motion`, sin emojis como iconos | Criterio de revisión para los pasos de impeccable y break-ui. |

## No se adopta (y por qué)

- **Paleta verde/ámbar sobre fondo claro (`#ECFDF5`)**: la app ya tiene identidad
  propia (oscuro `#0C1117` + acento turquesa `#8BF2E6`) y un modo claro recién
  hecho. Cambiar la marca no es objetivo de esta prueba.
- **Rubik + Nunito Sans**: la app usa Hanken Grotesk. Lo que sí importa para un
  POS son las cifras: usar `tabular-nums` en precios, cantidades y totales.
- **Hover con `translateY` en tarjetas y botones**: contradice la propia regla
  "Layout-shifting hovers" del MASTER y en un POS mete ruido; basta con cambio
  de color/borde.
- **Scroll reveal con GSAP**: GSAP no está instalado y es una herramienta de
  trabajo, no una landing; el contenido debe estar visible de inmediato.
- **`backdrop-filter: blur` en modales**: costo de render sin beneficio aquí.
- **`transition: all`**: se reemplaza por propiedades concretas (`color`,
  `background-color`, `border-color`, `opacity`).

## Paleta semántica (aplicada en `Front-end/src/index.css`)

Cada color tiene un solo significado:

| Token | Significa | Oscuro | Claro | Ejemplos |
|---|---|---|---|---|
| `accent` | Acción / navegación | `#8BF2E6` (14.4:1) | `#0D6B64` (6.4:1) | Botón primario, menú activo, foco, enlaces |
| `success` | Todo bien | `#4ADE80` (10.9:1) | `#166534` (7.1:1) | Pagado, Activo, Al corriente, stock OK, ganancia, Cobrado |
| `warning` | Requiere atención | `#FBBF24` (11.4:1) | `#92400E` (7.1:1) | Pendiente, stock bajo, revisión pendiente |
| `error` | Problema | `#FFB4AB` (11.2:1) | `#B91C1C` (6.5:1) | Vencido, sin stock, cancelada, errores |
| `label` | Etiquetas de KPIs y encabezados | `#8FA8C2` (6.9:1) | `#4A6582` (6.0:1) | Sustituye a `text-structural` (2.4:1) |

Contrastes medidos sobre `surface`. El acento del modo claro pasó de `#0D9488`
(3.7:1, no llegaba a 4.5:1) a `#0D6B64`.

Regla al escribir componentes: no usar `accent` para estados. Si algo describe
"cómo está" (no "qué puedo hacer"), va en `success` / `warning` / `error`.
