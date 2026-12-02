# Sistema Integral de Gestión para Restaurantes 🍽️📊

> Solución integral para la operación, control de inventario con Costo Promedio Ponderado (CPP), punto de venta táctil (POS), comanderas de cocina (KDS), gestión de turnos de caja con arqueo físico y Corte Z, control de acceso basado en roles (RBAC), soporte multi-moneda (VES, USD, EUR) y analítica de restaurantes, construida sobre **Laravel 13**, **Filament 5**, **Vue 3**, **Inertia.js v3** y **Tailwind CSS v4**, diseñada bajo principios de arquitectura **SOLID**.

---

## 🚀 Características Principales

### 1. Punto de Venta Táctil (POS) — Diseño Responsivo (Teléfono, Tablet y Escritorio)
- **Interfaz Adaptativa Multi-Dispositivo (`100dvh`):**
  - **Teléfonos (`< 640px`) y Tablets Verticales (`< 1024px`):** Barra de navegación táctil inferior (`🪑 Mesas`, `🍔 Menú / Carta`, `🧾 Comanda`) con contadores en vivo, barra flotante de resumen rápido de comanda (`Ver Comanda →`), menú desplegable de estaciones y modales estilo *bottom-sheet* adaptados al pulgar.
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
  - Alerta sonora de campana (Web Audio API) y badges parpadeantes sobre las mesas cuando los pedidos pasan a estado `ready` en Cocina o Bar.
  - Botones táctiles "✓ Entregar" individual y "✓ Entregar Todos" en la comanda del POS para marcar platillos listos como entregados (`delivered`), apagando las alertas del semáforo.
  - Sincronización reactiva sin refresco de página mediante `usePoll(4000)`.
- **Precuentas Persistentes Homologadas a la Factura Venezolana e Impresión Automática:**
  - Emisión formal de precuenta almacenada en base de datos (`prebills`) con ID único y código correlativo (`PRE-YYYYMMDD-XXXXXX`), manteniendo la mesa en `occupied` y la orden en `active`.
  - **Estructura Homologada a Factura SENIAT (Sin Validez Fiscal):** La precuenta comparte la misma estructura y campos de la factura venezolana (Datos Fiscales del Emisor con RIF y Domicilio, Datos del Cliente con Cédula/RIF y Domicilio Fiscal, renglones con indicador de alícuota `(G) 16%`, `(R) 8%`, `(E) 0%`, desglose de Monto Exento, Base Imponible por alícuota, IVA discriminado, Servicio/Propina, cálculo referencial de IGTF 3% y equivalencias BCV en USD y EUR), identificándose claramente con la leyenda **`"PRECUENTA - DOCUMENTO NO FISCAL / ESTE DOCUMENTO NO TIENE VALIDEZ FISCAL"`**.
  - **Impresión Automática en POS (`PrintService`):** Cada vez que se genera una precuenta (`/pos/orders/{order}/prebill`) o se factura una orden (`/pos/orders/{order}/charge`), el sistema dispara automáticamente la impresión de acuerdo con el método de impresión configurado en **Configuraciones** (`Setting::getInvoicePrintMethod()`, actualmente `pdf`), abriendo el documento PDF nativo (`/pos/prebills/{prebill}/print` y `/pos/invoices/{invoice}/print`) y desplegando el visor de impresión integrado en el POS.
- **Búsqueda y Creación Rápida de Clientes al Abrir Mesa:**
  - Buscador reactivo por nombre o cédula/RIF en el modal de apertura de mesa, con formulario integrado para registrar nuevos clientes al instante.
- **Seguridad por PIN Táctil:**
  - Teclado numérico táctil que exige el código PIN del usuario (`pin_code`) para consultar el desglose de cuentas de mesas ocupadas.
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
  - **Precios de Productos con IVA Incluido:** Los precios configurados en el catálogo de productos ya tienen incluido el IVA, por lo que al calcular el total de la comanda y de la factura **no se vuelve a sumar el IVA**, y en la factura y precuenta se discrimina claramente **cuánto del total corresponde a IVA** (`tax`) y cuál es la **Base Imponible sin IVA** (`taxable_base = subtotal - tax`).
  - **Datos del Emisor:** Razón Social (`issuer_business_name`), RIF (`issuer_rif`), Domicilio Fiscal (`issuer_address`), Teléfono (`issuer_phone`), Serial de Máquina Fiscal (`fiscal_machine_serial`) y Providencia Administrativa SENIAT (`seniat_providence`), administrables desde `/admin/settings`.
  - **Identificación del Documento Fiscal:** Denominación `"FACTURA"`, Número de Factura (`invoice_number`), Número de Control Fiscal consecutivo (`control_number`, formato `00-00000001`), Condición de Operación (`contado`) y Fecha/Hora de Emisión.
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
- Métricas analíticas con filtros temporales interactivos (*Hoy*, *Ayer*, *Esta Semana*, *Este Mes*, o *Rango Arbitrario de Fechas*).

