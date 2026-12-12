# Documento de Implementación: Sistema Integral de Restaurante (POS, KDS, Control de Inventario & Analytics)

Este documento detalla la arquitectura técnica, diseño de software, patrones implementados, estructura de base de datos, seguridad RBAC, control de inventarios y flujos operativos del sistema integral para restaurantes.

---

## 1. Arquitectura y Principios SOLID

El sistema fue concebido siguiendo estrictamente los principios de diseño de software orientado a objetos (**SOLID**), separando responsabilidades y asegurando extensibilidad y alta mantenibilidad.

### S - Principio de Responsabilidad Única (Single Responsibility Principle)

Cada servicio y acción de dominio tiene un propósito único y bien delimitado:

- **`app/Actions/Orders/`**:
    - `CreateOrderAction`: Inicialización de comandas (comedor, para llevar, delivery), vinculación con mesa y cambio reactivo del estado de la mesa a `occupied`.
    - `AddOrderItemAction`: Adición de platillos con modificadores específicos (notas de cocina), validación de ventana horaria (`isAvailableNow()`), aplicación de precio promocional dinámico (`getEffectivePrice()`) y recálculo de subtotales.
    - `CalculateOrderTotalsAction`: Cálculo aritmético centralizado de subtotales, tasa impositiva (IVA 16%), descuentos y total.
    - `DispatchOrderToKdsAction`: Despacho de comandas a estaciones KDS, estampando fecha/hora y actualizando estado a `in_preparation`.
- **`app/Actions/Billing/`**:
    - `ProcessPaymentAction`: Orquestación atómica del pago, validación estricta de datos fiscales del cliente (`customer_name`, `customer_identification`), validación de folio/referencia (`operation_id`) para métodos electrónicos, generación de factura (`Invoice`), deducción recursiva de inventario y liberación de mesa.
- **`app/Actions/Inventory/`**:
    - `DeductInventoryForOrderAction`: Análisis de explosión de materiales (BOM) con deducción recursiva directa de existencias (`updateStock`) para combos, materias primas y productos de venta directa.
    - `MassInventoryAdjustmentAction`: Toma física masiva de inventario para múltiples ítems en una única transacción atómica actualizando existencias directamente.
- **`app/Actions/Shifts/`**:
    - `OpenCashShiftAction`: Apertura de turno con fondo inicial en efectivo (`initial_amount`).
    - `RecordCashMovementAction`: Registro de entradas (`in`) y salidas (`out`) manuales de efectivo con justificación.
    - `CloseCashShiftAction`: Conciliación del arqueo físico contra el balance esperado dinámico y cálculo de diferencias (sobrante/faltante).
    - `GetShiftSummaryAction`: Consolidación del reporte de turno (Corte Z) con desglose por cada método de pago.

### O - Principio de Abierto/Cerrado (Open/Closed Principle)

- El sistema de cobros y pasarelas de pago se diseñó bajo el patrón **Strategy**:
    - Interfaz: `PaymentGatewayStrategyInterface` (`app/Contracts/Billing/PaymentGatewayStrategyInterface.php`).
    - Registro dinámico: `PaymentGatewayRegistry` (`app/Services/Billing/PaymentGatewayRegistry.php`).
    - Estrategias implementadas:
        - `CashPaymentStrategy`: Efectivo en moneda base (VES), cálculo de cambio.
        - `CashUsdPaymentStrategy`: Efectivo en USD con tasa de cambio registrada y cálculo de vuelto en VES o USD.
        - `CashEurPaymentStrategy`: Efectivo en EUR con tasa de cambio oficial.
        - `PagoMovilPaymentStrategy`: Pago interbancario en Bolívares con validación obligatoria de referencia.
        - `CasheaPaymentStrategy`: Financiamiento en cuotas con validación de código de transacción.
        - `BinancePayPaymentStrategy`: Criptomonedas / USDT con ID de orden Binance.
        - `CardPaymentStrategy`: Terminales de punto de venta y tarjeta bancaria con número de autorización.
        - `TransferPaymentStrategy`: Transferencias electrónicas con folio de confirmación.
        - `SplitPaymentStrategy`: Liquidación mediante múltiples métodos de pago combinados (`split`), orquestando la validación y ejecución de cada estrategia atómica registrada, verificando referencias bancarias individuales y asegurando el cuadre exacto con el total de la orden.
    - Nuevas pasarelas pueden incorporarse implementando `PaymentGatewayStrategyInterface` y registrándolas en `DomainServiceProvider` sin alterar la lógica de `ProcessPaymentAction`.

### L - Principio de Sustitución de Liskov (Liskov Substitution Principle)

- Contratos de dominio en `app/Contracts/Inventory/`:
    - `StockableInterface`: Implementado de forma transparente por `RawMaterial` y `Product`. Permite a cualquier servicio del sistema consultar o alterar existencias sin acoplarse al modelo concreto.
    - `CostableInterface`: Abstrae el costo promedio ponderado y costo de reposición.
    - `RecipeAwareInterface`: Implementado por productos compuestos para exponer sus ingredientes e insumos.

### I - Principio de Segregación de Interfaces (Interface Segregation Principle)

- Interfaces segregadas y de grano fino:
    - `SellableInterface`: Para elementos comercializables en órdenes y POS (precio, nombre, SKU, estación).
    - `StockableInterface`: Para elementos con control de inventario.
    - `RecipeAwareInterface`: Para elementos con listas de materiales (BOM).
    - `CostableInterface`: Para elementos sujetos a valuación contable.

### D - Principio de Inversión de Dependencias (Dependency Inversion Principle)

- Los controladores y acciones dependen de abstracciones (interfaces y servicios registrados en el Service Container de Laravel), inyectadas mediante inyección de dependencias en constructores y métodos.

---

## 2. Modelo de Datos y Esquema de Base de Datos

### Tablas Principales

1. **Seguridad y Usuarios (`users`, `roles`, `permissions`)**:
    - `users`: Añadidos campos `pin_code` (código numérico para desbloqueo y visualización de cuentas) y `is_active`.
    - Control de acceso basado en roles con Spatie: Administrador, Encargado, Cajero, Mesero, Cocinero, Bartender.
2. **Distribución del Restaurante (`areas`, `dining_tables`)**:
    - `areas`: Salón Principal, Terraza, Barra, VIP.
    - `dining_tables`: Capacidad comensales, posición en plano táctil interactivo (`position_x`, `position_y`) y estado (`available`, `occupied`, `billed`, `dirty`, `reserved`).
3. **Catálogo y Recetas (`categories`, `products`, `recipes`)**:
    - `products`:
        - `inventory_type`: `simple_product` o `compound_product`.
        - `promotional_price`, `promo_starts_at`, `promo_ends_at`: Precios especiales temporales.
        - `available_from`, `available_to`: Ventanas horarias de venta (desayunos, cenas, happy hour).
        - `station`: `kitchen` o `bar`.
    - `recipes`: Estructura polimórfica (`product_id`, `ingredient_type`, `ingredient_id`, `quantity`, `yield_factor`) que admite tanto `raw_material` como sub-productos `product` para combos y servicios.
4. **Inventario Continuo y Materias Primas (`raw_materials`, `products`)**:
    - `raw_materials`: Código, nombre, unidad de medida (`kg`, `lt`, `pza`, `oz`, `g`), stock mínimo, costo promedio ponderado (`average_cost`).
    - El módulo Kardex ha sido removido en su totalidad junto con la tabla `kardex_movements`; las existencias y costos se gestionan directamente en la tabla unificada `products` mediante `StockableInterface::updateStock`.
5. **Caja, Precuentas, Movimientos y Facturación (`cash_shifts`, `cash_movements`, `prebills`, `invoices`, `orders`, `order_items`, `exchange_rates`)**:
    - `prebills`: Registro y almacenamiento persistente de precuentas (`id`, `code`, `order_id`, `user_id`, `subtotal`, `tax`, `total`, `items_count`, `snapshot`), manteniendo el estado de la mesa (`occupied`) y la orden (`active`).
    - `cash_shifts`: Control de turnos con fondo inicial (`initial_amount`), efectivo esperado (`expected_cash`), efectivo real contado (`actual_cash`) y diferencia (`difference`).
    - `cash_movements`: Entradas (`in`) y salidas (`out`) manuales de dinero con usuario y motivo.
    - `invoices`: Factura con datos fiscales obligatorios (`customer_name`, `customer_identification`), método de pago, moneda (`currency`), tasa aplicada (`exchange_rate`), folio/referencia (`operation_id`), subtotal, impuestos, propinas y desglose.
    - `exchange_rates`: Registro de auditoría histórica con moneda, tasa cambiaria, fuente y fecha de obtención.

---

## 3. Módulos Operativos Desarrollados

### 3.1. Punto de Venta Táctil (POS)

