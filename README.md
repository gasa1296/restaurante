# Sistema Integral de Gestión para Restaurantes 🍽️📊

> Solución integral para la operación, control de inventario con Costo Promedio Ponderado (CPP), punto de venta táctil (POS), comanderas de cocina (KDS), gestión de turnos de caja con arqueo físico y Corte Z, control de acceso basado en roles (RBAC), soporte multi-moneda (VES, USD, EUR) y analítica de restaurantes, construida sobre **Laravel 13**, **Filament 5**, **Vue 3**, **Inertia.js v3** y **Tailwind CSS v4**, diseñada bajo principios de arquitectura **SOLID**.

---

## 🚀 Características Principales

### 1. Punto de Venta Táctil (POS) — Diseño Responsivo (Teléfono, Tablet y Escritorio)

- **Interfaz Adaptativa Multi-Dispositivo (`100dvh`):**
    - **Teléfonos (`< 640px`) y Tablets Verticales (`< 1024px`):** Barra de navegación táctil inferior (`🪑 Mesas`, `🍔 Menú / Carta`, `🧾 Comanda`) con contadores en vivo, barra flotante de resumen rápido de comanda (`Ver Comanda →`), menú desplegable de estaciones y modales estilo _bottom-sheet_ adaptados al pulgar.
    - **Tablets Horizontales y Monitores (`>= 1024px`):** Vista dividida de alta densidad con plano de mesas colapsable (`🔼 Ocultar Plano` / `🔽 Mostrar Plano`) para maximizar el espacio del catálogo cuando se toma pedido.
- **Plano de Mesas Interactivo:** Visualización y gestión táctil organizada por áreas (Salón Principal, Terraza, Barra, Zona VIP) en grilla adaptativa (`2` a `6` columnas) con botones rápidos `＋ Menú` y `🧾 Cuenta` en cada mesa ocupada.
- **Catálogo con Filtro Global `"✨ Todos"` y Buscador Instantáneo:** Búsqueda transversal en todas las categorías y tarjetas de producto táctiles con precios simultáneos en `VES`, `USD` y `EUR`.
- **Semáforo de Mesas en Tiempo Real:** Estados visuales diferenciados:
    - 🟢 **Disponible**
    - 🔴 **Ocupada**
    - 🟡 **Cuenta Solicitada (Pre-cuenta)**
    - ⚪ **Por Limpiar**
    - 🟣 **Reservada**
- **Notificaciones y Entrega en Tiempo Real para Mesoneros:**
    - Alerta sonora de campana mediante `AudioContext` singleton (`useAudioChime.ts`, sin fuga de recursos) y badges parpadeantes sobre las mesas cuando los pedidos pasan a estado `ready` en Cocina o Bar.
    - Botones táctiles "✓ Entregar" individual y "✓ Entregar Todos" en la comanda del POS para marcar platillos listos como entregados (`delivered`), apagando las alertas del semáforo.
    - Notificaciones no bloqueantes (`useToast.ts` / `ToastContainer.vue`) y confirmaciones en línea en reemplazo de `window.alert()` / `window.confirm()`.
    - Sincronización reactiva optimizada mediante recarga parcial `usePoll(4000, { only: ['areas', 'has_open_shift'] })`.
