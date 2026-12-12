# Requerimientos y Hoja de Ruta (TODO)

Lista consolidada de requerimientos, mejoras de seguridad, reglas de negocio y nuevas funcionalidades para el Sistema de Gestión de Restaurante.

---

## 1. Módulo Operativo de Caja (Cash Management)

- [x] **Interfaz de Gestión de Turnos de Caja (Frontend / UI)**
    - Pantalla y modal reactivo dedicado para operaciones de caja en el POS y rutas `/cashier/shift/*` accesible por cajeros y administradores.
    - Formulario de **Apertura de Caja**: ingreso del fondo de caja inicial en efectivo (`initial_amount`).
    - Registro de **Movimientos de Efectivo** durante el turno (entradas o salidas manuales de caja con motivo/justificación en `cash_movements`).
    - Formulario de **Cierre y Arqueo de Caja**:
        - Conteo de efectivo real en caja (`actual_cash`).
        - Comparativa contra el balance esperado calculado automáticamente por el sistema (`calculateExpectedCash()`: efectivo inicial + ventas en efectivo + entradas manuales - salidas manuales).
        - Cálculo y visualización en tiempo real de descuadre (sobrante o faltante).
        - Campo de observaciones/notas finales del cajero.
    - Resumen detallado en pantalla del Corte Z / reporte de turno (`GetShiftSummaryAction`) con desglose por cada método de pago.

---

## 2. Autenticación, Control de Acceso y Reglas de Roles (RBAC)

- [x] **Protección de Rutas KDS y Caja mediante Autenticación por Usuario y Contraseña**
    - Sesión activa exigida mediante middleware de autenticación (`auth`) en todas las rutas operativas:
        - `/pos`
        - `/kds/kitchen`
        - `/kds/bar`
        - Rutas del módulo de caja (`/cashier/shift/*`)
    - Redirección automática a la pantalla de login estándar (`/login`) ante accesos no autenticados, con botones de acceso rápido para cuentas demo.

- [x] **Segmentación Estricta de Módulos por Rol (`EnsureModuleAccess`)**
    - **Mesoneros (Waiters):**
        - Acceso restringido exclusivamente al módulo POS (`/pos`).
        - Bloqueo estricto con error 403 a las rutas KDS (`/kds/*`), módulo de caja y panel administrativo (`/admin`).
    - **Cocineros (Kitchen Staff):**
        - Acceso exclusivo a la estación de Cocina (`/kds/kitchen`).
        - Bloqueo de acceso a la estación de Bar (`/kds/bar`), POS y módulo de caja.
    - **Bartenders:**
        - Acceso exclusivo a la estación de Bar (`/kds/bar`).
        - Bloqueo de acceso a la estación de Cocina (`/kds/kitchen`), POS y módulo de caja.
    - **Cajeros:**
        - Acceso al POS (`/pos`), gestión de turnos de caja y cobro de cuentas.

- [x] **Restricción de Facturación y Pre-cuentas en POS**
    - El mesonero **no** puede emitir precuentas ni facturar/cobrar órdenes (botones bloqueados condicionalmente y protegidos con permisos `pos.print-prebill` y `pos.charge-order`).
    - La emisión de precuentas y la facturación/cobro queda reservada **únicamente al Cajero y roles superiores** (Encargado y Administrador).

- [x] **Validación por Código PIN para Ver Detalles de Cuentas**
    - Al seleccionar una mesa ocupada o intentar ver el desglose detallado de la cuenta de una comanda en el POS, se solicita confirmación mediante el **código PIN** del usuario (`pin_code`).
    - Modal táctil numérico de ingreso de PIN con validación en endpoint backend `/pos/verify-pin`.

---

## 3. Notificaciones en Tiempo Real para Mesoneros

- [x] **Notificación de Órdenes Listas en el POS**
    - Sistema de alertas visuales (badges animados parpadeantes con conteo de ítems listos) y alerta sonora (sintetizador de campana con Web Audio API) en la interfaz del POS cuando un ítem pasa a estado `ready` desde Cocina o Bar.
    - Indicador flotante sobre la mesa correspondiente en el plano interactivo para que el mesonero identifique de inmediato qué mesa tiene pedidos listos para entrega.
    - Sincronización continua en segundo plano mediante sondeo reactivo cada 4 segundos (`usePoll(4000)`).

---

## 4. Flexibilidad del Catálogo, Insumos y Recetas Anidadas (Combos / Bundles)

