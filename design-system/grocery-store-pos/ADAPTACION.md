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

## Tokens propuestos para añadir a `@theme`

```css
--color-success: #4ADE80;   /* modo claro: #15803D */
--color-warning: #FBBF24;   /* modo claro: #B45309 */
```
