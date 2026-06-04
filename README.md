# FloorMap – Plugin GLPI

Plugin para visualizar de forma gráfica la distribución de un centro educativo mediante **planos interactivos**.

## Requisitos

| Componente | Versión mínima |
|---|---|
| GLPI | 11.0 |
| PHP | 8.1 |
| MySQL/MariaDB | 5.7 / 10.3 |

## Instalación

1. Copia la carpeta `floormap/` en el directorio `plugins/` de tu instalación de GLPI.
2. Ve a **Administración > Plugins** y haz clic en **Instalar** y luego en **Activar**.
3. Accede al plugin desde **Gestión > FloorMap**.

## Estructura de ficheros

```
floormap/
├── setup.php               Meta-datos, install/uninstall
├── hook.php                Hooks GLPI (menú, CSS)
├── src/
│   ├── Building.php        Modelo Edificio
│   ├── Floor.php           Modelo Planta
│   ├── FloorMap.php        Modelo Plano (con subida de imagen)
│   ├── MapLocation.php     Modelo Ubicación sobre plano
│   └── AssetHelper.php     Consultas de activos GLPI
├── front/
│   ├── admin.php           Página principal (árbol de edificios)
│   ├── building.form.php   CRUD Edificio
│   ├── floor.form.php      CRUD Planta
│   ├── floormap.form.php   CRUD Plano + subida de imagen
│   ├── location.form.php   CRUD Ubicación
│   └── map.php             Visor interactivo del plano
├── ajax/
│   ├── get_assets.php      Activos de una ubicación (JSON)
│   ├── get_statuses.php    Estado de color de ubicaciones (JSON)
│   ├── save_location.php   Guarda posición tras drag & drop (POST)
│   ├── delete_location.php Elimina una ubicación (POST)
│   ├── get_floors.php      Plantas de un edificio (JSON)
│   ├── get_maps.php        Planos de una planta (JSON)
│   ├── search.php          Búsqueda global (JSON)
│   └── serve_image.php     Sirve imágenes de forma segura
├── js/
│   └── floormap.js         Lógica del visor interactivo
└── css/
    └── floormap.css        Estilos del plugin
```

## Base de datos

El plugin crea 4 tablas al instalarse:

| Tabla | Descripción |
|---|---|
| `glpi_plugin_floormap_buildings` | Edificios |
| `glpi_plugin_floormap_floors` | Plantas por edificio |
| `glpi_plugin_floormap_maps` | Planos (con imagen) por planta |
| `glpi_plugin_floormap_maplocs` | Ubicaciones sobre cada plano |

Todas las tablas se eliminan al desinstalar el plugin. Las imágenes se almacenan en `GLPI_DOC_DIR/_plugin_floormap/maps/`.

## Uso

### 1. Crear la jerarquía

Desde **Gestión > FloorMap > Nuevo edificio** crea:

```
Entidad GLPI
└── Edificio Principal        ← glpi_plugin_floormap_buildings
    └── Planta Baja           ← glpi_plugin_floormap_floors
        └── Plano PB (imagen) ← glpi_plugin_floormap_maps
```

### 2. Subir el plano

En el formulario de plano sube una imagen PNG, JPG o SVG (máximo 20 MB).  
La imagen se almacena en el servidor y se sirve de forma segura a través del endpoint `/ajax/serve_image.php`.

### 3. Añadir ubicaciones

En el visor del plano:

1. Haz clic en **Editar plano** para activar el modo edición.
2. Haz clic en **Añadir ubicación** y luego clic sobre el plano para colocar el área.
3. Rellena el formulario:
   - **Nombre** y **código** del aula.
   - **Tipo** (Aula, Laboratorio, Despacho…).
   - **Ubicación GLPI** asociada (vincula el área con los activos del inventario).
4. Ajusta la posición y tamaño arrastrando directamente sobre el plano.

### 4. Ver activos

Haz clic sobre cualquier área del plano para abrir el panel lateral con:

- Listado de activos (ordenadores, impresoras, monitores, etc.).
- Estado de cada activo.
- Número de serie y usuario asignado.
- Enlace a la ficha del activo en GLPI.
- Resumen de tickets abiertos.

## Indicadores de estado

| Color | Significado |
|---|---|
| 🟢 Verde | Sin tickets abiertos |
| 🟡 Amarillo | Tickets abiertos de prioridad baja/media |
| 🔴 Rojo | Tickets de prioridad alta/muy alta (parpadeo) |
| ⬜ Gris | Sin activos inventariados |

## Permisos

| Acción | Derecho requerido |
|---|---|
| Ver planos | Usuario autenticado |
| Gestionar edificios/plantas/planos | `config` READ |
| Crear/editar/eliminar | `config` UPDATE |

## Soporte multi-entidad

- Cada edificio, plano y ubicación lleva `entities_id`.
- Los usuarios solo ven los planos de sus entidades accesibles.
- Soporte de herencia con `is_recursive`.
- Los activos se filtran automáticamente por la entidad activa del usuario.

## Seguridad

- Las imágenes se almacenan fuera del alcance web directo (protegidas con `.htaccess`).
- El endpoint `serve_image.php` valida la sesión del usuario antes de servir el archivo.
- Los nombres de fichero son tokens aleatorios de 32 bytes en hexadecimal.
- Las consultas AJAX usan los métodos de GLPI (`$DB->request()`) con parámetros vinculados.
- Los endpoints de escritura exigen `config UPDATE`.

## Autor

RDEV – Compatible con GLPI 11.x