- **Ruta:** `/pos`
- **Controlador:** `App\Http\Controllers\PosController`
- **Componente Vue:** `resources/js/pages/Pos/Index.vue`
- **Características:**
    - Selector táctil de áreas y plano interactivo de mesas con semáforo por estado.
    - Indicadores visuales parpadeantes sobre las mesas con pedidos en estado `ready` y alertas sonoras de campana para meseros.
    - **Entrega de Platillos en Sala:** Botones táctiles "✓ Entregar" individual y "✓ Entregar Todos" en la comanda para marcar los ítems como entregados (`delivered` con timestamp `delivered_at`), apagando las alertas del semáforo.
    - **Precuentas Persistentes sin Afectar Estados:** Emisión formal de precuenta con ID único y código correlativo (`PRE-YYYYMMDD-XXXXXX`), almacenada en la tabla `prebills` con snapshot de ítems, manteniendo la mesa en `occupied` y la orden en `active`.
    - **Búsqueda y Creación de Clientes al Abrir Mesa:** Buscador en vivo por nombre o cédula/RIF en el modal de apertura, con formulario desplegable para crear y registrar nuevos clientes al instante.
    - Solicitud de código PIN mediante teclado numérico táctil para visualizar cuentas detalladas.
    - Restricción de emisión de precuentas y facturación/cobro según permisos RBAC del usuario autenticado.
    - Tarjetas de producto con indicación visual de promociones activas (precio tachado e insignia de oferta) y disponibilidad horaria.
    - Modal de Caja integrado con apertura de turno, registro de entradas/salidas manuales, balance en vivo, arqueo de cierre con cálculo de descuadre y visor del Corte Z.
    - Visualización multi-moneda en tiempo real (VES como base, USD y EUR convertidos al instante).
    - Modal de cobro con soporte para 8 métodos de pago, captura obligatoria de datos fiscales y folio de referencia para pagos electrónicos.

### 3.2. Kitchen Display System (KDS)

- **Rutas:** `/kds/kitchen` y `/kds/bar`
- **Controlador:** `App\Http\Controllers\KdsController`
- **Componentes Vue:** `resources/js/pages/Kds/Kitchen.vue` y `resources/js/pages/Kds/Bar.vue`
- **Características:**
    - Tema oscuro de alto contraste y semáforo SLA por tiempo transcurrido (Verde, Amarillo, Rojo crítico).
    - Transición de estados por platillo (`Pendiente` -> `Preparando` -> `Listo`).
    - Botón **BUMP TICKET** para marcar lista toda la comanda de la estación.
    - Alerta sonora al recibir nuevas órdenes y actualización automática mediante `usePoll(4000)`.
    - Protección estricta por middleware `EnsureModuleAccess` (cocineros restringidos a cocina, bartenders restringidos a bar).

### 3.3. Autenticación y Seguridad (RBAC)

- **Ruta de Login:** `/login` (`resources/js/pages/Auth/Login.vue`)
- **Middleware:** `App\Http\Middleware\EnsureModuleAccess` (alias `'module'`)
- **Reglas de Segmentación:**
    - `waiter`: Exclusivo a `/pos`. Prohibido el acceso a `/kds/*`, `/cashier/*` y `/admin`. Bloqueado de emitir precuentas y cobrar órdenes.
    - `cook`: Exclusivo a `/kds/kitchen`. Prohibido el acceso a `/kds/bar`, `/pos`, `/cashier/*` y `/admin`.
    - `bartender`: Exclusivo a `/kds/bar`. Prohibido el acceso a `/kds/kitchen`, `/pos`, `/cashier/*` y `/admin`.
    - `cashier`: Acceso a `/pos`, módulo de caja `/cashier/shift/*`, emisión de precuentas y cobro.
    - `manager` y `admin`: Acceso integral a todas las estaciones y al panel Filament `/admin`.

### 3.4. Motor Multi-moneda y Sincronización Automática

- **Moneda Base:** `VES` (Bolívares).
- **Monedas Secundarias:** `USD` ($) y `EUR` (€).
- **Servicio:** `App\Services\Currency\ExchangeRateService`
- **Comando Programado:** `php artisan currency:sync-rates`
    - Ejecución cada 6 horas (`everySixHours()` en `routes/console.php`).
    - Obtención de tasas oficiales de cambio con oráculo de contingencia local.
    - Registro de auditoría en la tabla `exchange_rates` y gestión visual en Filament.

### 3.5. Combos, Venta Directa y Recetas Recursivas

- **Venta Directa de Productos:** Los productos con inventario simple (`simple_product`) o materias primas descuentan existencias directamente de su propio registro sin requerir receta BOM ni campos adicionales de enlace (`raw_material_id` eliminado).
- **Recetas Recursivas en Cascada:**
    - `DeductInventoryForOrderAction::deductItem` resuelve de manera recursiva la explosión de materiales para combos compuestos por otros platillos o bebidas.
    - `RecipeCostCalculator::calculateUnitCost` suma recursivamente los costos unitarios de sub-productos e insumos.
    - `calculateTheoreticalAvailableStock` calcula las raciones máximas posibles identificando el insumo más restrictivo de toda la cadena de preparación.

### 3.6. Rentabilidad y Cálculo de Ganancias

- En `RecipeCostCalculator`:
    - **Ganancia Bruta:** $\text{Precio de Venta} - \text{Costo Unitario (CPP)}$.
    - **Margen Porcentual (%):** $\frac{\text{Precio} - \text{Costo}}{\text{Precio}} \times 100$.
- Visualización en la tabla de productos de Filament (`ProductsTable`) con insignias por color:
    - 🟢 Verde: Margen $\ge 60\%$
    - 🟡 Amarillo: Margen entre $30\%$ y $59.9\%$
    - 🔴 Rojo: Margen $< 30\%$

### 3.7. Ajustes Masivos de Inventario

- **Acción:** `App\Actions\Inventory\MassInventoryAdjustmentAction`
- **Comportamiento:**
    - Ejecución atómica (`DB::transaction`).
    - Si el conteo físico discrepa con el stock registrado, se actualiza directamente el stock llamando a `updateStock($delta, $item->getAverageCost())`.
    - El stock actual se sincroniza con el conteo físico verificado.

### 3.8. Panel Administrativo Filament 5 Localizado al Español

- Configuración en `config/app.php` con locale `es` y faker locale `es_VE`.
- Todos los recursos, tablas, esquemas de formularios, menús de navegación, filtros y widgets analíticos del Dashboard traducidos al español.

---

## 4. Pruebas Automatizadas y Verificación

La suite de pruebas fue construida con **Pest** y cubre exhaustivamente todos los módulos:

1. `tests/Feature/AuthenticationAndRbacTest.php`: Redirecciones de invitados a login, segmentación estricta de estaciones (mesero, cocinero, bartender, cajero, admin), restricciones de cobro y validación por PIN.
2. `tests/Feature/CashManagementTest.php`: Ciclo completo de turnos de caja, entradas y salidas manuales, balance dinámico esperado, arqueo físico con cálculo de descuadre y generación del reporte Corte Z.
3. `tests/Feature/CombosAndNestedRecipesTest.php`: Venta directa de materias primas como productos sin receta, combos de productos y materias primas, deducción recursiva directa de existencias, cálculo recursivo de costo unitario y stock teórico cuello de botella.
4. `tests/Feature/MassInventoryAdjustmentTest.php`: Tomas físicas masivas de inventario, cálculo de mermas y sobrantes, y actualización atómica directa de existencias.
5. `tests/Feature/MultiCurrencyAndRatesTest.php`: Servicio de tasas de cambio, conversiones bidireccionales, comando de sincronización de tasas, y pagos con USD y Pago Móvil.
6. `tests/Feature/PromotionsAndTimeWindowTest.php`: Aplicación de precios promocionales vigentes y bloqueo automático de pedidos fuera de la ventana horaria configurada.
7. `tests/Feature/OrdersAndBillingTest.php`: Creación de órdenes, despacho a KDS, recálculo de subtotales e impuestos, y liquidación con datos fiscales.
8. `tests/Feature/PosAndKdsTest.php`: Operaciones de meseros en POS, despacho a cocina/bar, transiciones de estado y bump de tickets en KDS.
9. `tests/Feature/RolesAndPermissionsTest.php`: Matriz de roles y permisos Spatie.
10. `tests/Feature/AreasAndTablesTest.php`: Distribución física y ciclo de vida de mesas.
11. `tests/Feature/CatalogAndInventoryTest.php`: Valuación de inventario bajo Costo Promedio Ponderado (CPP), recetas compuestas y deducción directa de existencias.
12. `tests/Feature/AnalyticsDashboardTest.php`: Cálculo de métricas analíticas del dashboard administrativo.
13. `tests/Feature/PrebillsDeliveriesAndCustomersTest.php`: Almacenamiento persistente de precuentas con ID, retención del estado activo de mesa y orden, entrega táctil de platillos en POS, búsqueda/creación reactiva de clientes y renderizado de paneles de órdenes y precuentas en Filament.
14. `tests/Feature/ProductStockManagementTest.php`: Control RBAC de actualización de existencias en Filament para Administrador y Encargado, y configuración de impresión PDF.
15. `tests/Feature/InvoicesFilamentTest.php`: Visualización completa de comprobantes fiscales en Filament (`/admin/invoices`), verificación de columnas de tabla, acción de impresión de PDF, renderizado de detalles fiscales con desglose de ítems y pagos mixtos, y cumplimiento estricto de inmutabilidad (prohibición de creación, edición y borrado).

---

## 12. Unificación de Catálogo, Restricción de Existencias, Auditoría de Órdenes y PIN POS

### 12.1. Unificación de Productos y Materias Primas (`Product`)

- **Migración Consolidada (`2026_10_16_010000_unify_products_and_raw_materials.php`)**:
    - Incorporadas columnas a `products`: `unit_of_measure` (string, default 'pza'), `minimum_stock` (decimal 14, 4), `average_cost` (decimal 14, 4) y `code` (string indexado).
    - Migración y sincronización automática de registros de materias primas históricas a la tabla unificada `products` con `inventory_type = 'raw_material'`.
    - Actualización de llaves foráneas y mapeos polimórficos de `recipes`.