- [x] **Venta Directa de Materias Primas como Productos**
    - Campo `raw_material_id` en el modelo `Product` para asociar productos terminados directamente a materias primas comerciales (cervezas en botella, refrescos en lata, postres pre-elaborados).
    - Venta directa descontando existencias directamente de la materia prima vinculada, sin requerir receta BOM intermedia.

- [x] **Productos Compuestos por Otros Productos Compuestos / Materias Primas (Combos y Servicios)**
    - Modelo de recetas polimórfico (`Recipe`) que permite asociar tanto materias primas (`RawMaterial`) como sub-productos compuestos (`Product`):
        - _Ejemplo:_ Combos con hamburguesa clásica + bebida directa.
    - Deducción recursiva y en cascada de los insumos base en el Kardex (`DeductInventoryForOrderAction::deductItem`) al facturar o despachar la orden.
    - Cálculo automático del costo unitario agregado sumando los costos de los sub-productos y materias primas (`RecipeCostCalculator`).
    - Determinación del stock teórico disponible considerando los insumos cuello de botella de todos los niveles anidados (`calculateTheoreticalAvailableStock`).

---

## 5. Gestión Masiva de Inventario (Ajustes Multiproducto)

- [x] **Módulo / Acción de Ajustes Masivos de Inventario**
    - Acción `MassInventoryAdjustmentAction` ejecutada dentro de una transacción atómica para procesar múltiples materias primas y productos de forma simultánea.
    - Interfaz modal en Filament (`ListKardexMovements`) con tabla repetitiva para registrar conteos físicos, calcular diferencias automáticas (merma `negative_adjustment` o sobrante `positive_adjustment`) y asentar los movimientos Kardex en lote.

---

## 6. Internacionalización y Localización del Panel Administrativo

- [x] **Traducción Completa al Español del Dashboard y Panel de Admin**
    - Configuración regional en `config/app.php` con locale `es` y fallback `es`.
    - Traducción al español de todos los recursos Filament (Productos, Materias Primas, Categorías, Áreas, Mesas, Clientes, Movimientos Kardex, Tasas de Cambio).
    - Encabezados de tablas, formularios, selectores de estado, tooltips, modales y widgets analíticos del Dashboard en español.

---

## 7. Soporte Multi-moneda y Actualización Automática de Tasas (VES, USD, EUR)

- [x] **Gestión Multi-moneda con VES como Moneda Base por Defecto**
    - Configuración de **VES (Bolívares)** como moneda base del sistema, con soporte simultáneo para **USD ($)** y **EUR (€)** en costos, precios de venta, comanda y facturación.
    - Servicio `ExchangeRateService` para conversión bidireccional en tiempo real y visualización instantánea en el POS.
- [x] **Sincronización Automática de Tasas de Cambio cada 6 Horas**
    - Comando programado `php artisan currency:sync-rates` registrado en `routes/console.php` con frecuencia `everySixHours()`.
    - Integración con API de tipos de cambio oficiales con oráculo de contingencia local resiliente.
    - Tabla de auditoría histórica `exchange_rates` y recurso Filament `ExchangeRateResource` para consultar y administrar tasas vigentes.

---

## 8. Rentabilidad y Cálculo Automático de Ganancia

- [x] **Cálculo de Margen y Ganancia en Catálogo y Productos**
    - Cálculo automático en `RecipeCostCalculator`:
        - **Ganancia Bruta Monetaria:** $\text{Precio de Venta} - \text{Costo Unitario o CPP}$.
        - **Margen de Rentabilidad Porcentual (%):** $\frac{\text{Precio} - \text{Costo}}{\text{Precio}} \times 100$.
    - Columnas en la tabla Filament de Productos con insignias coloreadas:
        - 🟢 Verde: Margen óptimo ($\ge 60\%$)
        - 🟡 Amarillo: Margen moderado ($30\% - 59.9\%$)
        - 🔴 Rojo: Margen bajo o negativo ($< 30\%$)
    - Consideración dinámica del costo recalculado automáticamente en productos compuestos a partir de sus recetas BOM.

---

## 9. Precios Promocionales Temporales y Disponibilidad por Ventana de Tiempo

- [x] **Rebajas y Precios Especiales Temporales**
    - Campos `promotional_price`, `promo_starts_at` y `promo_ends_at` en el modelo `Product`.
    - Métodos `hasActivePromotion()` y `getEffectivePrice()` aplicados automáticamente en el POS y validados en `AddOrderItemAction`.