- **Precuentas Persistentes Homologadas a la Factura Venezolana e Impresión Automática:**
    - Emisión formal de precuenta almacenada en base de datos (`prebills`) con ID único y código correlativo (`PRE-YYYYMMDD-XXXXXX`), manteniendo la mesa en `occupied` y la orden en `active`.
    - **Estructura Homologada a Factura SENIAT (Sin Validez Fiscal):** La precuenta comparte la misma estructura y campos de la factura venezolana (Datos Fiscales del Emisor con RIF y Domicilio, Datos del Cliente con Cédula/RIF y Domicilio Fiscal, renglones con indicador de alícuota `(G) 16%`, `(R) 8%`, `(E) 0%`, desglose de Monto Exento, Base Imponible por alícuota, IVA discriminado, Servicio/Propina, cálculo referencial de IGTF 3% y equivalencias BCV en USD y EUR), identificándose claramente con la leyenda **`"PRECUENTA - DOCUMENTO NO FISCAL / ESTE DOCUMENTO NO TIENE VALIDEZ FISCAL"`**.
    - **Impresión Automática en POS (`PrintService`):** Cada vez que se genera una precuenta (`/pos/orders/{order}/prebill`) o se factura una orden (`/pos/orders/{order}/charge`), el sistema dispara automáticamente la impresión de acuerdo con el método de impresión configurado en **Configuraciones** (`Setting::getInvoicePrintMethod()`, actualmente `pdf`), abriendo el documento PDF nativo (`/pos/prebills/{prebill}/print` y `/pos/invoices/{invoice}/print`) y desplegando el visor de impresión integrado en el POS.
- **Búsqueda Remota y Creación Rápida de Clientes al Abrir Mesa:**
    - Buscador reactivo con consulta remota (`GET /pos/customers/search`) por nombre, cédula/RIF o teléfono en el modal de apertura de mesa, con formulario integrado para registrar nuevos clientes al instante sin mutar props.
- **Seguridad por PIN Táctil Endurecida:**
    - Teclado numérico táctil que verifica el `pin_code` almacenado con hash criptográfico (`bcrypt` vía cast `'hashed'` y oculto con `#[Hidden]`), con limitación de tasa (`throttle:pos-pin`, 5 intentos/min) y validación de usuarios activos.
- **Restricción de Operaciones por Rol:**
    - Mesoneros pueden crear comandas y agregar platillos, pero están restringidos de emitir precuentas y facturar/cobrar órdenes.
    - Emisión de precuentas y cobro reservado para Cajeros y Administradores.
- **Precios Promocionales y Ventanas Horarias:**
    - Aplicación automática de precios de oferta dentro de periodos promocionales (`promotional_price`).
    - Restricción de venta de productos fuera de su horario de disponibilidad (e.g. Desayunos de 07:00 a 11:00).
- **Soporte Multi-moneda en Vivo:**
    - Moneda base en **Bolívares (VES)** con conversión y despliegue instantáneo en **USD ($)** y **EUR (€)** según la tasa oficial vigente, visible tanto en escritorio como en barra compacta móvil.

### 2. Kitchen Display System (KDS) — Optimizado para Teléfono, Tablet y Monitores

- **Estaciones Independientes Protegidas por Rol:**
    - 🍳 **Cocina Caliente:** `/kds/kitchen` (exclusivo para Cocineros y Administradores).
    - 🍸 **Bar & Bebidas:** `/kds/bar` (exclusivo para Bartenders y Administradores).
- **Filtros Rápidos Táctiles y Barra de Progreso por Comanda:**
    - Pestañas interactivas con contadores en tiempo real (`📋 Todas`, `🔥 En Fuego` / `🍹 Preparando`, `⚠️ Demora / Críticas`) para filtrar comandas desde teléfonos o tablets.
    - Barra de progreso visual e indicador `listos / total` en el encabezado de cada tarjeta KDS.
- **Semáforo SLA de Tiempos:**
    - 🟢 **A Tiempo:** `<10 min` (Cocina) / `<8 min` (Bar).
    - 🟡 **Demorado:** `10 - 20 min` (Cocina) / `8 - 15 min` (Bar).
    - 🔴 **Crítico (Parpadeante):** `>20 min` (Cocina) / `>15 min` (Bar).
- **Gestión Táctil de Comandas:** Filas de platillos completamente táctiles (`@click` en toda la fila o botón de estado) para avanzar `Pendiente` ➔ `Preparando` ➔ `Listo` y botón **BUMP TICKET** para despachar la comanda completa.
- **Alerta Auditiva Sintetizada:** Emisión sonora inmediata ante nuevas comandas despachadas desde el POS.

### 3. Módulo de Turnos de Caja (Cash Management)