- **Modelo Unificado [`Product`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Product.php)**:
    - Implementa conjuntamente `CostableInterface`, `StockableInterface`, `RecipeAwareInterface` y `SellableInterface`.
    - Métodos `calculateWeightedAverageCost`, `getAverageCost`, `getCost`, `getUnitOfMeasure` y `getCurrentStock` soportan homogéneamente insumos directos, productos de reventa y recetas BOM compuestas.
    - Sincronización automática de atributos `code` <-> `sku` y `average_cost` <-> `cost`.
- **Compatibilidad Transparente**:
    - [`RawMaterial`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/RawMaterial.php) extiende [`Product`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Product.php) con un scope global para `inventory_type = 'raw_material'`, permitiendo total retrocompatibilidad con controladores, servicios y pruebas preexistentes.
    - `RecipeCostCalculator` soporta nativamente recetas donde los insumos son instancias directas de `Product` de tipo `raw_material`.

### 12.2. Control de Existencias Directas por Rol Autorizado

- En [`ProductForm.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/Schemas/ProductForm.php) y [`RawMaterialForm.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/RawMaterials/Schemas/RawMaterialForm.php), el campo `current_stock` está protegido y restringido exclusivamente para usuarios con roles **Administrador (`admin`)** o **Encargado (`manager`)**.
- Los demás roles (como cajero, mesonero, cocinero) no pueden modificar existencias directamente. Las existencias se descuentan de forma automática y transparente con cada orden liquidada en el POS.

### 12.3. Panel y Tabla de Órdenes en Filament

- Implementación completa de [`OrdersTable.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Orders/Tables/OrdersTable.php):
    - Columnas: N° Comanda (`code`), Mesa (`diningTable.identifier`), Mesonero (`user.name`), Cliente (`customer.name`), Tipo de Servicio (Insignias 🍽️ Mesa, 🥡 Para Llevar, 🛵 Delivery), Estado (Insignias con colores para Abierta, Precuenta, Cobrada, Cancelada), Conteo de Ítems (`counts('items')`), Conteo de Precuentas (`counts('prebills')`), Total monetario (`total` en VES), Hora de Apertura y Cierre.
    - Filtros: Filtro por estado de comanda, filtro por tipo de servicio y filtro relacional por mesa.
- Implementación de [`OrderForm.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Orders/Schemas/OrderForm.php) con todos los selectores de relación, número de comensales, notas y campos auditados.

### 12.4. Recurso Administrativo de Precuentas en Filament

- Creación de [`PrebillResource`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Prebills/PrebillResource.php), [`PrebillsTable`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Prebills/Tables/PrebillsTable.php), [`PrebillForm`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Prebills/Schemas/PrebillForm.php), [`ListPrebills`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Prebills/Pages/ListPrebills.php) y [`ViewPrebill`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Prebills/Pages/ViewPrebill.php) bajo el grupo de navegación "Ventas & Operaciones".
- Permite la auditoría completa de todas las precuentas emitidas formalmente, sus códigos `PRE-YYYYMMDD-XXXXXX`, comanda asociada, total y usuario emisor.

### 12.5. Corrección Integral del Modal de PIN en POS

- Agregada etiqueta `<meta name="csrf-token" content="{{ csrf_token() }}">` en [`app.blade.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/resources/views/app.blade.php) para evitar rechazos HTTP 419 en llamadas AJAX.
- Implementadas funciones `appendPinDigit(num)` y `backspacePin()` en el script de [`Pos/Index.vue`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/resources/js/pages/Pos/Index.vue), con auto-envío al completar 4 dígitos.
- Soporte dual de token CSRF (`getCsrfToken()`) con fallback al header/cookie `XSRF-TOKEN`.
- En [`PosController::verifyPin`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Http/Controllers/PosController.php), autorización habilitada tanto para el PIN del mesonero activo como para cualquier PIN de usuario con rol Administrador o Encargado.

---

## 13. Flexibilidad Avanzada de Productos Compuestos y Gestión de Recetas en Filament

### 13.1. Composición Jerárquica Multiproducto (BOM Flexible)

- Un producto compuesto ([`Product::TYPE_COMPOUND`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Product.php)) puede componerse libremente de cualquier combinación de:
    1. **Otros Productos Compuestos (`compound_product`)**: Sub-recetas anidadas (ej. hamburguesas dentro de combos promocionales o menú degustación).
    2. **Productos Directos / Simples (`simple_product`)**: Mercancía con control directo de stock comercializada como parte del producto (ej. latas de gaseosa, cervezas, postres empaquetados).
    3. **Materias Primas / Insumos Base (`raw_material`)**: Insumos medidos por unidad de medida específica (kg, g, l, ml, porción) como aderezos, salsas, o complementos.

### 13.2. Valuación Recursiva de Costos y Stock Teórico

- **Cálculo de Costo Unitario de Producción (`RecipeCostCalculator::calculateUnitCost`)**:
    - Evaluación recursiva en cascada de los costos de sub-recetas y materias primas.
    - Incorporada protección contra ciclos de referencia mutua (`$visitedIds`) para evitar desbordamiento de pila en configuraciones recursivas anómalas.
    - Aplicación del factor de rendimiento (`yield_factor`) para calcular el costo real considerando mermas técnicas de producción.
- **Stock Teórico de Cuello de Botella (`Product::calculateTheoreticalAvailableStock`)**:
    - Evaluación recursiva de las existencias disponibles de todos los ingredientes.
    - Para sub-recetas compuestas, evalúa en cascada la disponibilidad teórica de sus insumos base.
    - Para materias primas y productos directos, evalúa sus existencias físicas en almacén.
    - Determina las porciones o combos máximos preparables utilizando la función de cuello de botella más restrictiva: $\min(\lfloor \text{stock}_i / \text{qtyEffective}_i \rfloor)$.
- **Deducción Recursiva Directa de Inventario (`DeductInventoryForOrderAction::deductItem`)**:
    - Al liquidar o cobrar una orden en el POS, el despachador analiza la estructura BOM del producto compuesto.
    - Si un ingrediente es a su vez un producto compuesto, desciende al nivel inferior.
    - Para cada producto directo o materia prima terminal, se descuenta directamente su existencia llamando a `$item->updateStock(-$quantity, $item->getAverageCost())` de manera inmediata.

### 13.3. Administración de Recetas en Filament (`RecipesRelationManager`)

- **Relation Manager Dedicado ([`RecipesRelationManager.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/RelationManagers/RecipesRelationManager.php))**:
    - Registrado en [`ProductResource::getRelations()`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/ProductResource.php).
    - Condicionado mediante `canViewForRecord` para mostrarse únicamente al editar productos de tipo compuesto (`compound_product`).
    - **Selector Predictivo de Ingredientes**: Muestra en un único selector enriquecido todos los productos activos (excluyendo el registro actual para prevenir auto-referencias), identificando con insignias su categoría (`[Compuesto]`, `[Producto Directo]`, `[Materia Prima]`), código SKU, costo unitario actual y unidad de medida.
    - **Tabla de Lista de Materiales**: Muestra nombre, SKU, badge de tipo, cantidad requerida, unidad de medida, factor de rendimiento/merma técnica, costo unitario y costo total aportado al platillo.
    - **Sincronización Automática de Costo**: Tras crear, modificar o eliminar ingredientes, se dispara un hook `after` que recalcula el costo unitario (`cost` y `average_cost`) del producto padre automáticamente.
- **Mejoras en el Catálogo de Filament**:
    - Columna indicadora `recipes_count` en [`ProductsTable.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/Tables/ProductsTable.php) que muestra la cantidad de insumos/sub-recetas que componen cada producto.
    - Helper text orientativo en [`ProductForm.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/Schemas/ProductForm.php) guiando al operador sobre la conformación de productos compuestos.

---

## 14. Unidades de Medida, Moneda de Venta y Alícuotas de IVA por Producto

### 14.1. Migración y Extensión de Base de Datos

- **Migración [`2026_10_16_015900_add_currency_and_tax_rate_to_products_and_order_items.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/database/migrations/2026_10_16_015900_add_currency_and_tax_rate_to_products_and_order_items.php)**:
    - En `products`: añadida columna `currency` (`string(3)`, valor por defecto `'VES'`) y `tax_rate` (`decimal(5,2)`, valor por defecto `16.00`).
    - En `order_items`: añadida columna `tax_rate` (`decimal(5,2)`, valor por defecto `16.00`) y `tax` (`decimal(12,2)`, valor por defecto `0.00`).

### 14.2. Modelos y Helpers de Conversión

- **[`Product`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Product.php)**:
    - Atributos agregados a `$fillable` y `$casts` (`currency => string`, `tax_rate => decimal:2`).
    - Métodos helper para el cálculo de precios en divisas:
        - `getPriceInCurrency(string $targetCurrency = 'VES'): float`: utiliza `ExchangeRateService` para convertir el precio base fijado en `currency` hacia la divisa solicitada.
        - `getPriceVes()`, `getPriceUsd()`, `getPriceEur()`.
        - `getTaxRate()`: retorna la alícuota aplicable al producto.
- **[`OrderItem`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/OrderItem.php)**:
    - Soporte de almacenamiento de `tax_rate` y `tax` individualizado.

### 14.3. Acciones de Dominio y Servicios

- **[`AddOrderItemAction.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Orders/AddOrderItemAction.php)**:
    - Fija `unit_price` en la moneda base del sistema (VES) calculando `$product->getPriceInCurrency('VES')`.
    - Calcula y persiste la alícuota `tax_rate` del producto y el impuesto de línea `tax = round($subtotal * ($taxRate / 100), 2)`.