### 8. Precisión Aritmética Absoluta (*Money Pattern*)
- **Almacenamiento en Céntimos Enteros ($\times 100$):** Todas las columnas monetarias (precios, costos, subtotales, impuestos, propinas, totales, arqueos), existencias de inventario, alícuotas tributarias y tasas de cambio se definen como `bigInteger` en la base de datos y se almacenan multiplicadas por 100 para erradicar errores de redondeo de punto flotante.
- **Cast Transparente de Eloquent ([`CentIntegerCast`](file:///C:/Users/Gabriel/Documents/Projs/restaurant/app/Casts/CentIntegerCast.php)):** La aplicación, APIs, controladores, componentes Vue y formularios Filament consumen y presentan los valores automáticamente divididos entre 100 con exactitud a 2 decimales ($165.50 \leftrightarrow 16550$).

---

## 👥 Cuentas de Acceso y Roles (RBAC)

La base de datos se inicializa con las siguientes cuentas de prueba:

| Rol | Correo Electrónico | Contraseña | PIN POS | Módulos y Estaciones Permitidas |
| :--- | :--- | :--- | :--- | :--- |
| **Administrador** | `admin@restaurant.com` | `password` | `1111` | Acceso Total: POS, KDS Cocina, KDS Bar, Caja y Panel `/admin` |
| **Encargado** | `encargado@restaurant.com` | `password` | `2222` | Supervisión Operativa: POS, KDS Cocina, KDS Bar, Caja y Panel `/admin` |
| **Cajero** | `cajero@restaurant.com` | `password` | `3333` | `/pos`, Gestión de Turnos de Caja (`/cashier/shift/*`), Precuentas y Cobro |
| **Mesero** | `mesero@restaurant.com` | `password` | `4444` | Exclusivo `/pos` (Apertura de mesas, comanda y pedidos) |
| **Cocinero** | `cocinero@restaurant.com` | `password` | `5555` | Exclusivo `/kds/kitchen` (KDS Cocina Caliente) |
| **Bartender** | `bartender@restaurant.com` | `password` | `6666` | Exclusivo `/kds/bar` (KDS Bar & Bebidas) |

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

### 5. Ejecución de la Suite de Pruebas
```bash
php artisan test --compact
```
> **Estado:** 74 pruebas unitarias y de integración pasando al 100% (586 aserciones).

---

## 🏛️ Arquitectura de Código

```
app/
├── Actions/                  # Casos de uso atómicos de dominio
│   ├── Billing/              # Liquidación de órdenes y facturación fiscal
│   ├── Inventory/            # Deducción recursiva y ajuste masivo de inventario directo
│   ├── Orders/               # Ciclo de vida, ventanas horarias, promociones y comanda
│   └── Shifts/               # Apertura, movimientos manuales, balance y cierre Corte Z
├── Contracts/                # Interfaces segregadas (LSP & ISP)
│   ├── Billing/              # PaymentGatewayStrategyInterface
│   ├── Inventory/            # StockableInterface, CostableInterface, RecipeAwareInterface
│   └── Orders/               # SellableInterface
├── Services/                 # Servicios de infraestructura y cálculos
│   ├── Billing/              # PaymentGatewayRegistry y 8 Estrategias de Cobro
│   ├── Currency/             # ExchangeRateService (VES, USD, EUR)
│   ├── Inventory/            # RecipeCostCalculator
│   └── Printing/             # PrintService (Impresión automática PDF de precuentas y facturas)
├── Filament/                 # Recursos administrativos y Dashboard en español
├── Http/Controllers/         # Controladores livianos para POS, KDS y Caja
├── Http/Middleware/          # EnsureModuleAccess (Segmentación estricta por estación)
└── Models/                   # Modelos con casts y relaciones Eloquent optimizadas
```
# restaurante