- **Apertura de Caja:** Registro del fondo inicial en efectivo (`initial_amount`).
- **Movimientos Manuales:** Registro de ingresos y egresos de efectivo con motivo y usuario responsable.
- **Balance Esperado Dinámico:** Cálculo automático del efectivo esperado:
  $$\text{Efectivo Esperado} = \text{Fondo Inicial} + \text{Ventas en Efectivo} + \text{Entradas Manuales} - \text{Salidas Manuales}$$
- **Cierre y Arqueo Físico:** Captura del efectivo real contado, cálculo inmediato del descuadre (sobrante o faltante) y observaciones del cajero.
- **Reporte de Turno (Corte Z):** Resumen consolidado con ventas brutas, impuestos, propinas y desglose discriminado por cada método de pago.

### 4. Inventario Continuo y Modelo Unificado de Catálogo

- **Modelo Unificado de Productos e Insumos (`Product`):**
    - Unificación de materias primas (`raw_material`), productos directos (`simple_product`) y recetas compuestas (`compound_product`) en la tabla unificada `products` y el modelo [`Product`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Product.php).
    - Manejo de **unidades de medida extendidas** (`unidad`, `gr`, `ml`, `kg`, `l`, `pza`, `porción`) y `minimum_stock` (alerta de reposición) directamente en el catálogo.
    - **Moneda de Venta por Producto y Previsualización Multimoneda:** Fijación de precio nominal en `VES`, `USD` o `EUR`. El cajero en el POS y el administrador en Filament visualizan simultáneamente los precios en las 3 divisas (`Bs.`, `💵 $`, `💶 €`).
    - **Actualización de Existencias Exclusiva para Administrador y Encargado:** El módulo Kardex ha sido completamente eliminado del sistema (base de datos, modelos, servicios y panel administrativo); la gestión de inventario y existencias se realiza de forma directa mediante `StockableInterface::updateStock()`. Únicamente los usuarios con rol **Administrador (`admin`)** y **Encargado (`manager`)** están autorizados para actualizar la existencia (`current_stock`) de cada producto directamente desde el formulario de edición ([`ProductForm`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/Schemas/ProductForm.php)) o mediante la acción rápida **Actualizar Existencia** en la tabla de productos ([`ProductsTable`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/Tables/ProductsTable.php)).
- **Venta Directa de Productos Simples:** Los productos de inventario simple (`simple_product`) o insumos directos gestionan y descuentan sus existencias directamente al liquidarse la orden sin requerir recetas BOM intermedias ni campos ajenos de vinculación (`raw_material_id` eliminado).
- **Productos Compuestos Multiproducto y Recetas Jerárquicas (BOM Flexible):**
    - Un producto compuesto puede estar conformado simultáneamente por:
        - Otros productos compuestos (`compound_product`) como sub-recetas anidadas (ej. hamburguesas dentro de combos).
        - Productos directos / simples (`simple_product`) con stock propio (ej. latas de refresco).
        - Materias primas directas (`raw_material`) con control por unidad de medida (ej. salsas de la casa, porciones).
    - **Gestión Visual de Recetas en Filament ([`RecipesRelationManager`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Products/RelationManagers/RecipesRelationManager.php)):**
        - Pestaña interactiva de "Receta / BOM" al editar productos compuestos.
        - Selector predictivo categorizado para agregar insumos de cualquier tipo (compuestos, simples, materias primas).
        - Recálculo automático instantáneo del costo del platillo tras crear, modificar o eliminar ingredientes.
        - Columna indicadora de cantidad de ingredientes en la tabla de productos.
    - Deducción recursiva y en cascada de los insumos base y productos simples al liquidar la orden.
    - Cálculo automático del costo unitario agregado con protección contra referencias circulares y cálculo del stock teórico cuello de botella.
- **Rentabilidad y Márgenes en Filament:**
    - Cálculo automático de ganancia monetaria y margen porcentual con semáforo de color (Verde $\ge 60\%$, Amarillo $30-59\%$, Rojo $<30\%$).

### 5. Pasarelas de Pago Extendidas, Facturación Fiscal y Pagos Múltiples (Pago Mixto)