- **[`CalculateOrderTotalsAction.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Orders/CalculateOrderTotalsAction.php)**:
    - Calcula el impuesto total de la orden sumando los impuestos discriminados de cada ítem (`$item->tax`), soportando mezclas de productos con diferentes alícuotas (exentos a 0%, reducidos a 8%, generales a 16%).
- **[`ProcessPaymentAction.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Billing/ProcessPaymentAction.php)**:
    - Recalcula los totales exactos de la orden previo a la emisión fiscal y guarda en `invoices.fiscal_data` el desglose `items_tax_summary` con el detalle de impuestos recaudados por ítem.
- **[`PosController.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Http/Controllers/PosController.php)**:
    - Mapea en el catálogo del POS (`index()`) las propiedades `currency`, `tax_rate`, `unit_of_measure`, `price_ves`, `price_usd` y `price_eur`.
    - En la emisión de precuenta (`prebill()`), recalcula totales y almacena el snapshot con las tasas de IVA e importes tributarios de cada ítem.

### 14.4. Panel Administrativo en Filament

- **[`ProductForm.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/Schemas/ProductForm.php) y [`RawMaterialForm.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/RawMaterials/Schemas/RawMaterialForm.php)**:
    - Selector de `unit_of_measure` con opciones: `unidad`, `gr`, `ml`, `kg`, `l`, `pza`, `porción`.
    - Selector de moneda de venta `currency` (`VES`, `USD`, `EUR`).
    - Campo numérico `tax_rate` (`%`) con prefijo tributario y valor por defecto 16.00%.
- **[`ProductsTable.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/Tables/ProductsTable.php)**:
    - Columna de precio formateada con la moneda original y descripción secundaria con los importes equivalentes en `Bs.`, `$`, y `€`.
    - Columna badge para la alícuota de IVA (`tax_rate`).

### 14.5. Experiencia de Usuario en POS (Frontend Vue)

- **[`Pos/Index.vue`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/resources/js/pages/Pos/Index.vue)**:
    - Cada tarjeta de producto muestra:
        - Precios simultáneos en las tres monedas: `Bs. [monto]`, `💵 $ [monto]`, `💶 € [monto]`.
        - Insignia con la unidad de medida (`gr`, `ml`, `unidad`, etc.).
        - Insignia con el porcentaje de IVA (`IVA X%`).
    - En la comanda del pedido:
        - Detalle de subtotal en Bs., USD y EUR por renglón.
        - Indicador de IVA discriminado por línea.
    - En los totales finales del ticket:
        - Desglose del IVA total calculado de forma discriminada.
        - Total de la cuenta reflejado en Bolívares (VES), Dólares (USD) y Euros (EUR).

---

## 15. Eliminación Integral del Módulo Kardex y Gestión Directa de Inventario

### 15.1. Justificación y Alcance de la Eliminación

- El módulo Kardex ha sido completamente erradicado de la arquitectura de la aplicación en respuesta a la simplificación operativa del negocio:
    - **Tabla `kardex_movements`**: Eliminada mediante la migración [`2026_11_04_230000_drop_kardex_movements_table.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/database/migrations/2026_11_04_230000_drop_kardex_movements_table.php).
    - **Clases y Modelos Eliminados**: `KardexMovement`, `KardexService`, `RecordKardexMovementAction` e interfaz `KardexMovementHandlerInterface`.
    - **Relaciones Polimórficas**: Removida la relación `kardexMovements()` del modelo [`Product`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Product.php).
    - **Permisos y Seeders**: Removido el permiso `'inventory.view-kardex'` de [`RolesAndPermissionsSeeder`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/database/seeders/RolesAndPermissionsSeeder.php) y las llamadas a asientos de Kardex en [`CatalogAndInventorySeeder`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/database/seeders/CatalogAndInventorySeeder.php).
    - **Importación de Catálogo JSON**: Eliminado el toggle y parámetro `record_kardex` de [`ImportCatalogJsonAction`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Actions/ImportCatalogJsonAction.php) y [`CatalogImportService`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Services/Catalog/CatalogImportService.php).

### 15.2. Arquitectura de Inventario Directo y Atómico

- **Mutación Directa mediante `StockableInterface::updateStock()`**:
    - Las deducciones por venta en órdenes se ejecutan directamente en [`DeductInventoryForOrderAction`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Inventory/DeductInventoryForOrderAction.php) invocando `$item->updateStock(-$quantity, $item->getAverageCost())`.
    - La toma física masiva de inventario en [`MassInventoryAdjustmentAction`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Inventory/MassInventoryAdjustmentAction.php) calcula la discrepancia ($\Delta = \text{conteo} - \text{stock\_actual}$) y aplica `$item->updateStock($delta, $item->getAverageCost())` atómicamente dentro de una transacción de base de datos (`DB::transaction`).
    - La valuación por Costo Promedio Ponderado se calcula nativamente a través de [`Product::calculateWeightedAverageCost()`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Product.php).
- **Control de Acceso Basado en Roles (RBAC)**:
    - La alteración de existencias manuales queda estrictamente delegada a los roles autorizados (`admin` y `manager`) desde el panel de Filament.

---

## 16. Estandarización de Almacenamiento Entero Escalado por 100 (Céntimos) y Presentación Decimal

### 16.1. Justificación y Fundamento Arquitectónico

En sistemas financieros, contables, de facturación y control de inventarios críticos, el uso de tipos de datos de punto flotante binario (`FLOAT`, `DOUBLE` o aproximaciones de punto flotante en SQLite/MySQL) introduce errores acumulativos de redondeo (ej. `0.1 + 0.2 = 0.30000000000000004`). Siguiendo el estándar _Money Pattern_ de Martin Fowler y las mejores prácticas contables:

1. **Almacenamiento Físico en Base de Datos**: Todos los valores numéricos monetarios, costos, precios, alícuotas, factores y existencias se almacenan estrictamente como enteros (`bigInteger` / `integer`) tras ser multiplicados previamente por 100 ($V_{\text{db}} = \text{round}(V \times 100)$).
2. **Presentación e Interfaz**: Al leerse desde la base de datos para la lógica de la aplicación, vistas Blade, componentes Inertia/Vue y APIs, los enteros son divididos entre 100 y presentados con exactitud a 2 decimales ($V_{\text{app}} = \text{round}(V_{\text{db}} / 100, 2)$).

### 16.2. Cast Centralizado de Eloquent: `CentIntegerCast`

Se implementó la clase personalizada [`app/Casts/CentIntegerCast.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Casts/CentIntegerCast.php), implementando `CastsAttributes`:

```php
class CentIntegerCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?float
    {
        if ($value === null) {
            return null;
        }

        return round(((float) $value) / 100, 2);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?int
    {
        if ($value === null) {
            return null;
        }

        return (int) round(((float) $value) * 100);
    }
}
```

### 16.3. Modelos Integrados con `CentIntegerCast`

- **[`Product`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Product.php) / [`RawMaterial`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/RawMaterial.php)**: `price`, `cost`, `average_cost`, `promotional_price`, `current_stock`, `minimum_stock`, `tax_rate`.
- **[`Order`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Order.php)**: `subtotal`, `tax`, `discount`, `tip`, `total`.
- **[`OrderItem`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/OrderItem.php)**: `unit_price`, `subtotal`, `tax_rate`, `tax`.
- **[`Invoice`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Invoice.php)**: `subtotal`, `tax`, `tip`, `total`, `received_amount`, `change_amount`, `exchange_rate`.
- **[`CashShift`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/CashShift.php)**: `initial_amount`, `expected_cash`, `actual_cash`, `difference`.
- **[`CashMovement`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/CashMovement.php)**: `amount`.
- **[`Prebill`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Prebill.php)**: `subtotal`, `tax`, `total`.
- **[`ExchangeRate`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/ExchangeRate.php)**: `rate`.
- **[`Recipe`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Recipe.php)**: `quantity`, `yield_factor`.

### 16.4. Adaptación en Acciones de Dominio y Widgets Administrativos