- [x] **Restricción de Venta por Franjas Horarias o Fechas Específicas**
    - Campos `available_from` y `available_to` para definir franjas horarias de disponibilidad (e.g. Desayunos de 07:00 a 11:00, Menú Ejecutivo de 12:00 a 15:00).
    - Método `isAvailableNow()` con visualización de estado en tarjetas del POS y bloqueo automático con mensaje descriptivo en `AddOrderItemAction`.

---

## 10. Métodos de Pago Extendidos y Reglas de Facturación Fiscal

- [x] **Nuevos Métodos de Pago Soportados**
    - Pasarelas registradas mediante patrón Strategy en `DomainServiceProvider`:
        - 💵 **Efectivo VES (`cash`)**
        - 💵 **Efectivo USD (`cash_usd`)** (con tasa oficial registrada y cálculo de cambio).
        - 💶 **Efectivo EUR (`cash_eur`)** (con tasa oficial registrada).
        - 📲 **Pago Móvil (`pago_movil`)**
        - 🛍️ **Cashea (`cashea`)**
        - 🪙 **Binance Pay (`binance_pay`)**
        - 💳 **Tarjeta de Débito/Crédito (`card`)**
        - 🏦 **Transferencia Bancaria (`transfer`)**
- [x] **Registro Obligatorio del ID de Operación / Referencia Bancaria**
    - Validación obligatoria de `operation_id` o `reference` en `ProcessPaymentAction` y estrategias para todos los pagos no en efectivo.
- [x] **Datos Fiscales del Cliente Obligatorios en Facturación**
    - Validación obligatoria de Nombre/Razón Social (`customer_name`) y Cédula/RIF (`customer_identification`) en `ProcessPaymentAction` y en el modal de cobro del POS.
    - Almacenamiento auditado en columnas fiscales de la tabla `invoices`.

---

## 11. Gestión Avanzada de Cuentas, Precuentas, Entregas y Clientes en POS

- [x] **Almacenamiento Persistente con ID para Cuentas y Precuentas**
    - Cuentas finales (`invoices`) y precuentas emitidas formalmente persistidas con ID numérico y código único. Creada tabla y modelo [`Prebill`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Prebill.php) con código `PRE-YYYYMMDD-XXXXXX`, desglose de subtotales, impuestos, total, conteo de ítems, snapshot en JSON y usuario emisor.
- [x] **Conservación de Estado de Mesa y Orden al Emitir Precuenta**
    - La emisión o impresión de precuenta en `PosController::prebill` almacena el registro `Prebill` y preserva la mesa en estado `occupied` y la orden en `active`. La mesa solo se libera y la orden se marca `paid` al cobrar.
- [x] **Acción en POS para Marcar Platillos Listos como Entregados**
    - Métodos `deliverItem` y `deliverAllReadyItems` en `PosController` junto a rutas `/pos/orders/{order}/items/{item}/deliver` y `/pos/orders/{order}/deliver-ready`.
    - Botones táctiles "✓ Entregar" individual y "✓ Entregar Todos" en la comanda del POS que actualizan el ítem a `delivered` con timestamp `delivered_at` y desactivan las alertas de campana.
- [x] **Búsqueda y Creación Rápida de Clientes al Abrir Mesa**
    - Campo de búsqueda en vivo por nombre o cédula/RIF en el modal de apertura de mesa del POS.
    - Formulario desplegable "＋ Crear nuevo cliente" con captura inmediata de Nombre, Cédula/RIF y Teléfono, persistido mediante `/pos/customers` o enviado en línea con `/pos/orders`.

---

## 12. Unificación de Catálogo, Restricción de Existencias, Auditoría de Órdenes y PIN POS

- [x] **Unificación de Productos y Materias Primas en un Solo Modelo (`Product`)**
    - Consolidar materias primas (`raw_material`), productos directos (`simple_product`) y recetas compuestas (`compound_product`) en la tabla `products` y el modelo unificado [`Product`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Product.php).
    - Migración para incorporar campos de insumos en `products` (`unit_of_measure`, `minimum_stock`, `average_cost`, `code`).
    - Modelo `Product` implementando `CostableInterface`, `StockableInterface`, `RecipeAwareInterface` y `SellableInterface`.
    - Compatibilidad polimórfica y retrocompatibilidad con `RawMaterial` extendiendo `Product` y mapeado al modelo unificado.
- [x] **Restricción de Edición Directa de Existencias (Solo Modificable vía Kardex)**
    - Bloquear la edición manual del campo `current_stock` en formularios de Filament una vez creado el producto/insumo (`disabled` en edición con texto de ayuda explicativo y sólo dehydrated en creación).
    - Garantizar que las existencias solo se alteren a través de transacciones formales del Kardex (`KardexService`: compras, ventas, mermas, ajustes físicos).