- **Múltiples Métodos de Pago al Facturar (Pago Mixto / Split Payment):**
    - Selector interactivo en el modal de cobro del POS: pestañas **`💳 Pago Único`** y **`🔀 Múltiples Métodos (Pago Mixto)`**.
    - Permite combinar libremente cualquier método de pago disponible (ej. parte en Efectivo Bs., parte en Efectivo USD, y el resto con Pago Móvil o Tarjeta) para liquidar una misma factura.
    - Asignación dinámica de líneas de pago con botón inteligente **`Asignar Restante`** para cuadrar la cuenta con un solo clic.
    - Soporte de divisas extranjeras en cada línea (`cash_usd`, `cash_eur`) con conversión automática según la tasa de cambio vigente y control de cambio/vuelto por billetes recibidos.
    - Barra de estado en tiempo real que indica si la orden está cubierta al 100%, si falta dinero por asignar o si se supera el monto total.
    - Validación estricta que exige ID de Operación / Referencia para cada método electrónico individualmente.
    - Desglose detallado impreso en la factura fiscal física y digital (PDF), reflejando cada método, monto y referencia.
    - Contabilización precisa en el Arqueo de Caja y reporte Corte Z (`GetShiftSummaryAction`), atribuyendo a la caja física exclusivamente las porciones pagadas en efectivo.
- **8 Métodos de Pago Soportados (Patrón Strategy):**
    - 💵 **Efectivo VES (`cash`)**
    - 💵 **Efectivo USD (`cash_usd`)** (con cálculo de vuelto en VES o USD según tasa de cambio).
    - 💶 **Efectivo EUR (`cash_eur`)**
    - 📲 **Pago Móvil (`pago_movil`)**
    - 🛍️ **Cashea (`cashea`)**
    - 🪙 **Binance Pay (`binance_pay`)**
    - 💳 **Tarjeta Débito/Crédito (`card`)**
    - 🏦 **Transferencia Bancaria (`transfer`)**
    - 🔀 **Pago Mixto / Múltiple (`split`)**
- **Cumplimiento Fiscal Venezolano (SENIAT — Providencia SNAT/2011/00071, SNAT/2024/000102, LIVA e IGTF):**
    - **Extracción Legal LIVA de Precios con IVA Incluido (`TaxCalculationService`):** Los precios configurados en el catálogo de productos ya incluyen el IVA, por lo que el sistema extrae la base imponible neta y el impuesto mediante la fórmula legal $\text{Base} = \text{round}(\text{Subtotal} / (1 + r / 100), 2)$ e $\text{IVA} = \text{round}(\text{Subtotal} - \text{Base}, 2)$ con ajuste proporcional de descuentos, discriminando claramente **cuánto del total corresponde a IVA** (`tax`) y cuál es la **Base Imponible sin IVA** (`taxable_base`).
    - **Datos del Emisor:** Razón Social (`issuer_business_name`), RIF (`issuer_rif`), Domicilio Fiscal (`issuer_address`), Teléfono (`issuer_phone`), Serial de Máquina Fiscal (`fiscal_machine_serial`) y Providencia Administrativa SENIAT (`seniat_providence`), administrables exclusivamente con permiso `settings.manage` desde `/admin/settings`.
    - **Identificación del Documento Fiscal y Numeración Atómica (`FiscalDocumentService`):** Denominación `"FACTURA"`, Número de Factura (`invoice_number`), Número de Control Fiscal consecutivo generado atómicamente mediante tabla `fiscal_sequences` con bloqueo `lockForUpdate()` (`control_number`, formato `00-00000001`), Condición de Operación (`contado`) y Fecha/Hora de Emisión.
    - **Integridad Referencial Fiscal:** Las llaves foráneas `invoices.order_id` y `prebills.order_id` aplican `restrictOnDelete()` y las políticas (`OrderPolicy`, `InvoicePolicy`, `PrebillPolicy`) bloquean edición o borrado de órdenes pagadas y documentos fiscales.
    - **Datos Fiscales del Adquiriente (Cliente):** Nombre o Razón Social (`customer_name`), Cédula/RIF/Pasaporte (`customer_identification`), Domicilio Fiscal (`customer_address`) y Teléfono (`customer_phone`).
    - **Alícuota de IVA Discriminada por Renglón:** Configuración tributaria por ítem (`(G)` General 16%, `(R)` Reducida 8%, `(E)` Exento 0%). El sistema calcula y discrimina Monto Exento (`exempt_amount`), Base Imponible sin IVA General 16%, IVA incluido 16%, Base Imponible sin IVA Reducida 8%, IVA incluido 8%, Base Imponible Total (`taxable_base`), Servicio/Propina (`tip`), e **IGTF (3%)** sobre pagos recibidos en divisas extranjeras (`igtf_amount`), junto con las tasas oficiales de referencia BCV (USD y EUR).
