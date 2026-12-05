// Prepara la foto de un ticket térmico antes de mandarla al OCR.
//
// En una foto de celular el ticket suele ser una tira angosta sobre un fondo
// oscuro: a la resolución original cada letra mide ~6 px y el modelo de visión
// inventa dígitos. Aquí se recorta la tira de papel, se amplía a un ancho
// legible y se parte en trozos con traslape, para que cada trozo llegue al
// modelo con letras de tamaño útil.

const TARGET_WIDTH = 900; // px de ancho de la tira ya ampliada
const MAX_PIECE_HEIGHT = 1800; // px por trozo, ya ampliado
const OVERLAP = 60; // px (en la foto original) que se repiten entre trozos
const MAX_PIECES = 3; // el modelo de respaldo (Groq) acepta hasta 3 imágenes por petición

function loadImage(file) {
  return new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file);
    const img = new Image();
    img.onload = () => { URL.revokeObjectURL(url); resolve(img); };
    img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('No se pudo leer la imagen')); };
    img.src = url;
  });
}

// Columna de inicio y fin de la franja clara más ancha (el papel)
function findPaperColumns(ctx, w, h) {
  const { data } = ctx.getImageData(0, 0, w, h);
  const step = Math.max(1, Math.floor(h / 400));
  const cols = new Float32Array(w);
  for (let x = 0; x < w; x++) {
    let sum = 0;
    let n = 0;
    for (let y = 0; y < h; y += step) {
      const i = (y * w + x) * 4;
      sum += (data[i] + data[i + 1] + data[i + 2]) / 3;
      n++;
    }
    cols[x] = sum / n;
  }
  let max = 0;
  for (const v of cols) if (v > max) max = v;
  const thr = max * 0.75;
  let best = [0, w];
  let bestLen = 0;
  let start = -1;
  for (let x = 0; x <= w; x++) {
    const on = x < w && cols[x] >= thr;
    if (on && start < 0) start = x;
    if (!on && start >= 0) {
      if (x - start > bestLen) { bestLen = x - start; best = [start, x]; }
      start = -1;
    }
  }
  // Si no hay una tira clara evidente (ticket escaneado, foto de cerca), no se recorta
  if (bestLen < w * 0.12) return [0, w];
  const pad = Math.round(bestLen * 0.04);
  return [Math.max(0, best[0] - pad), Math.min(w, best[1] + pad)];
}

function toBlob(canvas) {
  return new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.92));
}

/**
 * Devuelve una lista de Blobs JPEG (uno o varios trozos, de arriba hacia abajo).
 * Si algo falla, devuelve el archivo original para no bloquear la captura.
 */
export async function prepareTicketImage(file) {
  try {
    const img = await loadImage(file);
    const w = img.naturalWidth;
    const h = img.naturalHeight;
    const src = document.createElement('canvas');
    src.width = w;
    src.height = h;
    const sctx = src.getContext('2d', { willReadFrequently: true });
    sctx.drawImage(img, 0, 0);

    const [x0, x1] = findPaperColumns(sctx, w, h);
    const cw = x1 - x0;
    const scale = Math.max(1, Math.min(4, TARGET_WIDTH / cw));
    const pieces = Math.min(MAX_PIECES, Math.max(1, Math.ceil((h * scale) / MAX_PIECE_HEIGHT)));
    const pieceSrcH = Math.ceil(h / pieces);

    const out = [];
    for (let i = 0; i < pieces; i++) {
      const y0 = Math.max(0, i * pieceSrcH - OVERLAP);
      const y1 = Math.min(h, (i + 1) * pieceSrcH + OVERLAP);
      const c = document.createElement('canvas');
      c.width = Math.round(cw * scale);
      c.height = Math.round((y1 - y0) * scale);
      const ctx = c.getContext('2d');
      ctx.imageSmoothingQuality = 'high';
      // Escala de grises con más contraste: el texto térmico se lee mejor
      ctx.filter = 'grayscale(1) contrast(1.35)';
      ctx.drawImage(src, x0, y0, cw, y1 - y0, 0, 0, c.width, c.height);
      out.push(await toBlob(c));
    }
    return out;
  } catch {
    return [file];
  }
}
