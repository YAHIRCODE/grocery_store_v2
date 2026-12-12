# Documentación Visual de Arquitectura — Grocery Store v2 (Abarrotes Katy)

Colección completa de **8 vistas de ingeniería de software** escritas en [Mermaid](https://mermaid.js.org/) nativo para GitHub, construidas a partir de las migraciones, modelos, controladores, middlewares, servicios y rutas reales del repositorio (`YAHIRCODE/grocery_store_v2`).

> Todos los diagramas utilizan sintaxis Mermaid estable y validada (sin módulos experimentales `C4*` que enciman flechas ni formas desproporcionadas), garantizando visualización limpia en GitHub, VS Code y exportadores PDF/DOCX.

| # | Documento | Qué documenta | Estándar / Vista |
| :--- | :--- | :--- | :--- |
| **01** | [01-c4-arquitectura.md](./01-c4-arquitectura.md) | Contexto, contenedores (Web + Kotlin + API), componentes internos y despliegue en Railway/Vercel | **Modelo C4 (Niveles 1 a 4)** |
| **02** | [02-casos-de-uso.md](./02-casos-de-uso.md) | Matriz RBAC y casos de uso por actor (Admin, Cajero, Almacenista, App Móvil y Scheduler) | **UML Casos de Uso** |
| **03** | [03-clases.md](./03-clases.md) | Modelos de dominio Eloquent (18 entidades) y capa de controladores, middlewares y servicios OCR | **UML Clases** |
| **04** | [04-secuencia.md](./04-secuencia.md) | 8 flujos: Login/2FA, Turno y Venta, Fiado (`lockForUpdate`), Abonos, Cancelar/Revertir, OCR, Fondo y Corte | **UML Secuencia** |
| **05** | [05-actividades.md](./05-actividades.md) | Venta en caja, cierre de turno, recepción con OCR, crédito/cobranza y ajustes de inventario | **UML Actividades** |
| **06** | [06-estados.md](./06-estados.md) | Ciclo de vida de ventas, notas de proveedor, deudas, turnos de caja, `SoftDeletes` y fondo | **UML Máquina de Estados** |
| **07** | [07-modelo-entidad-relacion.md](./07-modelo-entidad-relacion.md) | Esquema relacional MySQL completo con tipos de datos, llaves `PK`/`FK`/`UK` y submodelos | **ERD (Base de Datos)** |
| **08** | [08-flujo-de-datos.md](./08-flujo-de-datos.md) | Entradas, salidas, procesos y almacenes de datos del sistema | **DFD (Niveles 0 y 1)** |

---

## Reglas arquitectónicas clave reflejadas en los diagramas

1. **Integridad transaccional y concurrencia:** Las ventas y recepciones corren bajo transacciones SQL (`DB::transaction`), bloqueando filas críticas (`lockForUpdate`) al validar stock y límite de crédito (`credit_limit`).
2. **Trazabilidad por empleado y turno:** Las operaciones financieras (`CashRegister`, `Sale`, `ProviderFundMovement`, `SupplierNote`) quedan vinculadas al `Employee` autenticado y a su turno activo.
3. **Pipeline OCR resiliente:** `TicketScanner` consulta en cascada `Ollama (glm-ocr)` → `Anthropic Claude` → `FreeOCR` → `Groq`, y `TicketTextParser` estructura las partidas para validación lado a lado antes de afectar inventario.
4. **Borrado lógico (`SoftDeletes`):** Productos, clientes, proveedores, empleados y usuarios preservan integridad histórica mediante `deleted_at` y restauración controlada.