- **ID de Operación / Referencia:** Registro obligatorio del folio de transacción para todos los pagos no en efectivo.

### 6. Sincronización Automática de Tasas de Cambio

- **Comando Programado:** `php artisan currency:sync-rates` ejecutado automáticamente cada 6 horas (`everySixHours()`).
- Obtención de tasas oficiales USD y EUR con oráculo local de contingencia y registro histórico de auditoría en la tabla `exchange_rates`.

### 7. Panel Administrativo Filament 5 en Español y Módulo de Configuraciones

- **Ruta:** `/admin`
- Totalmente localizado al español (recursos, formularios, encabezados de tablas, filtros y widgets analíticos).
- **Módulo de Configuraciones ([`ManageSettings`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Pages/ManageSettings.php) / [`Setting`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Models/Setting.php)):**
    - Ruta: `/admin/settings` bajo el grupo **Ajustes & Configuración**.
    - Administración centralizada de los **Datos Fiscales del Emisor (SENIAT - Venezuela)** (Razón Social, RIF, Domicilio Fiscal, Teléfono, Serial de Máquina Fiscal y Providencia SENIAT), así como del **Método de Impresión de Facturas** (`invoice_print_method`) y **Método de Impresión de Reportes** (`report_print_method`).
- **Panel de Órdenes Completo:** Consulta detallada de comandas con mesas, meseros, clientes, insignias de estado, conteo de ítems, conteo de precuentas emitidas y filtros relacionales.
- **Recurso de Precuentas ([`PrebillResource`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Prebills/PrebillResource.php)):** Auditoría administrativa inmutable de todas las precuentas emitidas con la misma estructura de desglose tributario venezolano, cliente, emisor, renglones y botón de reimpresión PDF.
- **Recurso de Facturas y Comprobantes Fiscales ([`InvoiceResource`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Filament/Resources/Invoices/InvoiceResource.php)):**
    - **Visualización Completa:** Tabla enriquecida con N° Factura, N° Control Fiscal (`00-XXXXXXXX`), código de comanda, mesa, cliente, cédula/RIF, insignia del método de pago, monto exento, base imponible, IVA, propina, IGTF (3%) y total facturado en VES.
    - **Detalle Fiscal Inmutable:** Formulario en modo solo lectura con datos del emisor SENIAT, datos fiscales del cliente, cuadro resumen tributario (Exento, Base G 16%, IVA 16%, Base R 8%, IVA 8%, IGTF 3%, equivalencias BCV), conciliación de pago, desglose de pagos mixtos (`split`) y tabla de renglones con indicador `(G)/(R)/(E)`.
    - **Inmutabilidad Tributaria Estricta:** Bloqueo absoluto de creación manual, edición y eliminación de comprobantes (`canCreate = false`, `canEdit = false`, `canDelete = false`, `canDeleteAny = false`) tanto en Facturas como en Precuentas.
    - **Reimpresión Directa en PDF:** Botón de acción en tabla y encabezado de detalle para imprimir o descargar el comprobante fiscal oficial o la precuenta.