- **Actualizaciones Atómicas de Caja**: En [`ProcessPaymentAction`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Billing/ProcessPaymentAction.php) y [`RecordCashMovementAction`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Shifts/RecordCashMovementAction.php), se reemplazaron los métodos de consulta cruda `increment()` por `$shift->update(['expected_cash' => ...])` para garantizar que la mutación pase a través del pipeline de mutación y casting de Eloquent.
- **Agregaciones SQL en Widgets de Filament**:
    - [`StatsOverviewWidget.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Widgets/StatsOverviewWidget.php): Las llamadas a `Invoice::where(...)->sum('total')` y la valuación de inventario (`current_stock * cost`) se dividen entre 100 (y 10000 para el producto de existencias $\times$ costo) para garantizar totales y balances exactos.
    - [`CategorySalesChartWidget.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Widgets/CategorySalesChartWidget.php): Ponderación `SUM(quantity * (unit_price / 100.0))`.
    - [`TopProductsTableWidget.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Widgets/TopProductsTableWidget.php): Formateo de ingresos dividiendo entre 100.

### 16.5. Migraciones de Base de Datos Base

Al ser una aplicación en fase activa de desarrollo, las migraciones estructurales fueron ajustadas directamente para definir las columnas afectadas como `bigInteger` con sus valores por defecto escalados (ej. `tax_rate` default `1600` para 16.00%), inicializando la base de datos limpia con `php artisan migrate:fresh --seed`.

## 17. Eliminación del Módulo Kardex en Filament, Control de Existencias por Rol y Módulo de Configuraciones (Impresión PDF)

### 17.1. Eliminación del Módulo Kardex en Filament y Actualización Directa de Existencias en Productos

- **Eliminación de Recurso Kardex en Filament**:
    - Se eliminó por completo el directorio y recurso `app/Filament/Resources/KardexMovements` (`KardexMovementResource`, páginas, esquemas de formulario y tablas), retirando el módulo Kardex del panel administrativo `/admin`.
    - Se reclasificó [`RawMaterialResource`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/RawMaterials/RawMaterialResource.php) bajo el grupo de navegación `Catálogo & Menú`.
- **Actualización de Existencias Exclusiva para Administrador y Encargado**:
    - En [`ProductForm.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/Schemas/ProductForm.php) y [`RawMaterialForm.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/RawMaterials/Schemas/RawMaterialForm.php), el campo `current_stock` está habilitado y se deshidrata únicamente cuando el usuario autenticado posee el rol `admin` (Administrador) o `manager` (Encargado) (`auth()->user()?->hasRole(['admin', 'manager'])`).
    - En [`EditProduct.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/Pages/EditProduct.php) y [`EditRawMaterial.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/RawMaterials/Pages/EditRawMaterial.php), el hook `mutateFormDataBeforeSave()` protege a nivel de servidor que ningún usuario sin rol `admin` o `manager` pueda alterar `current_stock`.
    - En [`ProductsTable.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/Tables/ProductsTable.php), se incorporó la acción rápida de fila `update_stock` (**Actualizar Existencia**), visible y autorizada exclusivamente para `admin` y `manager`, permitiendo ajustar la existencia directamente desde el listado de productos en Filament.

### 17.2. Módulo de Configuraciones del Sistema (`ManageSettings` y `Setting`)

- **Migración [`2026_10_17_030000_create_settings_table.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/database/migrations/2026_10_17_030000_create_settings_table.php) y Seeder [`SettingsSeeder.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/database/seeders/SettingsSeeder.php)**:
    - Crea la tabla `settings` (`key`, `label`, `value`, `group`, `description`) e inicializa los parámetros predeterminados de impresión:
        - `invoice_print_method` = `'pdf'` (_Método de Impresión de Facturas_)
        - `report_print_method` = `'pdf'` (_Método de Impresión de Reportes_)
- **Modelo [`Setting.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Setting.php)**:
    - Define las constantes `KEY_INVOICE_PRINT_METHOD`, `KEY_REPORT_PRINT_METHOD` y `PRINT_METHOD_PDF = 'pdf'`.
    - Provee métodos estáticos `availablePrintMethods()` (retornando `['pdf' => 'PDF']`), `getValue()`, `setValue()`, `getInvoicePrintMethod()` y `getReportPrintMethod()`.
- **Página Administrativa en Filament [`ManageSettings.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Pages/ManageSettings.php)**:
    - Ubicada en `/admin/settings` bajo el grupo de navegación **Ajustes & Configuración**.
    - Presenta la sección **Impresión de Facturas y Reportes** con selectores para configurar el método de impresión de facturas y de reportes (por ahora exclusivamente con la opción `PDF`), persistiendo los cambios con notificación de confirmación.
    - Expone la configuración activa en [`PosController::index()`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Http/Controllers/PosController.php) bajo la propiedad `print_settings`.

### 17.3. Impresión Automática de Precuentas y Facturas Según el Método de Impresión Configurado

- **Servicio de Impresión [`PrintService.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Services/Printing/PrintService.php)**:
    - Consulta dinámicamente `Setting::getInvoicePrintMethod()` (`'pdf'`) al emitir una precuenta (`getPrebillPrintData(Prebill $prebill)`) o una factura fiscal (`getInvoicePrintData(Invoice $invoice)`).
    - Genera documentos binarios nativos `%PDF-1.4` (`Content-Type: application/pdf`) en `renderPrebill()` y `renderInvoice()` con todo el desglose fiscal, ítems, alícuotas de IVA discriminadas y equivalencias multimoneda (`VES`, `USD`, `EUR`).
- **Rutas y Controlador [`PosController.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Http/Controllers/PosController.php)**:
    - En `prebill()` (`POST /pos/orders/{order}/prebill`): almacena la precuenta y adjunta en sesión `->with('print_document', $printData)`.
    - En `charge()` (`POST /pos/orders/{order}/charge`): ejecuta `ProcessPaymentAction`, obtiene la factura `Invoice` generada y adjunta en sesión `->with('print_document', $printData)`.
    - Nuevos endpoints dedicados:
        - `GET /pos/prebills/{prebill}/print` (`pos.prebills.print` -> `PosController::printPrebill`)
        - `GET /pos/invoices/{invoice}/print` (`pos.invoices.print` -> `PosController::printInvoice`)
- **Disparo Automático en Frontend [`Pos/Index.vue`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/resources/js/pages/Pos/Index.vue)**:
    - Un `watch` sobre `props.print_document` detecta cada nueva precuenta o factura emitida y ejecuta `triggerDocumentPrint()`, abriendo automáticamente el PDF según el método configurado (`window.open(doc.url, '_blank')`) y mostrando el modal integrado de vista previa e impresión PDF en el POS.

---

## 18. Interfaz Gráfica Táctil y Responsiva para Teléfonos, Tablets y Monitores (POS y KDS)

### 18.1. Rediseño Adaptativo del Punto de Venta ([`Pos/Index.vue`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/resources/js/pages/Pos/Index.vue))

- **Arquitectura de Navegación Multi-Dispositivo (`100dvh`)**:
    - **Modo Teléfono y Tablet Vertical (`< 1024px` / `< lg`)**:
        - Navegación inferior fija tipo _app nativa_ con 3 pestañas táctiles (`mobileActiveSection`):
            1. `🪑 Mesas`: Plano interactivo de mesas con insignia de mesas con platos listos (`readyTablesCount`).
            2. `🍔 Menú / Carta`: Catálogo completo de productos con buscador y categorías deslizables.
            3. `🧾 Comanda`: Panel de la orden activa con insignia del número de ítems y estado de cuenta.
        - **Barra Flotante de Resumen Rápido**: Cuando el mesero o cajero navega el catálogo en teléfono/tablet con una orden activa, aparece una barra flotante inferior con el identificador de mesa, total en Bs. y botón directo `Ver Comanda →`.
        - **Drawer Móvil de Estaciones (`showMobileMenu`)**: Menú desplegable superior para alternar rápidamente entre Cocina, Bar, Panel Admin, Turno de Caja y cierre de sesión sin saturar el encabezado.
    - **Modo Tablet Horizontal y Escritorio (`>= 1024px` / `lg+`)**:
        - Vista dividida simultánea (Plano + Catálogo a la izquierda, Comanda a la derecha de `380px–420px`).
        - **Plano de Mesas Colapsable (`isFloorMapExpanded`)**: Botón `🔼 Ocultar Plano` / `🔽 Mostrar Plano` que permite replegar el mapa de mesas en tablets horizontales para dedicar el 100% de la altura al catálogo de productos.
- **Mejoras Táctiles en el Plano de Mesas y Catálogo**:
    - Grilla responsiva de mesas (`grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-6`) con botones de acción rápida en cada tarjeta ocupada (`＋ Menú` y `🧾 Cuenta`) para saltar directamente a la pestaña deseada en dispositivos móviles.
    - **Categoría Global `"✨ Todos"` (`selectedCategoryIndex = -1`)**: Permite explorar todo el menú o filtrar por categoría con píldoras horizontales deslizables (`no-scrollbar`).
    - **Búsqueda Global Transversal**: Al escribir en el buscador, `filteredProducts` busca coincidencias por nombre o SKU en todas las categorías del restaurante.
    - **Modales Adaptados a Móvil (_Bottom-Sheet_)**: Todos los modales (PIN, Apertura de Mesa, Nota de Cocina, Cobro/Facturación, Gestión de Caja y Visor PDF) se despliegan desde el borde inferior en teléfonos (`items-end sm:items-center`, `rounded-t-3xl sm:rounded-2xl`, `max-h-[92dvh]`) con grillas adaptativas (`grid-cols-1 sm:grid-cols-2` y `grid-cols-2 sm:grid-cols-4`).

### 18.2. Rediseño Adaptativo del Kitchen Display System ([`Kds/Kitchen.vue`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/resources/js/pages/Kds/Kitchen.vue) y [`Kds/Bar.vue`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/resources/js/pages/Kds/Bar.vue))

- **Encabezado Compacto y Filtros Táctiles en Vivo**:
    - Barra de estado con pestañas interactivas (`activeFilter: 'all' | 'in_preparation' | 'urgent'`) que muestran contadores en tiempo real:
        - `📋 Todas`: Total de comandas activas en la estación.
        - `🔥 En Fuego` (Cocina) / `🍹 Preparando` (Bar): Comandas con platillos/bebidas en preparación activa.
        - `⚠️ Demora / Críticas`: Comandas que superan el umbral SLA (amarillo/rojo) para priorización inmediata en pantallas pequeñas.
- **Tarjetas de Comanda con Barra de Progreso y Filas 100% Táctiles**:
    - Grilla fluida multi-dispositivo (`grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5`).
    - **Barra de Progreso de Preparación (`getOrderProgress(order)`)**: Indicador visual porcentual y contador `listos / total` en la cabecera de cada ticket.
    - **Interacción Táctil Completa**: Toda la fila de cada platillo o bebida es pulsable (`@click="toggleItemStatus(item)"`) además de su botón de estado (`min-h-[40px]`), facilitando la operación con una sola mano en teléfonos o tablets montadas en cocina y barra.

