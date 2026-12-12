Genera plan para generar un sistema para un restaurante
guardalo en PLAN.md

# Tecnologias minimas

- laravel 13
- filament 5
- spatie/laravel-permission
- vuejs3 with inertia

# Posibles roles

- Administrador (acceso total)
- Mesero (crear ordenes, registrar clientes, ver monto total de la cuenta)
- Cajero (mesero + facturar, crear precuentas)
- Encargado (cajero + editar y borrar ordenes, agregar/editar productos, ajustar inventarios, imprimir reportes)
- Cocinero (ver ordenes relacionadas a cocina)
- Bartender (ver ordenes relacionadas a barra)

# tipo de elementos en inventario

- materia prima
- producto
- producto compuesto (su existencia depende de los elementos que la componen)

# Requerimientos funcionales minimos:

- modulo POS (point of sales)
- modulo KDS (kitchen display system) para cocina y barra de bebidas
- modulo de inventario aplicando principio kardex
- Se debe poder especificar la cantidad de areas y mesas del restaurante
- En filament se deben poder ver estadisticas por dia, semana, mes o por lapsos de tiempo arbitrarios
- Se deben cumplir los principios SOLID