- [x] **Visualización Completa del Panel y Tabla de Órdenes en Filament**
    - Implementar columnas, badges de estado, relaciones y métricas en [`OrdersTable.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Orders/Tables/OrdersTable.php) y componentes en [`OrderForm.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Orders/Schemas/OrderForm.php).
    - Mostrar número de comanda, mesa (`diningTable.identifier`), mesero/responsable, cliente, estado (`active`, `billed`, `paid`, `cancelled`), conteo de ítems, conteo de precuentas emitidas, total en VES, fecha/hora de apertura y cierre, y filtros avanzados.
- [x] **Actualización de Filament con los Cambios Realizados en los TODOs**
    - Añadido recurso administrativo completo de Precuentas [`PrebillResource`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Prebills/PrebillResource.php) con tabla [`PrebillsTable`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Prebills/Tables/PrebillsTable.php) y formulario de auditoría para consultar precuentas emitidas, código `PRE-...`, montos, ítems y emisor.
    - Actualizado [`ProductsTable.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/Tables/ProductsTable.php) y [`ProductForm.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/Schemas/ProductForm.php) con columnas `unit_of_measure` y `minimum_stock` y filtros por tipo de inventario y estación.
- [x] **Corrección y Habilitación del Modal de PIN para Acceso a Mesas en POS**
    - Definidos los métodos `appendPinDigit(num)` y `backspacePin()` en el script de [`Pos/Index.vue`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/resources/js/pages/Pos/Index.vue).
    - Incluida la etiqueta `<meta name="csrf-token">` en [`app.blade.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/resources/views/app.blade.php) junto a lector de token `getCsrfToken()` con soporte de cookie XSRF para prevenir errores 419.
    - Implementada autorización con PIN extendida en [`PosController::verifyPin`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Http/Controllers/PosController.php) permitiendo tanto el PIN del usuario activo como el PIN de supervisores/administradores autorizados.

---

## 13. Flexibilidad Avanzada de Productos Compuestos y Gestión de Recetas en Filament

- [x] **Composición Multiproducto de Productos Compuestos (BOM Jerárquico)**
    - Un producto compuesto (`compound_product`) puede estar conformado simultáneamente por:
        - Otros productos compuestos (`compound_product`) como sub-recetas anidadas (ej. hamburguesas dentro de combos).
        - Productos directos/simples (`simple_product`) con stock propio (ej. refrescos embotellados).
        - Materias primas directas (`raw_material`) con control por unidad de medida e insumos base (ej. salsas de la casa, porciones de aderezos).
    - Cálculo del Costo Unitario de Producción ([`RecipeCostCalculator::calculateUnitCost`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Services/Inventory/RecipeCostCalculator.php)) recursivo con protección contra ciclos de referencia y agregación por factor de rendimiento.
    - Cálculo del Stock Teórico Disponible ([`Product::calculateTheoreticalAvailableStock`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Product.php)) identificando el cuello de botella más restrictivo considerando todos los niveles anidados, productos directos y materias primas.
    - Deducción recursiva de inventario en Kardex ([`DeductInventoryForOrderAction::deductItem`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Inventory/DeductInventoryForOrderAction.php)) al pagar órdenes, generando movimientos `sale_deduction` individuales para los insumos base y productos directos consumidos.
- [x] **Gestión Integral de Recetas (BOM) en Filament**
    - Implementación del Relation Manager [`RecipesRelationManager`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/RelationManagers/RecipesRelationManager.php) registrado en [`ProductResource`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/ProductResource.php).
    - Visualización condicional (`canViewForRecord`) exclusiva para productos de tipo compuesto (`compound_product`).
    - Formulario modal para agregar y editar ingredientes con selector predictivo que agrupa y detalla el tipo de ítem (`[Compuesto]`, `[Producto Directo]`, `[Materia Prima]`), SKU, costo unitario y unidad de medida, excluyendo el propio producto para prevenir auto-referencias.
    - Columnas en tabla con nombre del ingrediente, SKU, insignia del tipo de ítem, cantidad requerida, unidad de medida, factor de rendimiento/merma técnica, costo unitario y costo total aportado.
    - Recálculo automático instantáneo del costo del producto padre (`cost` y `average_cost`) tras crear, editar o eliminar ingredientes de la receta.
    - Columna indicadora `recipes_count` en [`ProductsTable.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/Tables/ProductsTable.php) mostrando la cantidad de insumos/sub-recetas que conforman cada producto compuesto.