---

## 19. Facturación con Múltiples Métodos de Pago (Pago Mixto / Split Payment)

### 19.1. Arquitectura Técnica de Cobros Múltiples

- **Estrategia Dedicada ([`SplitPaymentStrategy.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Services/Billing/Strategies/SplitPaymentStrategy.php))**:
    - Implementa [`PaymentGatewayStrategyInterface`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Contracts/Billing/PaymentGatewayStrategyInterface.php) con clave `split` (`Invoice::METHOD_SPLIT`).
    - Registrada en [`PaymentGatewayRegistry`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Services/Billing/PaymentGatewayRegistry.php) a través de [`DomainServiceProvider`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Providers/DomainServiceProvider.php).
    - Recibe un arreglo de líneas de pago (`payments`), donde cada línea contiene el método (`method`), monto en moneda base (`amount`), referencia u operación bancaria (`reference`), y montos opcionales en moneda extranjera (`foreign_amount`, `received_usd`, `received_eur`) o efectivo (`received_amount`).
    - Valida que la suma de los montos coincida con el total de la comanda (tolerancia flotante $\le 0.02$).
    - Invoca la estrategia individual correspondiente para cada renglón, acumulando identificadores de transacción, referencias y cambios/vueltos.
    - Genera una transacción agregada (`SPLIT-XXXXXX`) con referencias combinadas.

### 19.2. Orquestación y Arqueo de Caja

- **Acción de Facturación ([`ProcessPaymentAction.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Billing/ProcessPaymentAction.php))**:
    - Detección automática de pago múltiple cuando se proporciona un arreglo `payments` en el payload.
    - Almacena el desglose estructurado en la columna JSON `payment_breakdown['payments']` de la factura ([`Invoice`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Invoice.php)).
    - **Actualización Selectiva de Caja**: En turnos de caja abiertos (`CashShift`), incrementa el efectivo esperado (`expected_cash`) exclusivamente por el total de las líneas pagadas en efectivo Bolívares (`cash`), protegiendo la exactitud del arqueo físico.
- **Cálculo de Efectivo y Reporte Corte Z ([`CashShift.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/CashShift.php) y [`GetShiftSummaryAction.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Shifts/GetShiftSummaryAction.php))**:
    - `calculateExpectedCash()` y `getCashSalesTotal()` analizan tanto facturas directas de efectivo como los renglones en efectivo de facturas mixtas.
    - El reporte de turno (`GetShiftSummaryAction`) discrimina las ventas totales asignadas a cada método de pago individual, así como el conteo global de pagos mixtos.

### 19.3. Experiencia de Usuario Táctil en POS ([`Pos/Index.vue`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/resources/js/pages/Pos/Index.vue))

- **Selector de Modo en Modal de Facturación**:
    - Pestañas superiores para alternar instantáneamente entre **`💳 Pago Único`** y **`🔀 Múltiples Métodos (Pago Mixto)`**.
- **Constructor Dinámico de Pagos Mixtos**:
    - Barra de balance interactiva con semáforo de estado: indica en tiempo real el monto cubierto, restante por asignar o excedente, además del vuelto total acumulado.
    - Posibilidad de agregar y eliminar líneas de pago dinámicamente (`➕ Agregar Otro Método de Pago` / `✕ Quitar`).
    - Botón inteligente **`Asignar Restante`** en cada línea para calcular automáticamente la diferencia faltante.
    - Soporte de divisas extranjeras en efectivo (`cash_usd`, `cash_eur`) con conversión en vivo mediante tasas oficiales y cálculo de vuelto en Bolívares o divisa.
    - Validación previa al envío para garantizar que todas las líneas no en efectivo incluyan su ID de operación / referencia obligatoria.

### 19.4. Impresión Fiscal con Desglose ([`PrintService.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Services/Printing/PrintService.php))

- La factura fiscal renderizada en PDF incluye una sección detallada de **Desglose de Pagos Recibidos**, enumerando cada método aplicado con su importe respectivo y folio de referencia para auditoría tributaria y contable.

---

## 20. Auditoría e Inmutabilidad Fiscal de Facturas en Panel Filament (`InvoiceResource`)

### 20.1. Diagnóstico y Corrección de Visualización

