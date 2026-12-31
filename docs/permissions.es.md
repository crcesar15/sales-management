# Permisos de la aplicación

[English](permissions.en.md)

Un permiso autoriza una capacidad. Un rol agrupa permisos; su nombre no sustituye la comprobación de la capacidad. Un permiso tampoco anula las reglas de los registros, su historial ni el acceso a una tienda.

## Asignar y comprobar el acceso

1. Identifica la acción en [`PermissionsEnum`](../app/Enums/PermissionsEnum.php) y confirma que corresponde a las funciones de la persona.
2. Concede solo los permisos necesarios mediante el proceso autorizado de gestión de roles. Revisa los permisos actuales del rol antes de cambiarlo; no deduzcas las asignaciones reales a partir de los seeders o usuarios de ejemplo.
3. En un entorno desechable, comprueba la acción con un rol representativo y verifica que se deniega a una cuenta sin el permiso. Prueba las solicitudes directas web y API, no solo la visibilidad de los botones.

Laravel y Spatie aplican los permisos en controladores, solicitudes y políticas. Vue usa los permisos concedidos para mostrar las acciones disponibles. Ocultar un control no es una comprobación de autorización. Las respuestas de la API e Inertia también deben omitir u ocultar los campos que la cuenta no puede consultar.

## Catálogo de productos y variantes

Concede **`product.manage`** (`PRODUCTS_MANAGE`) para consultar, crear, configurar, eliminar y restaurar productos y variantes cuando corresponda. Incluye opciones, valores, imágenes, precios de venta, unidades, estados, políticas de inventario y la consulta del costo de existencias de la variante dentro del ámbito de tiendas autorizado. No requiere un permiso adicional de edición de inventario o de rentabilidad. Las protecciones históricas siguen vigentes y restaurar un producto no reactiva automáticamente sus variantes archivadas.

| Límite | Qué sigue separado |
| --- | --- |
| Catálogos auxiliares | Crear una marca, categoría o unidad base sigue requiriendo `brand.create`, `category.create` o `measurement_unit.create`, incluso desde los diálogos del formulario de producto. |
| Catálogo de proveedores | Consultar las ofertas de proveedores disponibles requiere `catalog.view`. Escribir ofertas requiere los permisos propios de ese catálogo; gestionar productos no los concede. |
| Inventario e informes | Los movimientos de existencias, las ubicaciones de inventario y los informes de rentabilidad conservan sus propios permisos. Consultar el costo de una variante no concede el informe de rentabilidad ni amplía su ámbito de tiendas. |
| Auditoría | Acceder al registro de actividad sigue requiriendo `activity_log.view`. |
| Selección de productos | Las ventas, las compras y otros selectores conservan sus reglas de acceso. Poder seleccionar un producto no autoriza a editar el catálogo ni a consultar sus costos. Los datos operativos autorizados por separado, como las ofertas de proveedores y el historial de precios de compra, conservan sus reglas de acceso. |

El rol de administrador existente recibe `product.manage` mediante el seeder de permisos. Esta es una regla de registro, no una revisión de las cuentas desplegadas. Los permisos anteriores `product.view`, `product.create`, `product.edit`, `product.delete` y `product.restore` no implican `product.manage`. No se actualiza automáticamente ningún rol personalizado.

**Ejemplo (solo datos de prueba):** Un rol personalizado con solo `product.manage` puede configurar una variante y consultar el costo de existencias autorizado. No puede crear una marca, editar una oferta de proveedor, mover existencias ni abrir el registro de actividad.

## Mantener los permisos

Al agregar o modificar un permiso, actualiza ambas versiones en el mismo cambio. Mantén equivalentes los identificadores, las capacidades y los límites de acceso. Sigue las [reglas de autorización](workflow/authorization.md) del repositorio para registrar y aplicar los permisos. Verifica los casos autorizados, denegados y no afectados antes de asignar el nuevo permiso fuera de los datos de prueba desechables.
