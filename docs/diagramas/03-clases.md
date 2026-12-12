# 03 · Diagramas de Clases (UML)

Clases reales de `app/Models`, `app/Http/Controllers/Api`, `app/Http/Middleware` y `app/Services`.

## 3.1 Seguridad, Personal y Turnos de Caja

```mermaid
classDiagram
    direction LR
    class Role {
        +bigint id
        +String name
        +String description
    }
    class User {
        +bigint id
        +String name
        +String email
        +boolean is_active
        +isAdmin() boolean
    }
    class Employee {
        +bigint id
        +String first_name
        +String last_name
        +String payroll_id
        +Decimal hourly_rate
        +boolean is_active
    }
    class CashRegister {
        +bigint id
        +Decimal opening_cash
        +Decimal expected_cash
        +Decimal actual_cash
        +Timestamp opened_at
        +Timestamp closed_at
    }
    Role "1" --> "*" User : asigna
    User "1" --> "0..1" Employee : perfil_operativo
    Employee "1" --> "*" CashRegister : abre_cierra_turnos
```

## 3.2 Catálogo, Ventas POS y Cartera de Crédito (Fiado)

```mermaid
classDiagram
    direction LR
    class Category {
        +String name
        +String description
    }
    class Product {
        +String name
        +String barcode
        +int stock
        +int min_stock
        +Decimal purchase_price
        +Decimal price
        +boolean is_active
        +Timestamp deleted_at
    }
    class ProductSaleUnit {
        +String unit_type
        +int package_size
        +Decimal unit_price
    }
    class ProductSupplierCode {
        +String code
        +int units_per_package
    }
    class InventoryAdjustment {
        +String adjustment_type
        +int quantity
        +String reason
    }
    class Sale {
        <<TicketLine>>
        +UUID sale_group_id
        +int quantity
        +String unit_type
        +Decimal unit_price
        +Decimal total_price
        +Decimal cash_amount
        +Decimal card_amount
        +Decimal transfer_amount
        +String card_reference
        +Decimal change_amount
        +String payment_method
        +String status
        +cancel() bool
        +revert() bool
    }
    class Client {
        +String first_name
        +String last_name
        +String phone
        +Decimal credit_limit
        +Timestamp deleted_at
    }
    class ClientDebt {
        +String sale_group_id
        +Decimal original_amount
        +Decimal balance_due
        +Date start_date
        +Date due_date
        +String status
    }
    class CashRegister
    class Employee
    class Supplier

    Category "1" --> "*" Product
    Supplier "1" --> "*" Product
    Product "1" --> "*" ProductSaleUnit
    Product "1" --> "*" ProductSupplierCode
    Supplier "1" --> "*" ProductSupplierCode
    Product "1" --> "*" InventoryAdjustment
    Product "1" --> "*" Sale
    CashRegister "1" --> "*" Sale
    Employee "1" --> "*" Sale
    Client "0..1" --> "*" Sale
    Client "1" --> "*" ClientDebt
```

## 3.3 Compras, Notas de Proveedor y Fondo Revolvente

```mermaid
classDiagram
    direction LR
    class Supplier {
        +String company_name
        +String contact_name
        +String phone
        +String email
        +Timestamp deleted_at
    }
    class SupplierNote {
        <<NotaDeTrato>>
        +Decimal total_amount
        +String status
        +Date delivery_date
        +String reminders
        +String observations
        +Timestamp confirmed_at
        +Timestamp paid_at
    }
    class SupplierNoteDetail {
        +int quantity_agreed
        +Decimal quantity_received
        +Decimal price_agreed
        +Decimal discount
        +boolean is_gift
    }
    class SupplierDebt {
        +Decimal amount
        +String status
    }
    class ProviderFund {
        +Decimal defined_amount
        +Decimal extraction_limit
        +Decimal available_balance
        +boolean is_active
    }
    class ProviderFundMovement {
        +String type
        +Decimal amount
        +String reason
    }
    class Product
    class Employee

    Supplier "1" --> "*" SupplierNote
    SupplierNote "1" --> "*" SupplierNoteDetail
    Product "1" --> "*" SupplierNoteDetail
    Supplier "1" --> "*" SupplierDebt
    ProviderFund "1" --> "*" ProviderFundMovement
    Employee "1" --> "*" ProviderFundMovement
    Employee "1" --> "*" SupplierNote : crea_confirma_paga
```

## 3.4 Capa de Aplicación: Middlewares, Controladores y Servicios OCR

```mermaid
classDiagram
    direction TB
    class RoleMiddleware {
        +handle(request, next, roles)
    }
    class DemoReadOnly {
        +handle(request, next)
    }
    class AuthController {
        +login()
        +me()
        +logout()
    }
    class SaleController {
        +store()
        +addItems()
        +cancel()
        +cancelGroup()
        +revert()
        +updateClient()
    }
    class ProductController {
        +match()
        +trashed()
        +restore()
        +forceDelete()
        +storeSupplierCode()
    }
    class SupplierNoteController {
        +store()
        +scan()
        +scanEjemplo()
        +confirm()
        +pay()
        +historial()
    }
    class ClientDebtController {
        +pay()
    }
    class CashRegisterController {
        +open()
        +active()
        +close()
    }
    class ProviderFundController {
        +extract()
        +update()
    }
    class DashboardController {
        +index()
        +reporteVentas()
        +reporteProductos()
        +reporteClientes()
        +reporteDeudas()
    }
    class ReportController {
        +dashboardPdf()
        +dashboardCsv()
    }
    class TicketScanner {
        +scan()
        +scanTexto()
        -transcribir()
        -conOllama()
        -conClaude()
        -conFreeOcr()
        -conGroq()
    }
    class TicketTextParser {
        +parse()
    }

    RoleMiddleware ..> AuthController : protege_endpoints
    DemoReadOnly ..> ProductController : protege_demo
    SupplierNoteController --> TicketScanner : delega_ocr
    TicketScanner --> TicketTextParser : estructura_texto
    SaleController ..> ClientDebtController : gestiona_fiado
    ReportController ..> DashboardController : exporta_metricas
```