- **Ruta:** `/admin/invoices`
- **Problema previo:** `InvoicesTable.php` e `InvoiceForm.php` contenían esqueletos vacíos con comentarios (`//`), provocando que la tabla de facturas no mostrara columnas con datos y que la pantalla de detalle se renderizara completamente en blanco. Adicionalmente, se exponían de forma predeterminada acciones de edición y borrado masivo que vulneraban la inmutabilidad de los comprobantes.
- **Implementación de la Tabla ([`InvoicesTable.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Invoices/Tables/InvoicesTable.php)):**
    - Incorporadas columnas descriptivas y formateadas: N° Factura (`invoice_number`), Comanda vinculada (`order.code`), Mesa (`order.diningTable.identifier`), Nombre/Razón Social del Cliente (`customer_name`), Cédula/RIF (`customer_identification`), Método de Pago con insignia y etiquetas semánticas (`formatPaymentMethodBadge`), Subtotal (`subtotal`), Impuesto IVA (`tax`), Propina (`tip`), Total General (`total` en VES) y Fecha/Hora de emisión (`created_at`).
    - Acciones de fila: **Ver Detalle (`ViewAction`)** y botón directo **Imprimir PDF (`print_pdf`)** con icono `Heroicon::OutlinedPrinter` que abre el visor o descarga del documento oficial emitido por [`PrintService`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Services/Printing/PrintService.php).

### 20.2. Inmutabilidad Fiscal Estricta (Anti-Manipulación)

- Para cumplir con las normas tributarias y evitar la alteración o supresión de comprobantes emitidos:
    - En [`InvoiceResource.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Invoices/InvoiceResource.php):
        - `canCreate(): bool => false`: Se impide crear facturas manualmente desde Filament (únicamente se originan mediante el flujo de cobro del POS).
        - `canEdit(Model $record): bool => false`: Se prohíbe la modificación de cualquier factura.
        - `canDelete(Model $record): bool => false`: Se prohíbe la eliminación individual de comprobantes.
        - `canDeleteAny(): bool => false`: Se prohíbe la eliminación masiva de comprobantes.
    - Se eliminaron las páginas obsoletas `CreateInvoice.php` y `EditInvoice.php`, dejando registradas únicamente las rutas `index` ([`ListInvoices.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Invoices/Pages/ListInvoices.php)) y `view` ([`ViewInvoice.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Invoices/Pages/ViewInvoice.php)).
    - Se removió `CreateAction` del encabezado de la lista y se suprimieron `EditAction`, `DeleteAction` y `DeleteBulkAction` de la tabla.

### 20.3. Formulario y Detalle Enriquecido de Factura ([`InvoiceForm.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Invoices/Schemas/InvoiceForm.php) y [`ViewInvoice.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Invoices/Pages/ViewInvoice.php))

- Todos los campos del formulario se encuentran bloqueados en modo solo lectura (`disabled()`).
- Estructurado en 5 secciones semánticas:
    1. **Comprobante Fiscal y Emisión:** N° Factura, Código de Comanda, Identificador de Mesa, Fecha de Emisión, Nombre/Razón Social y Cédula/RIF.
    2. **Importes Financieros (Moneda Fiscal: VES):** Subtotal base imponible, Impuestos (IVA 16%), Propina y Total liquidado en Bolívares.
    3. **Método de Cobro y Conciliación:** Método de pago, Moneda registrada, Tasa cambiaria oficial aplicada y Folio de Transacción / Referencia bancaria.
    4. **Desglose de Pagos Mixtos (`renderSplitPaymentsTable`):** Componente dinámico (`Placeholder`) visible si el método de cobro es `split` o existen pagos parciales registrados en `payment_breakdown['payments']`. Renderiza una tabla HTML con el método, importe en VES, monto recibido en divisa (USD/EUR), referencia bancaria y vuelto entregado.
    5. **Detalle de Platillos y Bebidas Facturados (`renderItemsTable`):** Componente dinámico (`Placeholder`) que reconstruye el consumo real a partir de `fiscal_data['items_tax_summary']` o de los ítems de la orden asociada, visualizando cantidad, nombre del platillo, precio unitario, alícuota de IVA y total por renglón.
- La página de detalle [`ViewInvoice.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Invoices/Pages/ViewInvoice.php) incluye un botón de acción en cabecera para reimpresión directa en PDF.

---

## 21. Estructura Fiscal Venezolana (SENIAT, LIVA e IGTF) en Facturas y Homologación de Precuentas

### 21.1. Marco Normativo Venezolano Cubierto

Se rediseñó la estructura de datos, cálculo, visualización e impresión tanto de la **Factura (`Invoice`)** como de la **Precuenta (`Prebill`)** para cumplir con los requisitos exigidos en Venezuela:

- **Providencia Administrativa SENIAT SNAT/2011/00071** y **SNAT/2024/000102** (Normas Generales de Emisión de Facturas y Otros Documentos):
    1. **Datos del Emisor:** Razón Social (`issuer_business_name`), RIF (`issuer_rif`), Domicilio Fiscal (`issuer_address`), Teléfono (`issuer_phone`), Serial de Máquina Fiscal (`fiscal_machine_serial`) y Providencia Administrativa (`seniat_providence`), configurables centralizadamente desde `/admin/settings` ([`ManageSettings.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Pages/ManageSettings.php) y [`Setting.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Setting.php)).
    2. **Identificación del Documento Fiscal:** Denominación `"FACTURA"`, numeración correlativa (`invoice_number`), **Número de Control Fiscal** único y consecutivo (`control_number`, formato `00-00000001`), condición de operación (`payment_condition`: `contado` / `credito`) y fecha/hora de emisión.
    3. **Datos del Adquiriente / Receptor (Cliente):** Nombre o Razón Social (`customer_name`), Cédula/RIF/Pasaporte (`customer_identification`), Domicilio Fiscal (`customer_address`) y Teléfono (`customer_phone`).
    4. **Descripción de la Operación por Renglón:** Cantidad, Código SKU, Descripción del bien o servicio, Precio Unitario en Bs., Indicador de Alícuota (`(G)` General 16%, `(R)` Reducida 8%, `(E)` Exento 0%), monto de IVA por renglón y Subtotal.
- **Ley del Impuesto al Valor Agregado (LIVA) — Precios con IVA Incluido:**
    - Los precios de venta configurados en los productos (`Product::price`) **ya incluyen el IVA**.
    - En [`CalculateOrderTotalsAction::execute()`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Orders/CalculateOrderTotalsAction.php), el total a pagar se calcula como $\text{total} = \max(0, \text{subtotal} - \text{discount} + \text{tip})$, sin volver a sumar el IVA sobre el subtotal.
    - En [`Invoice::computeTaxBreakdown()`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Invoice.php), en [`PrintService`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Services/Printing/PrintService.php), en [`InvoiceForm`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Invoices/Schemas/InvoiceForm.php), en [`PrebillForm`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Prebills/Schemas/PrebillForm.php) y en [`Pos/Index.vue`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/resources/js/pages/Pos/Index.vue), se discrimina explícitamente cuánto del total corresponde a IVA y cuál es la base imponible neta sin IVA:
        - Monto Exento o Exonerado (`exempt_amount` - `(E) 0%`).
        - Base Imponible sin IVA Alícuota General (`taxable_base_general = subtotal_general - iva_general` - `(G) 16%`) y su respectivo IVA incluido (`tax_amount_general`).
        - Base Imponible sin IVA Alícuota Reducida (`taxable_base_reduced = subtotal_reducido - iva_reducido` - `(R) 8%`) y su respectivo IVA incluido (`tax_amount_reduced`).
        - Base Imponible Total sin IVA (`taxable_base`), Subtotal sin IVA (`subtotal_without_tax`), Subtotal con IVA incluido (`subtotal`), y el renglón destacado **`"Del Total corresponde a IVA"`** (`tax`).
- **Ley de Impuesto a las Grandes Transacciones Financieras (IGTF - 3%) y Tasas BCV:**
    - Cálculo automático de la base imponible en divisas (`igtf_base_amount`) y del **IGTF (3%)** (`igtf_amount`) sobre los montos pagados en moneda extranjera (`cash_usd`, `cash_eur`, `binance_pay`, o líneas en divisas dentro de un pago mixto `split`).
    - Registro e impresión de las tasas oficiales de cambio BCV (`USD` y `EUR`) y sus equivalencias informativas del total facturado.

### 21.2. Migración y Modelos (`Invoice` y `Prebill`)

- **Migración [`2026_11_05_000000_add_venezuelan_fiscal_fields_to_invoices_and_prebills_table.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/database/migrations/2026_11_05_000000_add_venezuelan_fiscal_fields_to_invoices_and_prebills_table.php)**:
    - Añade a `invoices`: `control_number`, `fiscal_machine_serial`, `issuer_business_name`, `issuer_rif`, `issuer_address`, `customer_address`, `customer_phone`, `payment_condition`, `exempt_amount`, `taxable_base`, `discount`, `igtf_amount` (todos los campos monetarios almacenados en céntimos enteros con [`CentIntegerCast`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Casts/CentIntegerCast.php)).
    - Añade a `prebills`: `customer_id`, `customer_name`, `customer_identification`, `customer_address`, `customer_phone`, `issuer_business_name`, `issuer_rif`, `issuer_address`, `exempt_amount`, `taxable_base`, `discount`, `tip`, `igtf_amount`, `exchange_rate`, `fiscal_data`.
- **Modelo [`Invoice.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Invoice.php)**:
    - Métodos estáticos `resolveTaxCode(float $taxRate): string`, `computeTaxBreakdown(...)` y `generateNextControlNumber(): string`.
    - Hook `booted()` (`creating`) que garantiza que toda factura creada disponga automáticamente de Número de Control Fiscal (`00-XXXXXXXX`), datos del emisor SENIAT, datos fiscales del cliente, desglose tributario LIVA/IGTF completo y tasas BCV en `fiscal_data`.
- **Modelo [`Prebill.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Prebill.php)**:
    - Homologado estructuralmente con [`Invoice`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Invoice.php): su hook `creating` puebla automáticamente los datos del emisor, datos del cliente de la comanda, códigos de alícuota `(G)/(R)/(E)` en el `snapshot`, desglose tributario (`exempt_amount`, `taxable_base`, `igtf_amount` referencial al 3%), tasas de cambio BCV y `fiscal_data` con `'document_type' => 'PRECUENTA - DOCUMENTO NO FISCAL'` e `'is_non_fiscal' => true`.

### 21.3. Homologación en POS, Impresión PDF y Recursos Filament

- **Impresión PDF ([`PrintService.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Services/Printing/PrintService.php))**:
    - `renderInvoice()` y `renderPrebill()` comparten la misma estructura fiscal venezolana: encabezado con Razón Social, RIF, Domicilio Fiscal y Teléfono del restaurante; identificación del documento (Factura con N° de Factura y N° de Control Fiscal vs. Precuenta con aviso `"ESTE DOCUMENTO NO TIENE VALIDEZ FISCAL"`); bloque de datos del cliente (Nombre/Razón Social, RIF/Cédula, Domicilio Fiscal, Teléfono, Mesa, Comanda, Mesonero); tabla de renglones con indicador `(G)/(R)/(E)`; desglose tributario (Monto Exento, Base Imponible G 16%, IVA 16%, Base Imponible R 8%, IVA 8%, Subtotal, Servicio/Propina, IGTF 3%, Total en Bs. y equivalencias BCV en USD/EUR); y pie de página con Serial de Máquina Fiscal y Providencia SENIAT.
- **Recurso de Precuentas en Filament ([`PrebillResource.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Prebills/PrebillResource.php), [`PrebillsTable.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Prebills/Tables/PrebillsTable.php), [`PrebillForm.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Prebills/Schemas/PrebillForm.php), [`ViewPrebill.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Prebills/Pages/ViewPrebill.php))**:
    - Homologado con `InvoiceResource`: inmutabilidad total (`canCreate/canEdit/canDelete/canDeleteAny => false`), acción de impresión PDF en tabla y cabecera de vista, y vista detallada con las mismas secciones de Emisor, Adquiriente, Desglose Tributario Venezolano (`InvoiceForm::renderTaxBreakdownTable`) y Renglones con indicador `(G)/(R)/(E)` (`InvoiceForm::renderItemsHtmlTable`).
- **Punto de Venta ([`Pos/Index.vue`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/resources/js/pages/Pos/Index.vue) y [`PosController.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Http/Controllers/PosController.php))**:
    - Resumen fiscal SENIAT en vivo en el panel lateral de la comanda (Monto Exento, Base Imponible, IVA, Servicio e IGTF 3% referencial).
    - Campos de **Domicilio Fiscal / Dirección** y **Teléfono** del cliente en el modal de facturación, además de cálculo en vivo del IGTF (3%) según los métodos de pago en divisas seleccionados.

---

## 22. Auditoría de Seguridad, Corrección Fiscal LIVA, Precisión 4 Decimales, Refactorización SOLID y Modularización Frontend

### 22.1. Endurecimiento de Seguridad e Integridad (Fase 0)

- **Protección de Credenciales y Sesión:**
    - En [`User.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/User.php): `pin_code` marcado con `#[Hidden]` y cast `'hashed'`, verificación centralizada vía `verifyPin(string $pin): bool` (exigiendo `is_active === true` + `Hash::check`), y eliminación del backdoor `|| $this->email === 'admin@restaurant.com'` en `canAccessPanel()`.
    - En [`HandleInertiaRequests.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Http/Middleware/HandleInertiaRequests.php): reemplazo del modelo crudo `$request->user()` por un DTO seguro (`id`, `name`, `email`, `is_active`, `roles`, `permissions`) + `flash`.
    - En [`AppServiceProvider.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Providers/AppServiceProvider.php) y [`routes/web.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/routes/web.php): limitadores de tasa `throttle:login` y `throttle:pos-pin` (5 intentos/min), middlewares `guest` en `/login` y `auth` en `/logout`, y activación de `Model::preventLazyLoading(! app()->isProduction())`.
    - En [`AuthController.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Http/Controllers/AuthController.php) y [`Login.vue`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/resources/js/pages/Auth/Login.vue): los botones de acceso rápido de demostración solo se renderizan cuando `app()->isLocal() && config('app.debug')`, y las cuentas inactivas invalidan sesión y regeneran el token CSRF.
- **Control de Acceso Estricto (RBAC + 11 Policies + 9 FormRequests):**
    - Políticas en `app/Policies/`: `OrderPolicy`, `ProductPolicy`, `InvoicePolicy`, `PrebillPolicy`, `CashShiftPolicy`, `RawMaterialPolicy`, `CustomerPolicy`, `DiningTablePolicy`, `CategoryPolicy`, `AreaPolicy`, `ExchangeRatePolicy`.
    - FormRequests en `app/Http/Requests/`: `Pos/` (`CreateOrderRequest`, `AddOrderItemRequest`, `ChargeOrderRequest`, `StoreCustomerRequest`, `VerifyPinRequest`), `Kds/` (`UpdateKdsItemStatusRequest`), y `Cashier/` (`OpenCashShiftRequest`, `RecordCashMovementRequest`, `CloseCashShiftRequest`).
    - Eliminación de validaciones _fail-open_ y fallbacks `?? User::first()` en [`PosController.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Http/Controllers/PosController.php).
    - Protección de rutas de mutación KDS con `module:kds_any`, restricción `whereIn('station', ['kitchen', 'bar'])` y autorización por estación en [`KdsController.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Http/Controllers/KdsController.php).
    - Restricción de borrado de ítems enviados a KDS mediante permiso `pos.modify-sent-order`, de ajustes de existencia mediante `inventory.adjust-stock` y de [`ManageSettings.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Pages/ManageSettings.php) exclusivamente al permiso `settings.manage`.
- **Seguridad de Archivos, XSS, PDF y BD:**
    - [`ImportCatalogJsonAction.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Actions/ImportCatalogJsonAction.php): prevención de path traversal (`json-imports/` sin `..`), eliminación de `application/octet-stream`, verificación explícita de `catalog.manage` y sanitización de excepciones inesperadas.
    - [`ProductForm.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/Schemas/ProductForm.php): endurecimiento de `FileUpload` (`disk('public')`, `directory('products')`, `maxSize(2048)`, tipos MIME de imagen).
    - [`InvoiceForm.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Invoices/Schemas/InvoiceForm.php): escape HTML (`e()`) en toda salida dinámica para prevenir XSS almacenado.
    - [`PdfPrintDriver.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Services/Printing/Drivers/PdfPrintDriver.php): eliminación de caracteres de control y saltos de línea para prevenir inyección de streams PDF.
    - Migración [`2026_11_06_000000_harden_security_and_fiscal_integrity.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/database/migrations/2026_11_06_000000_harden_security_and_fiscal_integrity.php) y llaves foráneas `restrictOnDelete()` en `invoices.order_id` y `prebills.order_id`: hasheo de PINs existentes, tabla `fiscal_sequences` e índices únicos/rendimiento conciliados.
    - Dependencias npm de producción saneadas (`npm audit --omit=dev`: **0 vulnerabilidades**).

### 22.2. Corrección Fiscal LIVA, Concurrencia y Precisión de 4 Decimales (Fase 1)

- **Fórmula Legal LIVA ([`TaxCalculationService.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Services/Billing/TaxCalculationService.php)):**
    - Extracción exacta del IVA incluido: $\text{Base} = \text{round}(\text{Subtotal} / (1 + r / 100), 2)$ e $\text{IVA} = \text{round}(\text{Subtotal} - \text{Base}, 2)$ (ej. Bs. 116,00 al 16% = Base Bs. 100,00 + IVA Bs. 16,00) con ajuste proporcional al aplicar descuentos.
- **Numeración Fiscal Atómica y Bloqueos de Concurrencia ([`FiscalDocumentService.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Services/Billing/FiscalDocumentService.php), [`FiscalSequence.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/FiscalSequence.php)):**
    - Generación atómica del `control_number` usando `lockForUpdate()` sobre `fiscal_sequences`, además de bloqueos de fila en [`ProcessPaymentAction`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Billing/ProcessPaymentAction.php), [`CreateOrderAction`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Orders/CreateOrderAction.php), [`CloseCashShiftAction`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Shifts/CloseCashShiftAction.php), [`RecordCashMovementAction`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Shifts/RecordCashMovementAction.php), [`DeductInventoryForOrderAction`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Inventory/DeductInventoryForOrderAction.php) y [`MassInventoryAdjustmentAction`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Inventory/MassInventoryAdjustmentAction.php).
    - Corrección del bug de `received_usd` mediante el DTO [`PaymentResult.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Data/PaymentResult.php) y envío limpio por método en [`PaymentModal.vue`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/resources/js/components/pos/PaymentModal.vue).
    - Corrección de la tasa EUR en facturas/precuentas, eliminación de la doble contabilización de `split` en [`GetShiftSummaryAction.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Shifts/GetShiftSummaryAction.php) (aislado en `financials.split_summary`) y separación de caja en divisas (`foreign_cash_ves`).
    - Preservación de `discount` y `tip` en [`CalculateOrderTotalsAction.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Orders/CalculateOrderTotalsAction.php) y rechazo de órdenes vacías o cobros duplicados.
- **Precisión a 4 Decimales ([`ScaledIntegerCast.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Casts/ScaledIntegerCast.php)):**
    - Migración [`2026_11_06_000100_upgrade_precision_for_inventory_recipes_and_rates.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/database/migrations/2026_11_06_000100_upgrade_precision_for_inventory_recipes_and_rates.php): escala $\times 10000$ aplicada a `recipes(quantity, yield_factor)`, `products(cost, average_cost, current_stock, minimum_stock)`, `exchange_rates(rate)`, `invoices(exchange_rate)` y `prebills(exchange_rate)`.
- **Caché, Resiliencia y Analítica:**
    - Caché con invalidación automática en [`Setting.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Setting.php) y [`ExchangeRateService.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Services/Currency/ExchangeRateService.php) (preservando tasas válidas cuando falla el oráculo externo, más `withoutOverlapping()` en `routes/console.php`).
    - Conversión previa del precio a VES en [`RecipeCostCalculator.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Services/Inventory/RecipeCostCalculator.php) para utilidades y márgenes precisos en productos fijados en USD/EUR.
    - Corrección de columnas inexistentes (`status`/`issued_at`), etiquetas (`Bs.`) y escalado 4 decimales en `StatsOverviewWidget`, `SalesTrendChartWidget`, `CategorySalesChartWidget` y `TopProductsTableWidget`, verificados sin lazy-loading en [`AnalyticsDashboardTest.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/tests/Feature/AnalyticsDashboardTest.php).

### 22.3. Refactorización SOLID y Modularización del Frontend (Fase 2)

- **Backend SOLID:**
    - Estrategias de pago refactorizadas con clases base [`AbstractReferencePaymentStrategy`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Services/Billing/Strategies/AbstractReferencePaymentStrategy.php) y [`AbstractForeignCashStrategy`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Services/Billing/Strategies/AbstractForeignCashStrategy.php), eliminando condicionales hardcodeados mediante métodos de capacidad en [`PaymentGatewayStrategyInterface`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Contracts/Billing/PaymentGatewayStrategyInterface.php) (`requiresReference`, `isForeignCurrency`, `affectsLocalCashDrawer`, `getCurrency`).
    - Impresión desacoplada mediante [`PrintDriverInterface`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Contracts/Printing/PrintDriverInterface.php) y [`PdfPrintDriver`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Services/Printing/Drivers/PdfPrintDriver.php).
    - Descomposición de [`CatalogImportService`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Services/Catalog/CatalogImportService.php) en [`CatalogJsonParser`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Services/Catalog/CatalogJsonParser.php) y [`CatalogExporter`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Services/Catalog/CatalogExporter.php), con validación estricta (rechazo de precios/costos/stock negativos, alícuotas inválidas y ciclos BOM vía `Product::wouldCreateRecipeCycle()`).
    - Eliminación total de consultas N+1 en POS y Filament (`Product::recipes()` con llave foránea explícita `'product_id'` para STI `RawMaterial`), más endpoint paginado `GET /pos/customers/search`.
- **Frontend Vue 3 / Inertia v3:**
    - Unificación de [`Kds/Kitchen.vue`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/resources/js/pages/Kds/Kitchen.vue) y [`Kds/Bar.vue`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/resources/js/pages/Kds/Bar.vue) mediante el componente compartido [`KdsStationBoard.vue`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/resources/js/components/kds/KdsStationBoard.vue) (navegación Inertia `<Link>` filtrada por permisos, cierre de sesión POST con CSRF y polling parcial `only: ['orders']`).
    - Descomposición del monolito `Pos/Index.vue` (2,726 líneas -> ~275 líneas) en 10 componentes modulares bajo `resources/js/components/pos/` (`PosHeader`, `FloorMap`, `ProductCatalog`, `OrderTicket`, `OpenTableModal`, `ItemModifierModal`, `PinModal`, `CashShiftModal`, `PaymentModal`, `PrintPreviewModal`, `ToastContainer`), tipos compartidos en [`resources/js/types/pos.ts`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/resources/js/types/pos.ts) y composables [`useAudioChime.ts`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/resources/js/composables/useAudioChime.ts) y [`useToast.ts`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/resources/js/composables/useToast.ts).
    - Cierre de sesión corregido con `<Link href="/logout" method="post" as="button">` (sin errores CSRF 419).

---

**Resultado final de verificación (`composer ci:check`):**

- **87 tests Pest ejecutados y aprobados (100% de éxito — 675 aserciones)**, incluyendo la nueva suite [`tests/Feature/SecurityAndIntegrityHardeningTest.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/tests/Feature/SecurityAndIntegrityHardeningTest.php).
- **PHPStan Nivel 7:** 0 errores (reducido de 128 a 0 sin `@phpstan-ignore` ni baselines).
- **Laravel Pint:** 100% aprobado.
- **TypeScript (`vue-tsc --noEmit`) y Vite+ (`vp check`):** 0 errores y 0 advertencias.
- **Seguridad NPM (`npm audit --omit=dev`):** 0 vulnerabilidades en producción.