- Métricas analíticas con filtros temporales interactivos (_Hoy_, _Ayer_, _Esta Semana_, _Este Mes_, o _Rango Arbitrario de Fechas_).

### 8. Precisión Aritmética Absoluta (_Money Pattern_ & Precisión 4 Decimales)

- **Almacenamiento Monetario en Céntimos Enteros ($\times 100$ — [`CentIntegerCast`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Casts/CentIntegerCast.php)):** Todas las columnas monetarias (precios, subtotales, impuestos, propinas, totales, arqueos, alícuotas) se almacenan como enteros `bigInteger` multiplicados por 100 ($165.50 \leftrightarrow 16550$).
- **Almacenamiento de Alta Precisión a 4 Decimales ($\times 10000$ — [`ScaledIntegerCast`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Casts/ScaledIntegerCast.php)):** Las cantidades de recetas/BOM (`recipes.quantity`, `recipes.yield_factor`), existencias y costos unitarios (`products.cost`, `average_cost`, `current_stock`, `minimum_stock`) y tasas cambiarias BCV (`exchange_rates.rate`, `invoices.exchange_rate`, `prebills.exchange_rate`) se almacenan multiplicadas por 10,000 ($0.0040\,\text{kg} \leftrightarrow 40$, $45.6789\,\text{Bs/USD} \leftrightarrow 456789$) para eliminar pérdidas de precisión en especias, gramajes finos y tasas BCV.

### 9. Seguridad, Control de Acceso (RBAC + Policies) y Calidad Continua (CI)

- **Defensa en Profundidad:** 11 Eloquent Policies (`app/Policies/`), 9 `FormRequest` dedicados (`app/Http/Requests/`), autorización por estación en mutaciones KDS, permiso `pos.modify-sent-order` para eliminar ítems ya despachados, `inventory.adjust-stock` para existencias, `settings.manage` exclusivo para configuraciones fiscales y protección anti-XSS / anti-inyección PDF / anti-path traversal.
- **Anti-N+1 y Caché:** `Model::preventLazyLoading(! app()->isProduction())` activo en desarrollo/pruebas, eager loading completo en POS y Filament, y caché con invalidación automática en `Setting` y `ExchangeRateService` (preservando tasas válidas ante caídas de API externa).

---

## 👥 Cuentas de Acceso y Roles (RBAC)

La base de datos se inicializa con las siguientes cuentas de prueba:

| Rol               | Correo Electrónico         | Contraseña | PIN POS | Módulos y Estaciones Permitidas                                            |
| :---------------- | :------------------------- | :--------- | :------ | :------------------------------------------------------------------------- |
| **Administrador** | `admin@restaurant.com`     | `password` | `1111`  | Acceso Total: POS, KDS Cocina, KDS Bar, Caja y Panel `/admin`              |
| **Encargado**     | `encargado@restaurant.com` | `password` | `2222`  | Supervisión Operativa: POS, KDS Cocina, KDS Bar, Caja y Panel `/admin`     |
| **Cajero**        | `cajero@restaurant.com`    | `password` | `3333`  | `/pos`, Gestión de Turnos de Caja (`/cashier/shift/*`), Precuentas y Cobro |
| **Mesero**        | `mesero@restaurant.com`    | `password` | `4444`  | Exclusivo `/pos` (Apertura de mesas, comanda y pedidos)                    |
| **Cocinero**      | `cocinero@restaurant.com`  | `password` | `5555`  | Exclusivo `/kds/kitchen` (KDS Cocina Caliente)                             |
| **Bartender**     | `bartender@restaurant.com` | `password` | `6666`  | Exclusivo `/kds/bar` (KDS Bar & Bebidas)                                   |

---

## ⚙️ Instalación y Puesta en Marcha

### 1. Requisitos Previos

- **PHP 8.2+** con extensiones `pdo_sqlite`, `curl`, `mbstring`, `intl`.
- **Composer**.
- **Node.js 18+** y **npm**.

### 2. Pasos de Instalación

