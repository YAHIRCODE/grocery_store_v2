# 07 · Modelo Entidad-Relación (MySQL)

Esquema relacional completo de `grocery_store_2`.

* **Integridad histórica:** `users`, `employees`, `products`, `clients` y `suppliers` implementan `SoftDeletes` (`deleted_at`).
* **Agrupación de tickets:** Cada partida en `sales` representa un renglón del ticket compartido mediante `sale_group_id` (`uuid`); `client_debts.sale_group_id` referencia ese mismo identificador de ticket.
* **Trazabilidad operativa:** `employees` conecta al usuario autenticado con turnos de caja, ventas, notas de proveedor y movimientos del fondo.

## 7.1 Esquema Completo (18 Tablas de Dominio)

```mermaid
erDiagram
    roles ||--o{ users : tiene
    users ||--o| employees : perfil
    employees ||--o{ cash_registers : abre
    employees ||--o{ sales : registra
    employees ||--o{ provider_fund_movements : opera
    employees ||--o{ supplier_notes : gestiona
    cash_registers ||--o{ sales : agrupa
    clients ||--o{ sales : compra
    clients ||--o{ client_debts : debe
    categories ||--o{ products : clasifica
    suppliers ||--o{ products : surte
    products ||--o{ product_sale_units : presentaciones
    products ||--o{ product_supplier_codes : claves
    suppliers ||--o{ product_supplier_codes : claves
    products ||--o{ inventory_adjustments : ajustes
    products ||--o{ sales : vendido
    suppliers ||--o{ supplier_notes : notas
    supplier_notes ||--o{ supplier_note_details : renglones
    products ||--o{ supplier_note_details : incluido
    suppliers ||--o{ supplier_debts : adeuda
    provider_funds ||--o{ provider_fund_movements : movimientos

    roles {
        bigint id PK
        string name UK
        text description
    }
    users {
        bigint id PK
        string name
        string email UK
        string password
        bigint role_id FK
        boolean is_active
        timestamp deleted_at
    }
    employees {
        bigint id PK
        bigint user_id FK
        string first_name
        string last_name
        string payroll_id UK
        decimal hourly_rate
        boolean is_active
    }
    cash_registers {
        bigint id PK
        bigint employee_id FK
        decimal opening_cash
        decimal expected_cash
        decimal actual_cash
        timestamp opened_at
        timestamp closed_at
    }
    categories {
        bigint id PK
        string name
        text description
    }
    suppliers {
        bigint id PK
        string company_name
        string contact_name
        string phone
        string email
    }
    products {
        bigint id PK
        bigint category_id FK
        bigint supplier_id FK
        string name
        string barcode UK
        int stock
        int min_stock
        decimal purchase_price
        decimal price
        boolean is_active
    }
    product_sale_units {
        bigint id PK
        bigint product_id FK
        string unit_type "package o weight"
        int package_size
        decimal unit_price
    }
    product_supplier_codes {
        bigint id PK
        bigint product_id FK
        bigint supplier_id FK
        string code
        int units_per_package
    }
    inventory_adjustments {
        bigint id PK
        bigint product_id FK
        string adjustment_type "addition o subtraction"
        int quantity
        text reason
    }
    clients {
        bigint id PK
        string first_name
        string last_name
        string phone
        decimal credit_limit
    }
    client_debts {
        bigint id PK
        bigint client_id FK
        string sale_group_id
        decimal original_amount
        decimal balance_due
        date start_date
        date due_date
        string status "pending paid overdue"
    }
    sales {
        bigint id PK
        uuid sale_group_id
        bigint product_id FK
        bigint cash_register_id FK
        bigint employee_id FK
        bigint client_id FK
        int quantity
        string unit_type
        decimal unit_price
        decimal total_price
        decimal cash_amount
        decimal card_amount
        decimal transfer_amount
        decimal change_amount
        string card_reference
        string payment_method "cash card credit mixed transfer"
        string status "completed o cancelled"
    }
    supplier_notes {
        bigint id PK
        bigint supplier_id FK
        decimal total_amount
        string status "pending confirmed paid"
        date delivery_date
        text reminders
        bigint created_by FK
        bigint confirmed_by FK
        bigint paid_by FK
        timestamp confirmed_at
        timestamp paid_at
    }
    supplier_note_details {
        bigint id PK
        bigint supplier_note_id FK
        bigint product_id FK
        int quantity_agreed
        decimal quantity_received
        decimal price_agreed
        decimal discount
        boolean is_gift
    }
    supplier_debts {
        bigint id PK
        bigint supplier_id FK
        decimal amount
        string status "pending o paid"
    }
    provider_funds {
        bigint id PK
        decimal defined_amount
        decimal extraction_limit
        decimal available_balance
        boolean is_active
    }
    provider_fund_movements {
        bigint id PK
        bigint provider_fund_id FK
        bigint employee_id FK
        string type "deposit o withdrawal"
        decimal amount
        text reason
    }
```

## 7.2 Submodelo Enfocalizado: Punto de Venta, Turnos y Fiado

```mermaid
erDiagram
    employees ||--o{ cash_registers : abre
    cash_registers ||--o{ sales : agrupa
    employees ||--o{ sales : vende
    products ||--o{ sales : vendido
    clients ||--o{ sales : compra
    clients ||--o{ client_debts : adeuda

    sales {
        uuid sale_group_id
        int quantity
        decimal total_price
        string payment_method
        string status
    }
    client_debts {
        string sale_group_id
        decimal original_amount
        decimal balance_due
        date due_date
        string status
    }
```

## 7.3 Submodelo Enfocalizado: Abastecimiento, Claves OCR y Fondo

```mermaid
erDiagram
    suppliers ||--o{ supplier_notes : emite
    supplier_notes ||--o{ supplier_note_details : contiene
    products ||--o{ supplier_note_details : ingresa
    suppliers ||--o{ product_supplier_codes : codifica
    products ||--o{ product_supplier_codes : equivale
    provider_funds ||--o{ provider_fund_movements : registra
    employees ||--o{ provider_fund_movements : ejecuta

    product_supplier_codes {
        string code
        int units_per_package
    }
    supplier_note_details {
        int quantity_agreed
        decimal quantity_received
        decimal price_agreed
    }
```