---

## 14. Unidades de Medida, Moneda de Venta y Alícuotas de IVA por Producto

- [x] **Ampliación de Unidades de Medida en Formulario de Productos e Insumos**
    - Opciones estandarizadas en selector (`Select`) de [`ProductForm.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/Schemas/ProductForm.php) y [`RawMaterialForm.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/RawMaterials/Schemas/RawMaterialForm.php):
        - `unidad` (Unidad)
        - `gr` (Gramos)
        - `ml` (Mililitros)
        - `kg` (Kilogramos)
        - `l` (Litros)
        - `pza` (Pieza)
        - `porción` (Porción)
- [x] **Moneda de Venta por Producto y Previsualización Multimoneda Permanente**
    - Campo `currency` en el modelo [`Product`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Product.php) (`VES`, `USD`, `EUR`) para definir en qué divisa está fijado el precio nominal de venta del producto.
    - Métodos helper en el modelo para conversión en tiempo real mediante `ExchangeRateService`: `getPriceInCurrency()`, `getPriceVes()`, `getPriceUsd()`, `getPriceEur()`.
    - En la tabla de productos de Filament ([`ProductsTable.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/Tables/ProductsTable.php)), la columna de precio muestra la divisa nominal y un subtítulo con el desglose simultáneo en `Bs. X | $ Y | € Z`.
    - En el POS ([`Pos/Index.vue`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/resources/js/pages/Pos/Index.vue)), cada tarjeta de producto y el detalle de la comanda muestran siempre y simultáneamente los precios en las 3 monedas (Bolívares `Bs.`, Dólares `💵 $` y Euros `💶 €`), permitiendo al cajero cotizar y cobrar con claridad inmediata.
- [x] **Alícuota de IVA Específica por Producto y Aplicación Discriminada en Precuenta y Factura**
    - Campo `tax_rate` (porcentaje de alícuota tributaria) en el formulario de [`ProductForm.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/Schemas/ProductForm.php) con valor por defecto de 16.00% y soporte para productos exentos (0.00%) o con tasas reducidas.
    - Al agregar un producto a la comanda ([`AddOrderItemAction.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Orders/AddOrderItemAction.php)), se almacena en `order_items` la tasa `tax_rate` y el monto de impuesto calculado `tax` correspondiente a la línea.
    - [`CalculateOrderTotalsAction.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Orders/CalculateOrderTotalsAction.php) calcula el impuesto sumando las alícuotas discriminadas de cada ítem en lugar de aplicar un porcentaje global uniforme.
    - Tanto la precuenta formal ([`Prebill`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Prebill.php)) en `PosController::prebill` como la factura fiscal emitida ([`Invoice`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Invoice.php)) en `ProcessPaymentAction` conservan el desglose fiscal discriminado por ítem y el resumen de impuestos aplicado.

---

## 15. Operaciones Fundamentales del Kardex: Entradas, Salidas y Actualización de Totalidad

- [x] **Clasificación Estructural de Movimientos en el Modelo Kardex**
    - Constantes operativas maestras `OPERATION_ENTRY`, `OPERATION_EXIT`, `OPERATION_INVENTORY_UPDATE` en [`KardexMovement`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/KardexMovement.php).
    - Métodos helper `getOperationType()`, `getOperationLabel()`, `getMovementTypeLabel()`, `isEntry()`, `isExit()`, `isInventoryUpdate()` y scopes `scopeEntries()`, `scopeExits()`, `scopeInventoryUpdates()`.
- [x] **Casos de Uso en `KardexService` y `RecordKardexMovementAction`**
    - **Entradas (`recordEntry` / `executeEntry`)**: Aumentan existencias en inventario (`stock_before + quantity`), permiten registrar costo de compra o ingreso y recalculan el Costo Promedio Ponderado (CPP).
    - **Salidas (`recordExit` / `executeExit`)**: Disminuyen existencias (`stock_before - quantity`), soportan motivos de merma en almacén, merma en cocina o faltantes físicos, valuando la salida al CPP actual.
    - **Actualizar Totalidad del Inventario (`recordInventoryUpdate` / `executeUpdateTotalInventory`)**: Permite establecer directamente la existencia física total exacta contada en almacén ($S_{\text{nuevo}}$). Calcula automáticamente la discrepancia ($\Delta = S_{\text{nuevo}} - S_{\text{anterior}}$) y genera el movimiento de ajuste Kardex (positivo o negativo) dejando el stock sincronizado con el recuento.
- [x] **Formulario Interactivo e Inmutabilidad en Filament**
    - Formulario [`KardexMovementForm.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/KardexMovements/Schemas/KardexMovementForm.php) guiado por las 3 operaciones con previsualización en vivo del stock resultante y de las discrepancias.
    - [`CreateKardexMovement.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/KardexMovements/Pages/CreateKardexMovement.php) ejecuta la mutación atómica a través de `KardexService`, actualizando de forma obligatoria el `current_stock` del producto.
    - Tabla de auditoría [`KardexMovementsTable.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/KardexMovements/Tables/KardexMovementsTable.php) enriquecida con insignias de operación, motivo, cantidades con signo, flujo de stock (`stock_before ➔ stock_after`) y acción de vista [`ViewKardexMovement`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/KardexMovements/Pages/ViewKardexMovement.php), eliminando opciones de edición o eliminación directa para preservar la inmutabilidad contable.

---

## 16. Estandarización de Almacenamiento Entero Escalado por 100 (Céntimos) y Presentación Decimal

- [x] **Almacenamiento en Base de Datos como Enteros Multiplicados por 100**
    - Todas las columnas de valores monetarios, existencias, costos, tasas tributarias y factores que previamente utilizaban tipos flotantes/decimales se definen directamente como `bigInteger` en las migraciones maestras de la base de datos.
    - Los valores se persisten multiplicados por 100 (`(int) round($value * 100)`), garantizando precisión aritmética absoluta, libre de errores de redondeo de punto flotante de base binaria (patrón Martin Fowler _Money Pattern_ / integer cents).
- [x] **Cast Reutilizable de Eloquent ([`CentIntegerCast`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Casts/CentIntegerCast.php))**
    - **`set()`**: Toma el valor numérico/decimal recibido (ej. `165.50`) y lo almacena en SQL multiplicado por 100 como entero (`16550`).
    - **`get()`**: Recupera el entero desde la base de datos (ej. `16550`) y lo entrega a la aplicación dividido entre 100 formateado a 2 decimales (`round($value / 100, 2)` -> `165.50`).
    - Implementado en todos los modelos clave:
        - [`Product`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Product.php) y [`RawMaterial`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/RawMaterial.php): `price`, `cost`, `average_cost`, `promotional_price`, `current_stock`, `minimum_stock`, `tax_rate`.
        - [`Order`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Order.php): `subtotal`, `tax`, `discount`, `tip`, `total`.
        - [`OrderItem`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/OrderItem.php): `unit_price`, `subtotal`, `tax_rate`, `tax`.
        - [`Invoice`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Invoice.php): `subtotal`, `tax`, `tip`, `total`, `received_amount`, `change_amount`, `exchange_rate`.
        - [`CashShift`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/CashShift.php): `initial_amount`, `expected_cash`, `actual_cash`, `difference`.
        - [`CashMovement`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/CashMovement.php): `amount`.
        - [`Prebill`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Prebill.php): `subtotal`, `tax`, `total`.
        - [`KardexMovement`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/KardexMovement.php): `quantity`, `unit_cost`, `total_cost`, `stock_before`, `stock_after`.
        - [`ExchangeRate`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/ExchangeRate.php): `rate`.
        - [`Recipe`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Recipe.php): `quantity`, `yield_factor`.
- [x] **Compatibilidad en Acciones de Negocio y Widgets Filament**
    - En [`ProcessPaymentAction.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Billing/ProcessPaymentAction.php) y [`RecordCashMovementAction.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Actions/Shifts/RecordCashMovementAction.php), las actualizaciones de `expected_cash` se ejecutan a través de `$shift->update(...)` para preservar el cast escalado de Eloquent.
    - En los widgets de Filament ([`StatsOverviewWidget`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Widgets/StatsOverviewWidget.php), [`CategorySalesChartWidget`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Widgets/CategorySalesChartWidget.php), [`TopProductsTableWidget`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Widgets/TopProductsTableWidget.php)), las agregaciones crudas de SQL `SUM()` dividen entre 100 para presentar métricas exactas.
    - Validación con suite automatizada integral ([`DecimalToIntegerCastingTest.php`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/tests/Feature/DecimalToIntegerCastingTest.php)) comprobando tanto la lectura cruda de enteros (`DB::table(...)`) como el consumo de decimales en Eloquent y pruebas de integración (62 pruebas aprobadas).