```bash
# 1. Clonar el repositorio
git clone <url-del-repositorio>
cd restaurant

# 2. Instalar dependencias backend
composer install

# 3. Configurar variables de entorno
cp .env.example .env
php artisan key:generate

# 4. Ejecutar migraciones y sembrar datos de prueba
php artisan migrate:fresh --seed

# 5. Instalar dependencias frontend y compilar
npm install
npm run build
```

### 3. Ejecución del Servidor

```bash
# Iniciar servidor de desarrollo Laravel
php artisan serve

# O iniciar con Vite en modo reactivo
npm run dev
```

### 4. Sincronización Manual de Tasas de Cambio

```bash
php artisan currency:sync-rates
```

### 5. Ejecución de la Suite de Pruebas y Pipeline CI

```bash
# Ejecutar suite completa de pruebas Pest
php artisan test --compact

# Ejecutar verificación integral de CI (vp check, vue-tsc, Pint, PHPStan nivel 7 y Pest)
composer ci:check
```

> **Estado:** 87 pruebas unitarias y de integración pasando al 100% (675 aserciones), PHPStan nivel 7 con 0 errores, `vue-tsc` con 0 errores, `vp check` sin advertencias y 0 vulnerabilidades en dependencias de producción (`npm audit --omit=dev`).

---

## 🏛️ Arquitectura de Código

```
app/
├── Actions/                  # Casos de uso atómicos con bloqueos transaccionales (lockForUpdate)
│   ├── Billing/              # Liquidación de órdenes y facturación fiscal
│   ├── Inventory/            # Deducción recursiva y ajuste masivo de inventario directo
│   ├── Orders/               # Ciclo de vida, ventanas horarias, promociones y comanda
│   └── Shifts/               # Apertura, movimientos manuales, balance y cierre Corte Z
├── Casts/                    # CentIntegerCast (x100) y ScaledIntegerCast (x10000)
├── Contracts/                # Interfaces segregadas (LSP, ISP y DIP)
│   ├── Billing/              # PaymentGatewayStrategyInterface
│   ├── Inventory/            # StockableInterface, CostableInterface, RecipeAwareInterface
│   ├── Kds/                  # KdsBroadcasterInterface
│   ├── Orders/               # SellableInterface
│   └── Printing/             # PrintDriverInterface
├── Data/                     # DTOs fuertemente tipados (PaymentResult)
├── Policies/                 # 11 Eloquent Policies (RBAC + inmutabilidad fiscal)
├── Services/                 # Servicios de dominio e infraestructura
│   ├── Billing/              # TaxCalculationService, FiscalDocumentService, PaymentGatewayRegistry y Estrategias
│   ├── Catalog/              # CatalogImportService, CatalogJsonParser, CatalogExporter
│   ├── Currency/             # ExchangeRateService (VES, USD, EUR con caché y resiliencia offline)
│   ├── Inventory/            # RecipeCostCalculator (conversión VES para márgenes reales)
│   └── Printing/             # PrintService y Drivers/PdfPrintDriver (sanitización PDF)
├── Filament/                 # Recursos administrativos, acciones seguras y Dashboard analítico en español
├── Http/
│   ├── Controllers/          # Controladores delgados con DI (Auth, POS, KDS, CashShift)
│   ├── Middleware/           # EnsureModuleAccess, HandleInertiaRequests (DTO seguro)
│   └── Requests/             # FormRequests dedicados (Pos/, Kds/, Cashier/)
└── Models/                   # Modelos con casts escalados, FiscalSequence y relaciones eager-loadable

resources/js/
├── components/
│   ├── kds/                  # KdsStationBoard.vue (tablero unificado Cocina/Bar)
│   └── pos/                  # 10 componentes modulares (PosHeader, FloorMap, ProductCatalog, OrderTicket, Modals, ToastContainer)
├── composables/              # useAudioChime.ts (singleton), useToast.ts
├── pages/                    # Páginas Inertia delgadas (Auth/Login, Pos/Index, Kds/Kitchen, Kds/Bar)
└── types/                    # Interfaces TypeScript compartidas (pos.ts)
```
