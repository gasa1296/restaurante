# 🍽️ Plan de Desarrollo: Sistema Integral de Gestión para Restaurante

> **Documento:** PLAN.md  
> **Versión:** 1.1.0 (Arquitectura Empresarial & Principios SOLID)  
> **Estado:** Aprobado para Ejecución  
> **Tecnologías Base:** Laravel 13, Filament 5, Spatie Laravel-Permission, Vue.js 3 + Inertia.js v3, Tailwind CSS v4, TypeScript.

---

## 📑 Tabla de Contenidos

1. [Visión General y Arquitectura del Sistema](#1-visión-general-y-arquitectura-del-sistema)
2. [Stack Tecnológico y Herramientas](#2-stack-tecnológico-y-herramientas)
3. [Cumplimiento y Aplicación de Principios SOLID](#3-cumplimiento-y-aplicación-de-principios-solid)
4. [Estructura de Directorios Orientada al Dominio y Contratos](#4-estructura-de-directorios-orientada-al-dominio-y-contratos)
5. [Matriz de Roles y Permisos (RBAC)](#5-matriz-de-roles-y-permisos-rbac)
6. [Diseño del Modelo de Datos (Base de Datos)](#6-diseño-del-modelo-de-datos-base-de-datos)
7. [Motor de Inventarios y Principio Kardex](#7-motor-de-inventarios-y-principio-kardex)
8. [Módulo POS (Point of Sale) - Frontend Inertia/Vue](#8-módulo-pos-point-of-sale---frontend-inertiavue)
9. [Módulo KDS (Kitchen Display System) - Cocina y Barra](#9-módulo-kds-kitchen-display-system---cocina-y-barra)
10. [Panel de Administración y Estadísticas (Filament 5)](#10-panel-de-administración-y-estadísticas-filament-5)
11. [Estrategia de Pruebas y Calidad (Pest 5)](#11-estrategia-de-pruebas-y-calidad-pest-5)
12. [Roadmap de Implementación por Fases](#12-roadmap-de-implementación-por-fases)

---

## 1. Visión General y Arquitectura del Sistema

El sistema es una solución omnicanal y de alto rendimiento diseñada para la operación continua de restaurantes y bares. Integra en tiempo real las operaciones de sala (meseros), caja, despacho en cocina/barra y administración estratégica.

### Arquitectura de Solución

- **Backoffice & Business Intelligence (Filament 5):** Gestión central de catálogos, proveedores, compras, recetas (Bill of Materials), configuración de áreas/mesas, auditorías, cortes de caja y analítica multidimensional con filtros arbitrarios.
- **Frontend Operativo SPA (Vue 3 + Inertia v3):**
    - **POS (Terminal Punto de Venta):** Interfaz táctil reactiva para salones, terrazas y cajas. Control de mesas, apertura de cuentas, adición rápida con modificadores, precuenta y cobros.
    - **KDS (Sistema de Pantallas de Producción):** Pantallas para Cocina (caliente/fría) y Barra (bebidas) con actualización en tiempo real, alarmas visuales/sonoras por tiempo de espera y despacho ítem por ítem o ticket completo.
- **Capa de Servicios y Dominio (Laravel 13):**
    - Motor de inventario con valoración **Kardex (Costo Promedio Ponderado)**.
    - Procesamiento desacoplado mediante **Domain Actions**, **Estrategias (Strategies)** y procesamiento asíncrono vía Queues (`DeductInventoryJob`, `PrintReceiptJob`).
    - Sincronización en tiempo real vía **Laravel Reverb (WebSockets)** o SSE con fallback a polling optimista.

```mermaid
flowchart TD
    subgraph Clientes_Frontends["Interfaces de Usuario (Vue 3 + Inertia v3)"]
        POS["Terminal POS (Meseros / Cajeros)"]
        KDS_Cocina["KDS Cocina (Chef / Cocineros)"]
        KDS_Barra["KDS Barra (Bartenders)"]
    end

    subgraph Backoffice["Administración & BI"]
        FILAMENT["Filament 5 Admin Panel\n(Reportes, Catálogo, Kardex, Áreas)"]
    end

    subgraph Laravel_Core["Núcleo Laravel 13 (Servicios de Dominio & SOLID)"]
        AuthRBAC["Spatie Permission (Control de Roles)"]
        OrderActions["Domain Actions (Órdenes, Items, Totales)"]
        PaymentStrategies["Payment Strategy Registry (Cash, Card, Digital)"]
        KardexEngine["Kardex Engine (CPP & Recetas BOM)"]
        PrinterDrivers["Printer Driver Contract (EscPos, Fiscal, PDF)"]
        EventReverb["Eventos & WebSockets (Reverb Broadcaster)"]
    end

    subgraph DB["Persistencia"]
        MySQL_Postgres[(Base de Datos Relacional)]
    end

    POS -->|Wayfinder Typed Actions| OrderActions
    POS -->|Facturación & Arqueo| PaymentStrategies
    OrderActions -->|Disparo de Tickets| EventReverb
    OrderActions -->|Deducción de Inventario| KardexEngine
    PaymentStrategies -->|Emisión Fiscal| PrinterDrivers
    EventReverb -->|Push Realtime| KDS_Cocina
    EventReverb -->|Push Realtime| KDS_Barra
    FILAMENT -->|Gestión Global & Estadísticas| Laravel_Core
    Laravel_Core --> DB
```

---

## 2. Stack Tecnológico y Herramientas

| Componente               | Tecnología                     | Versión                                   | Propósito                                               |
| :----------------------- | :----------------------------- | :---------------------------------------- | :------------------------------------------------------ |
| **Framework Backend**    | Laravel                        | 13.x                                      | Base del aplicativo, migraciones, jobs, Eloquent        |
| **Panel Administrativo** | Filament                       | 5.x                                       | CRUDs, tablas de alta densidad, gráficas y métricas     |
| **Control de Acceso**    | Spatie Laravel-Permission      | ^6.x                                      | RBAC jerárquico granular (roles y permisos)             |
| **Frontend Adapter**     | Inertia.js (Laravel & Vue)     | v3.x                                      | Arquitectura híbrida SPA sin API REST manual            |
| **Framework Frontend**   | Vue.js                         | 3.5+ (Composition API + `<script setup>`) | Reactividad para POS y KDS                              |
| **Estilos & UI**         | Tailwind CSS                   | v4.x                                      | Diseño responsive, modo oscuro y soporte táctil         |
| **Tipado Frontend**      | TypeScript & Laravel Wayfinder | Wayfinder 0.1+                            | Rutas y controladores de Laravel autogenerados en TS    |
| **Tiempo Real**          | Laravel Reverb / WebSockets    | v1.x                                      | Sincronización instantánea POS ↔ KDS                    |
| **Suite de Pruebas**     | Pest PHP                       | v5.x                                      | Pruebas unitarias y de integración de lógica de negocio |

---

## 3. Cumplimiento y Aplicación de Principios SOLID

Para garantizar un código limpio, mantenible, escalable y 100% testeable, el diseño arquitectónico prohíbe explícitamente los "Controladores Dios" (_Fat Controllers_) y los "Modelos Dios" (_Fat Models_). Toda la lógica de negocio se modela siguiendo los principios SOLID:

### 3.1. Single Responsibility Principle (SRP) - Responsabilidad Única

_Cada clase, servicio o acción debe tener una sola razón para cambiar._

- **Desacoplamiento de Flujos:** En lugar de un `OrderController` que valide, cree la orden, despache a cocina, facture, deduzca inventario y mande WebSockets, cada paso es una **Domain Action** aislada y autocontenida:
    - `CreateOrderAction`: Valida el estado de la mesa y crea la cabecera de la orden.
    - `AddOrderItemAction`: Agrega un producto a la comanda con sus modificadores.
    - `DispatchOrderToKdsAction`: Filtra los ítems por estación y dispara los eventos a cocina y barra.
    - `CalculateOrderTotalsAction`: Calcula subtotales, impuestos (IVA/IGV), descuentos y propinas sugeridas.
    - `ProcessPaymentAction`: Procesa el pago a través de la estrategia seleccionada y genera el comprobante.
    - `DeductInventoryForOrderAction`: Lee el BOM/receta y descuenta los ingredientes en el Kardex.
    - `CloseCashShiftAction`: Realiza el balance de caja y calcula la diferencia entre lo esperado y lo real.
- **Modelos Delgados (Lean Models):** Los modelos Eloquent (`Order`, `Product`, `DiningTable`) se limitan a definir relaciones, casts, scopes y atributos derivados sin efectos secundarios (side-effects) en base de datos externa o servicios.

### 3.2. Open/Closed Principle (OCP) - Abierto/Cerrado

_Las entidades de software deben estar abiertas a la extensión, pero cerradas a la modificación._

- **Estrategia de Pagos (`Strategy Pattern`):**
    - Se define la interfaz `PaymentGatewayStrategyInterface`.
    - Implementaciones concretas: `CashPaymentStrategy`, `CreditCardPaymentStrategy`, `DebitCardPaymentStrategy`, `TransferPaymentStrategy`, `DigitalWalletPaymentStrategy`.
    - Para incorporar un nuevo método de pago (ej. Stripe, MercadoPago, Cripto), se crea una nueva clase que implementa la interfaz y se registra en `PaymentGatewayRegistry`, **sin alterar ni una sola línea del código de facturación existente**.
- **Gestión de Movimientos de Kardex:**
    - Interfaz `KardexMovementHandlerInterface`.
    - Estrategias concretas: `PurchaseMovementHandler`, `SaleConsumptionHandler`, `ProductionWasteHandler`, `InventoryWasteHandler`, `PhysicalAdjustmentHandler`.
    - Nuevos tipos de movimientos (ej. `TransferBetweenBranchesHandler`) se agregan sin modificar el despachador de Kardex.
- **Drivers de Impresión y Facturación Fiscal:**
    - Interfaz `FiscalPrinterDriverInterface`.
    - Drivers: `EscPosThermalDriver`, `FiscalMemoryDriver`, `PdfReceiptDriver`, `DummyPrinterDriver` (para tests).

### 3.3. Liskov Substitution Principle (LSP) - Sustitución de Liskov

_Las subclases o implementaciones de una interfaz deben ser sustituibles por sus tipos base sin alterar la corrección del programa._

- **Polimorfismo en Elementos de Inventario:**
    - El sistema maneja Materias Primas (`RawMaterial`) y Productos Simples (`Product` de tipo simple).
    - Ambos implementan el contrato `StockableInterface`:
        ```php
        interface StockableInterface {
            public function getCurrentStock(): float;
            public function getUnitOfMeasure(): string;
            public function getAverageCost(): float;
            public function updateStock(float $quantity, float $newAverageCost): void;
        }
        ```
    - El motor de Kardex (`KardexService`) interactúa exclusivamente con `StockableInterface`. Puede recibir una `RawMaterial` o un `Product` indistintamente sin necesidad de comprobaciones `instanceof` ni bifurcaciones condicionales que rompan la ejecución.
- **Polimorfismo en Elementos Vendibles:**
    - `Product` simple y `Product` compuesto implementan `SellableInterface`, garantizando que el POS pueda consultar precio, SKU, nombre y estación de destino de manera consistente.

### 3.4. Interface Segregation Principle (ISP) - Segregación de Interfaces

_Los clientes no deben ser obligados a depender de interfaces que no utilizan._

- En lugar de una interfaz monstruosa `ItemInterface` compartida por materias primas y productos terminados, se segregan interfaces de rol (_Role Interfaces_) específicas:
    - `StockableInterface`: Métodos de existencia física, unidad de medida y costo.
    - `CostableInterface`: Métodos para cálculo de costo promedio ponderado.
    - `SellableInterface`: Métodos de precio de venta, impuestos aplicables y código de barra/SKU.
    - `CookableInterface`: Métodos de estación de preparación (`station`), tiempo estimado y notas de cocina.
    - `RecipeAwareInterface`: Métodos para consultar el árbol de ingredientes (BOM) y calcular stock teórico.
- **Ejemplo Práctico:** Una `RawMaterial` implementa `StockableInterface` y `CostableInterface`, pero **no** implementa `SellableInterface` ni `CookableInterface`, eliminando métodos vacíos o excepciones forzadas (`throw new NotSupportedException()`).

### 3.5. Dependency Inversion Principle (DIP) - Inversión de Dependencias

_Los módulos de alto nivel no deben depender de módulos de bajo nivel; ambos deben depender de abstracciones (interfaces)._

- Los servicios centrales de negocio (`OrderService`, `BillingService`, `KdsService`, `KardexService`) **nunca instancian directamente drivers de hardware, pasarelas de pago ni repositorios concretos**.
- **Inyección vía Service Container:**
    - `BillingService` recibe `PaymentGatewayRegistryInterface` y `FiscalPrinterDriverInterface`.
    - `KdsService` recibe `KdsBroadcasterInterface` (permitiendo alternar entre `ReverbBroadcaster`, `PusherBroadcaster` o `LogBroadcaster` para pruebas unitarias).
    - `KardexService` recibe `KardexRepositoryInterface`.
- Las vinculaciones (_bindings_) se configuran de forma limpia en proveedores de servicios dedicados (`app/Providers/DomainServiceProvider.php`).

---

## 4. Estructura de Directorios Orientada al Dominio y Contratos

Para reflejar los principios SOLID en el sistema de archivos, la aplicación se estructura bajo el siguiente estándar:

```
app/
├── Actions/                                # SRP: Acciones de dominio de propósito único
│   ├── Billing/
│   │   ├── ProcessPaymentAction.php
│   │   ├── GenerateInvoiceAction.php
│   │   └── PrintReceiptAction.php
│   ├── Inventory/
│   │   ├── RecordKardexMovementAction.php
│   │   ├── DeductInventoryForOrderAction.php
│   │   └── AdjustPhysicalStockAction.php
│   ├── Orders/
│   │   ├── CreateOrderAction.php
│   │   ├── AddOrderItemAction.php
│   │   ├── RemoveOrderItemAction.php
│   │   ├── DispatchOrderToKdsAction.php
│   │   └── CalculateOrderTotalsAction.php
│   └── Shifts/
│       ├── OpenCashShiftAction.php
│       └── CloseCashShiftAction.php
├── Contracts/                              # DIP & ISP: Contratos e interfaces segregadas
│   ├── Billing/
│   │   ├── PaymentGatewayStrategyInterface.php
│   │   └── FiscalPrinterDriverInterface.php
│   ├── Inventory/
│   │   ├── StockableInterface.php
│   │   ├── CostableInterface.php
│   │   ├── RecipeAwareInterface.php
│   │   ├── KardexMovementHandlerInterface.php
│   │   └── KardexRepositoryInterface.php
│   ├── Kds/
│   │   ├── KdsBroadcasterInterface.php
│   │   └── StationRouterInterface.php
│   └── Orders/
│       ├── SellableInterface.php
│       └── CookableInterface.php
├── Services/                               # Orquestación de alto nivel
│   ├── Billing/
│   │   ├── BillingService.php
│   │   ├── PaymentGatewayRegistry.php
│   │   └── Strategies/                     # OCP: Estrategias de pago
│   │       ├── CashPaymentStrategy.php
│   │       ├── CardPaymentStrategy.php
│   │       └── DigitalWalletPaymentStrategy.php
│   ├── Inventory/
│   │   ├── KardexService.php
│   │   ├── RecipeCostCalculator.php
│   │   └── Handlers/                       # OCP: Manejadores de movimientos
│   │       ├── PurchaseMovementHandler.php
│   │       ├── SaleConsumptionHandler.php
│   │       └── WasteMovementHandler.php
│   ├── Kds/
│   │   ├── KdsService.php
│   │   └── Broadcasters/
│   │       ├── ReverbKdsBroadcaster.php
│   │       └── NullKdsBroadcaster.php
│   └── Fiscal/
│       └── Drivers/
│           ├── EscPosThermalDriver.php
│           └── PdfReceiptDriver.php
├── Models/                                 # Lean Models (Relaciones, Casts, Scopes)
├── Filament/                               # Backoffice & BI (Filament 5)
├── Http/
│   ├── Controllers/                        # Delgados: invocan Actions y retornan Inertia
│   ├── Requests/                           # Validación estricta con FormRequests
│   └── Middleware/
└── Providers/
    └── DomainServiceProvider.php           # DIP: Enlace de interfaces con implementaciones
```

---

## 5. Matriz de Roles y Permisos (RBAC)

El sistema implementa 6 roles clave con separación estricta de responsabilidades usando `spatie/laravel-permission`:

### 5.1. Definición de Roles

1. **Administrador (`admin`):**
    - Acceso total e irrestricto al Panel Filament y a todos los módulos.
    - Gestión de usuarios, roles, configuraciones fiscales y del restaurante.
    - Auditorías completas y eliminación física de registros sensibles si procede.
2. **Encargado / Supervisor (`manager`):**
    - Todas las funciones de Cajero.
    - Autorización de cancelaciones, eliminaciones o modificaciones de ítems en comandas ya enviadas a cocina/barra.
    - Creación y edición de productos, recetas, precios y categorías.
    - Ajustes directos de inventario (ingreso por compras, mermas, descarte por vencimiento, inventario físico).
    - Acceso a reportes de ventas, costos, márgenes y cortes de turno.
3. **Cajero (`cashier`):**
    - Todas las funciones de Mesero.
    - Apertura, ingresos/egresos de efectivo, arqueo y cierre de caja (`shift`).
    - Generación de precuentas (tickets para entregar al comensal antes del pago).
    - Cobro de cuentas: pagos mixtos (efectivo, tarjetas, transferencias, vales), propinas y división de cuentas (split bill).
    - Emisión de facturas y boletas fiscales o notas de venta.
4. **Mesero (`waiter`):**
    - Vista gráfica de áreas y estado de mesas (Libre, Ocupada, Pidiendo Cuenta, Sucia).
    - Asignación de mesa y registro de clientes (datos básicos para fidelidad y factura).
    - Toma de comanda con modificadores (ej. "Término medio", "Sin cebolla", "Extra queso").
    - Consulta del estado de preparación de sus mesas y monto acumulado de la cuenta.
    - Envío de comandas a las estaciones de producción (Cocina / Barra).
5. **Cocinero (`cook`):**
    - Acceso exclusivo al **KDS Cocina**.
    - Visualización de órdenes de comida (platos fuertes, entradas, postres).
    - Cambio de estado de platillos: _En espera_ ➔ _En preparación_ ➔ _Listo para entrega_.
    - Alertas por retraso en preparación (SLA visual por colores).
6. **Bartender (`bartender`):**
    - Acceso exclusivo al **KDS Barra**.
    - Visualización de órdenes de bebidas, licores y coctelería.
    - Despacho y marcación de bebidas preparadas para retiro por mesero.

### 5.2. Matriz de Permisos Detallada

| Permiso (`permission`)   | Administrador | Encargado | Cajero | Mesero | Cocinero | Bartender |
| :----------------------- | :-----------: | :-------: | :----: | :----: | :------: | :-------: |
| `pos.view-tables`        |      ✅       |    ✅     |   ✅   |   ✅   |    ❌    |    ❌     |
| `pos.create-order`       |      ✅       |    ✅     |   ✅   |   ✅   |    ❌    |    ❌     |
| `pos.register-customer`  |      ✅       |    ✅     |   ✅   |   ✅   |    ❌    |    ❌     |
| `pos.view-order-total`   |      ✅       |    ✅     |   ✅   |   ✅   |    ❌    |    ❌     |
| `pos.print-prebill`      |      ✅       |    ✅     |   ✅   |   ❌   |    ❌    |    ❌     |
| `pos.charge-order`       |      ✅       |    ✅     |   ✅   |   ❌   |    ❌    |    ❌     |
| `pos.open-close-cash`    |      ✅       |    ✅     |   ✅   |   ❌   |    ❌    |    ❌     |
| `pos.modify-sent-order`  |      ✅       |    ✅     |   ❌   |   ❌   |    ❌    |    ❌     |
| `pos.void-order`         |      ✅       |    ✅     |   ❌   |   ❌   |    ❌    |    ❌     |
| `kds.view-kitchen`       |      ✅       |    ✅     |   ❌   |   ❌   |    ✅    |    ❌     |
| `kds.view-bar`           |      ✅       |    ✅     |   ❌   |   ❌   |    ❌    |    ✅     |
| `kds.update-status`      |      ✅       |    ✅     |   ❌   |   ❌   |    ✅    |    ✅     |
| `inventory.view-kardex`  |      ✅       |    ✅     |   ❌   |   ❌   |    ❌    |    ❌     |
| `inventory.adjust-stock` |      ✅       |    ✅     |   ❌   |   ❌   |    ❌    |    ❌     |
| `catalog.manage`         |      ✅       |    ✅     |   ❌   |   ❌   |    ❌    |    ❌     |
| `reports.view-stats`     |      ✅       |    ✅     |   ❌   |   ❌   |    ❌    |    ❌     |
| `settings.manage`        |      ✅       |    ❌     |   ❌   |   ❌   |    ❌    |    ❌     |

---

## 6. Diseño del Modelo de Datos (Base de Datos)

### 6.1. Estructura de Tablas y Relaciones

```mermaid
erDiagram
    AREAS ||--o{ DINING_TABLES : contains
    DINING_TABLES ||--o{ ORDERS : hosts
    CUSTOMERS ||--o{ ORDERS : requests
    USERS ||--o{ ORDERS : creates
    ORDERS ||--o{ ORDER_ITEMS : contains
    PRODUCTS ||--o{ ORDER_ITEMS : specifies
    CATEGORIES ||--o{ PRODUCTS : categorizes

    PRODUCTS ||--o{ RECIPES : "has BOM"
    RAW_MATERIALS ||--o{ RECIPES : "is ingredient of"

    ORDERS ||--o{ INVOICES : generates
    CASH_SHIFTS ||--o{ INVOICES : registers
    USERS ||--o{ CASH_SHIFTS : operates

    RAW_MATERIALS ||--o{ KARDEX_MOVEMENTS : registers
    PRODUCTS ||--o{ KARDEX_MOVEMENTS : registers
    USERS ||--o{ KARDEX_MOVEMENTS : authors
```

### 6.2. Especificación de Entidades

#### A. Áreas y Mesas

- **`areas`**: `id`, `name` (Terraza, Salón, Bar, etc.), `sort_order`, `is_active`, `timestamps`.
- **`dining_tables`**: `id`, `area_id` (FK), `identifier` (ej. "Mesa 1", "T-04"), `capacity` (int), `status` (`available`, `occupied`, `billed`, `dirty`, `reserved`), `position_x`, `position_y` (para renderizado del mapa visual), `timestamps`.

#### B. Catálogo, Recetas y Materias Primas

- **`categories`**: `id`, `name`, `station` (`kitchen`, `bar`, `none`), `icon`, `color`, `sort_order`, `timestamps`.
- **`products`**:
    - `id`, `category_id` (FK), `name`, `sku`, `price` (decimal 12,2), `cost` (decimal 12,2),
    - `inventory_type`: Enum (`raw_material`, `simple_product`, `compound_product`),
    - `station`: Enum (`kitchen`, `bar`),
    - `image_url`, `is_active`, `allow_notes`, `timestamps`.
- **`raw_materials`**:
    - `id`, `name`, `code`, `unit_of_measure` (kg, g, l, ml, pza),
    - `current_stock` (decimal 14,4), `minimum_stock` (decimal 14,4),
    - `average_cost` (decimal 14,4), `is_active`, `timestamps`.
- **`recipes` (Bill of Materials / BOM)**:
    - `id`, `product_id` (FK - Producto compuesto),
    - `ingredient_type` (Polimórfico: `raw_material` o `product`),
    - `ingredient_id` (FK),
    - `quantity` (decimal 14,4: cantidad exacta consumida por unidad de producto),
    - `yield_factor` (factor de merma o rendimiento, default 1.00),
    - `timestamps`.

#### C. Órdenes, Comandas y KDS

- **`orders`**:
    - `id`, `table_id` (FK nullable para pedidos 'para llevar'), `user_id` (Mesero que abrió),
    - `customer_id` (FK nullable), `code` (ej. `ORD-20261015-001`),
    - `type`: Enum (`dine_in`, `takeaway`, `delivery`),
    - `status`: Enum (`active`, `billed`, `paid`, `cancelled`),
    - `diners_count` (int), `subtotal`, `tax`, `discount`, `tip`, `total`,
    - `notes`, `opened_at`, `closed_at`, `timestamps`.
- **`order_items`**:
    - `id`, `order_id` (FK), `product_id` (FK), `quantity` (int),
    - `unit_price`, `subtotal`,
    - `modifiers` (JSON: notas de cocción, extras o exclusiones),
    - `station`: Enum (`kitchen`, `bar`),
    - `kds_status`: Enum (`pending`, `in_preparation`, `ready`, `delivered`, `cancelled`),
    - `sent_to_kds_at`, `started_at`, `ready_at`, `delivered_at`,
    - `created_at`, `updated_at`.

#### D. Facturación y Cortes de Caja

- **`cash_shifts` (Turnos de Caja)**:
    - `id`, `user_id` (Cajero), `initial_amount` (fondo de caja),
    - `expected_cash`, `actual_cash`, `difference`,
    - `status`: Enum (`open`, `closed`),
    - `opened_at`, `closed_at`, `notes`, `timestamps`.
- **`invoices`**:
    - `id`, `order_id` (FK), `cash_shift_id` (FK), `customer_id` (FK),
    - `invoice_number` (serie y correlativo),
    - `payment_method`: Enum (`cash`, `credit_card`, `debit_card`, `transfer`, `split`),
    - `payment_breakdown` (JSON para pagos combinados),
    - `subtotal`, `tax`, `total`, `received_amount`, `change_amount`,
    - `fiscal_data` (JSON para RIF/RFC/NIF), `timestamps`.

#### E. Inventario y Movimientos Kardex

- **`kardex_movements`**:
    - `id`,
    - `item_type`: String (`raw_material` o `product`),
    - `item_id`: UnsignedBigInteger,
    - `movement_type`: Enum:
        - `purchase` (Entrada por compra a proveedor),
        - `sale_deduction` (Salida automática por consumo de orden/receta),
        - `production_waste` (Salida por merma en preparación),
        - `inventory_waste` (Salida por descarte/vencimiento/daño),
        - `positive_adjustment` (Ajuste manual positivo en conteo físico),
        - `negative_adjustment` (Ajuste manual negativo en conteo físico),
        - `initial_stock` (Carga inicial).
    - `quantity`: Decimal (14,4),
    - `unit_cost`: Decimal (14,4),
    - `total_cost`: Decimal (14,4),
    - `stock_before`: Decimal (14,4),
    - `stock_after`: Decimal (14,4),
    - `reference_type`: String nullable (`orders`, `invoices`, `adjustments`),
    - `reference_id`: UnsignedBigInteger nullable,
    - `user_id`: FK (quien originó o autorizó el movimiento),
    - `notes`: Text nullable,
    - `created_at`, `updated_at`.

---

## 7. Motor de Inventarios y Principio Kardex

### 7.1. Categorización de Elementos de Inventario

El sistema maneja 3 tipos de elementos con dinámicas diferenciadas:

1. **Materia Prima (`raw_material`):**
    - Insumos básicos que no se venden de forma aislada (ej. Carne molida, Pan de hamburguesa, Queso cheddar, Jitomate, Licor de Ron, Menta fresca, Jarabe).
    - Registra compras, existencias en almacén central o subalmacenes (cocina/barra), unidad de medida y costo de adquisición.
2. **Producto Directo (`simple_product`):**
    - Ítem listo para la venta que no requiere receta (ej. Refresco de lata, Cerveza embotellada, Postre industrializado).
    - Tiene stock directo, costo de compra y precio de venta.
3. **Producto Compuesto (`compound_product`):**
    - Platillos o cócteles elaborados (ej. "Hamburguesa Especial", "Cóctel Mojito", "Corte Ribeye").
    - **No posee stock estático propio:** Su existencia teórica disponible en el menú depende dinámicamente de la disponibilidad de todos sus ingredientes en la tabla `recipes`:
      $$\text{Stock Teórico} = \min_{i \in \text{Ingredientes}} \left\lfloor \frac{\text{Stock Disponible}_i}{\text{Cantidad Requerida}_i} \right\rfloor$$
    - Permite advertir al mesero en el POS cuando un ingrediente crítico está agotado ("8 hamburguesas disponibles" o "Agotado").

### 7.2. Método de Valoración y Kardex Continuo

Se implementa el método de **Costo Promedio Ponderado (CPP)**, ampliamente aceptado en la industria gastronómica por la volatilidad en precios de insumos perecederos:

$$\text{Nuevo Costo Promedio} = \frac{(\text{Stock Anterior} \times \text{Costo Promedio Anterior}) + (\text{Cantidad Comprada} \times \text{Precio de Compra})}{\text{Stock Anterior} + \text{Cantidad Comprada}}$$

- **Inmutabilidad:** Todo registro en `kardex_movements` es estrictamente append-only. No se permiten `UPDATE` o `DELETE` directos; cualquier rectificación se asienta como un nuevo movimiento de ajuste referenciando al usuario autorizador.
- **Deducción Automática Desacoplada (SRP):**
    - Cuando una comanda se entrega o liquida, la acción `DeductInventoryForOrderAction` ejecuta un job en background (`DeductOrderInventoryJob`).
    - La acción orquesta el consumo mediante `KardexMovementHandlerInterface` para evitar mezclar lógica de deducción de recetas con el ciclo de vida de la transacción de pago en el POS.

---

## 8. Módulo POS (Point of Sale) - Frontend Inertia/Vue

El módulo POS está optimizado para dispositivos táctiles (tablets de meseros o terminales fijas de caja):

### 8.1. Flujo de Trabajo del Mesero y Cajero

1. **Selección de Área y Mesa:**
    - Mapa visual en cuadrícula interactiva.
    - Colores según estado: Verde (Libre), Naranja (Ocupada con orden activa), Azul (Precuenta emitida), Gris (Sucia/En limpieza).
2. **Apertura de Orden y Comensales:**
    - Asignación de número de comensales y selección/búsqueda de cliente existente o registro rápido en modal (Nombre, Teléfono, Identificación fiscal).
3. **Catálogo Táctil Rápido:**
    - Pestañas de categorías con iconos.
    - Buscador predictivo con debounce y atajos de teclado.
    - Tarjetas de producto con precio, indicador de stock teóricamente disponible y botón de modificadores.
4. **Modificadores y Comentarios de Cocina:**
    - Modales rápidos para especificar términos de cocción, adiciones o exclusiones alérgenas.
5. **Envío de Comanda:**
    - Botón de un solo toque "Enviar a Producción". Separa los ítems y notifica automáticamente al KDS de Cocina y al KDS de Barra vía eventos en tiempo real.
6. **Precuenta (Cajero):**
    - Impresión o visualización del ticket preliminar desglosado con cálculo automático de impuestos y sugerencia de propinas (10%, 15%, 20%).
7. **Cobro y Facturación (Cajero):**
    - Modal de cobro con cálculo de cambio en tiempo real.
    - Soporte para pagos divididos entre comensales por monto igualitario o por ítems seleccionados.

### 8.2. Componentes Clave en Vue 3

- `resources/js/pages/Pos/Index.vue`: Orquestador principal del POS.
- `resources/js/pages/Pos/Components/TableLayoutGrid.vue`: Mapa dinámico de mesas y áreas.
- `resources/js/pages/Pos/Components/OrderPad.vue`: Detalle de la comanda activa, subtotales, botones de acción.
- `resources/js/pages/Pos/Components/ProductCatalog.vue`: Parrilla de productos filtrables.
- `resources/js/pages/Pos/Components/ProductModifierModal.vue`: Selector de variantes y notas de preparación.
- `resources/js/pages/Pos/Components/PaymentModal.vue`: Terminal de pago multimétodo y división de cuenta.
- `resources/js/pages/Pos/Components/CustomerFormModal.vue`: Registro express de clientes.

---

## 9. Módulo KDS (Kitchen Display System) - Cocina y Barra

El KDS elimina las comandas de papel y moderniza la comunicación en las áreas de despacho:

### 9.1. Separación de Estaciones

- **Estación Cocina (`/kds/kitchen`):** Filtra y renderiza únicamente ítems cuya categoría pertenezca a la estación de cocina (entradas, pastas, carnes, guarniciones, etc.).
- **Estación Barra (`/kds/bar`):** Filtra y renderiza órdenes de bebidas preparadas, coctelería, cervezas y cafés.

### 9.2. Características Operativas del KDS

- **Tickets Dinámicos:** Cada comanda entrante se presenta como una tarjeta que contiene:
    - Número de mesa y nombre del mesero.
    - Hora de ingreso y temporizador en tiempo real (cronómetro).
    - Identificación por color según tiempo transcurrido (SLA):
        - 🟢 Normal: < 10 minutos.
        - 🟡 Atención: 10 a 20 minutos.
        - 🔴 Demora crítica: > 20 minutos.
    - Lista de platillos/bebidas con sus cantidades y notas de preparación destacadas en negrita y color ámbar.
- **Acciones Táctiles ("Bumping"):**
    - Toque en un ítem individual para marcarlo "En preparación" o "Listo".
    - Botón de tarjeta completa "Despachar Ticket".
- **Feedback Visual y Sonoro:**
    - Tono audible (chime) configurable al ingresar una nueva orden.
    - Sincronización instantánea mediante canal WebSocket privado de Reverb (`orders.{station}`).
- **Historial de Despacho (Recall):**
    - Posibilidad de recuperar tickets despachados recientemente en caso de error involuntario.

---

## 10. Panel de Administración y Estadísticas (Filament 5)

El panel administrativo Filament 5 centraliza la configuración del negocio y las decisiones estratégicas:

### 10.1. Gestión de Recursos

- **Gestión de Restaurante:** Configuración de razón social, logo, impuestos (IVA/IGV), propinas sugeridas, pie de página de tickets.
- **Distribución Física:** CRUD de Áreas y distribución de Mesas (capacidad, nombre).
- **Gestión de Personal & Permisos:** Usuarios, roles Spatie y asignación de credenciales (códigos PIN para inicio de sesión en POS).
- **Catálogo de Productos y Recetas:**
    - Resource de Productos con RelationManager para Recetas (`recipes`). Permite definir los gramos/mililitros de cada ingrediente necesario para elaborar un platillo.
    - Resource de Materias Primas con alertas de stock mínimo.
- **Inventario & Kardex:**
    - Tabla de movimientos Kardex con filtros por fecha, tipo de movimiento, insumo y usuario.
    - Acciones de cabecera: "Registrar Compra / Entrada", "Ajuste de Inventario / Merma".

### 10.2. Estadísticas y Reportes con Lapsos de Tiempo Arbitrarios

El panel incorpora una página especializada de **Dashboard Analítico** equipada con filtros temporales universales:

- **Presets Rápidos:**
    - _Hoy_, _Ayer_, _Esta Semana_, _Semana Anterior_, _Este Mes_, _Mes Anterior_.
- **Rango Arbitrario:**
    - Selector de fechas con `DatePicker` (Desde `YYYY-MM-DD` - Hasta `YYYY-MM-DD`).

#### Widgets y Métricas Disponibles:

1. **KPIs Financieros:**
    - Ventas Totales Brutas y Netas.
    - Ticket Promedio por Mesa y por Comensal.
    - Margen de Ganancia Estimado (Ventas vs Costo Teórico de Recetas consumidas).
2. **Gráficas de Evolución Temporal:**
    - Gráfico de línea/área de ventas por hora (detección de horas pico para planificación de turnos).
    - Ventas comparativas día a día.
3. **Rendimiento de Catálogo (Pareto 80/20):**
    - Top 10 productos más vendidos (volumen e ingresos).
    - Productos de menor rotación ("huesos") para promociones.
4. **Analítica de Sala:**
    - Ventas y ocupación desglosada por Área (Terraza vs Salón vs Barra).
    - Tiempo promedio de permanencia por mesa.
5. **Reportes de Inventario & Merma:**
    - Costo total de mermas registradas en el período.
    - Valoración total del inventario actual en bodega.

---

## 11. Estrategia de Pruebas y Calidad (Pest 5)

Gracias al cumplimiento de los principios SOLID y la inversión de dependencias (DIP), cada componente puede probarse de forma aislada sin requerir bases de datos lentas ni hardware físico:

```mermaid
graph TD
    Test_Auth["Pruebas de Autorización & Roles\n(Policies, Spatie Gates, Filament Shield)"]
    Test_Kardex["Pruebas de Motor Kardex & Recetas\n(Cálculo CPP, Deducción de Insumos, Mermas)"]
    Test_Orders["Pruebas de Ciclo de Comandas & POS\n(Apertura, Modificadores, Precuenta, Cobro)"]
    Test_Cash["Pruebas de Arqueo y Cortes de Caja\n(Fondo inicial, Diferencias, Cuadres)"]
    Test_SOLID["Pruebas de Estrategias y Contratos\n(Payment Strategies, Broadcasters, Mocks)"]

    Test_Auth --> PestRunner["Ejecución Pest: vendor/bin/pest"]
    Test_Kardex --> PestRunner
    Test_Orders --> PestRunner
    Test_Cash --> PestRunner
    Test_SOLID --> PestRunner
```

### Casos de Prueba Esenciales:

1. **`Feature/InventoryKardexTest.php`:**
    - Verificar que al vender un producto simple, el stock disminuye y se genera el asiento Kardex exacto.
    - Verificar que al vender un producto compuesto, se descuentan las cantidades proporcionales de cada ingrediente según la receta.
    - Verificar que los ajustes negativos generen asientos Kardex con el costo promedio ponderado vigente.
2. **`Feature/OrderWorkflowTest.php`:**
    - Creación de comanda asociada a mesa y verificación del cambio de estado de la mesa a `occupied`.
    - Transición de estados de ítems hacia KDS y bloqueo de modificación tras envío si no es supervisor.
    - Liquidación de orden con pagos divididos y liberación automática de la mesa a `available` o `dirty`.
3. **`Feature/CashShiftTest.php`:**
    - Apertura de turno con fondo inicial.
    - Registro de transacciones y cálculo de diferencia de efectivo en el cierre.
4. **`Unit/PaymentStrategyTest.php`:**
    - Prueba unitaria de las diferentes estrategias de pago (`CashPaymentStrategy`, `CardPaymentStrategy`) verificando el cumplimiento de `PaymentGatewayStrategyInterface` y el manejo de cambios de efectivo.
5. **`Unit/RecipeCostCalculationTest.php`:**
    - Cálculo del costo unitario teórico de un platillo a partir de los costos promedio ponderados de sus materias primas.

---

## 12. Roadmap de Implementación por Fases

A continuación se detalla el cronograma de ejecución paso a paso para la construcción del sistema, incorporando la arquitectura SOLID desde la fase inicial:

### 🚀 Fase 1: Infraestructura Base, Seguridad, Roles y Contratos Fundacionales

- [ ] Instalar dependencias backend vía Composer:
    - `filament/filament` (^4.x / ^5.x para Laravel 13).
    - `spatie/laravel-permission`.
- [ ] Publicar migraciones y configuraciones de Spatie Permission y Filament.
- [ ] Crear migraciones de base para:
    - Tablas extendidas de `users` (campo `pin_code`, `is_active`).
    - Roles y Permisos iniciales (Seeder con Administrador, Encargado, Cajero, Mesero, Cocinero, Bartender).
- [ ] Configurar el Panel Filament (`AdminPanelProvider`) y autenticación de usuarios.
- [ ] Definir los Contratos e Interfaces iniciales del dominio en `app/Contracts/`:
    - `StockableInterface`, `CostableInterface`, `SellableInterface`, `PaymentGatewayStrategyInterface`.
- [ ] Registrar `DomainServiceProvider` para la inyección de dependencias (DIP).

### 🏢 Fase 2: Configuración Espacial (Áreas y Mesas)

- [ ] Migraciones de `areas` y `dining_tables`.
- [ ] Modelos Eloquent con relaciones limpias (`Area hasMany DiningTable`).
- [ ] Filament Resources para la administración de Áreas y Mesas (con asignación de capacidades).
- [ ] Endpoints y Acciones de Wayfinder para consultar el plano de mesas en el POS.

### 📦 Fase 3: Catálogo, Materias Primas, Recetas e Inventario Kardex (SOLID)

- [ ] Migraciones para:
    - `categories` (con asignación de estación: cocina/barra).
    - `products` (con discriminación de tipo: simple, compuesto, materia prima).
    - `raw_materials` (insumos, unidades de medida y stock).
    - `recipes` (tabla pivote de ingredientes y cantidades por platillo).
    - `kardex_movements` (registro inmutable de entradas, salidas y ajustes).
- [ ] Implementar `StockableInterface` en `RawMaterial` y `Product` (LSP & ISP).
- [ ] Implementar `SellableInterface` y `RecipeAwareInterface` en `Product` (ISP).
- [ ] Implementar el motor Kardex con handlers OCP (`KardexMovementHandlerInterface`):
    - `PurchaseMovementHandler`, `SaleConsumptionHandler`, `WasteMovementHandler`.
- [ ] Domain Action `RecordKardexMovementAction` y `DeductInventoryForOrderAction` (SRP).
- [ ] Filament Resources:
    - Catálogo de Productos con RelationManager para Recetas (`RecipeRelationManager`).
    - Catálogo de Materias Primas con alerta de umbral de stock mínimo.
    - Módulo de Movimientos Kardex con formulario para ajustes de merma o inventario físico.

### 🧾 Fase 4: Órdenes, Comandas, Pagos y Facturación (SOLID)

- [ ] Migraciones para:
    - `orders` y `order_items`.
    - `cash_shifts` (apertura y cierre de caja).
    - `invoices` (comprobantes de pago y métodos de pago).
- [ ] Domain Actions de Órdenes (SRP):
    - `CreateOrderAction`, `AddOrderItemAction`, `DispatchOrderToKdsAction`, `CalculateOrderTotalsAction`.
- [ ] Registro de Estrategias de Pago (OCP & DIP):
    - `PaymentGatewayRegistry` y estrategias (`CashPaymentStrategy`, `CardPaymentStrategy`).
    - `ProcessPaymentAction` y `CloseCashShiftAction`.
- [ ] `FiscalPrinterDriverInterface` con driver térmico y generador de tickets en PDF.

### 📱 Fase 5: Desarrollo del POS (Vue 3 + Inertia + Tailwind v4)

- [ ] Configuración del Layout del POS (`resources/js/layouts/PosLayout.vue`).
- [ ] Implementación de la vista interactiva de áreas y mesas con indicadores en tiempo real de ocupación y saldo.
- [ ] Implementación del catálogo táctil de platillos con buscador y filtros de categorías.
- [ ] Modal de selección de modificadores y notas de cocina.
- [ ] Pad de comanda activa con llamada a `AddOrderItemAction` y `DispatchOrderToKdsAction` vía Wayfinder.
- [ ] Modal de cobro multimétodo, división de cuentas y emisión de precuenta.

### 🍳 Fase 6: Desarrollo del KDS (Pantallas de Producción en Tiempo Real)

- [ ] Layout KDS con pantalla completa, modo oscuro y alto contraste para ambientes de cocina y barra.
- [ ] Vistas especializadas:
    - `/kds/kitchen` (KDS Cocina).
    - `/kds/bar` (KDS Barra).
- [ ] Componente de tarjeta de ticket con cronómetro de alerta visual (verde, amarillo, rojo).
- [ ] Lógica de avance de estados (pendiente ➔ en preparación ➔ listo) con soporte táctil.
- [ ] Configuración de `KdsBroadcasterInterface` con implementación `ReverbKdsBroadcaster` para actualización instantánea vía WebSockets.

### 📊 Fase 7: Filament Admin Dashboard y Analítica Arbitraria

- [ ] Creación de Widgets Filament para el Dashboard:
    - `StatsOverviewWidget` (Ventas, Ticket Promedio, Comensales, Márgenes).
    - `SalesChartWidget` (Ventas por hora y por día).
    - `TopProductsTableWidget` (Platillos más vendidos vs menos vendidos).
    - `CategorySalesChartWidget` (Distribución de ingresos por categoría).
- [ ] Formulario de filtrado global en el Dashboard:
    - Botones de selección rápida: Hoy, Ayer, Semana, Mes.
    - Selector de rango de fechas arbitrario (`from_date`, `to_date`).
- [ ] Reportes imprimibles y exportables en PDF y Excel para auditorías de inventario y cierres de caja.

### 🧪 Fase 8: Pruebas, Optimización y Despliegue

- [ ] Cobertura con Pest PHP de los flujos críticos (Kardex, Órdenes, Pagos, Políticas de Autorización, Estrategias).
- [ ] Optimización de consultas Eloquent (eliminación de N+1 en recetas y comandas).
- [ ] Formateo con Laravel Pint (`vendor/bin/pint --format agent`).
- [ ] Verificación de tipado con Larastan / PHPStan (`npm run types:check` y `phpstan analyse`).
- [ ] Preparación para despliegue en producción.
