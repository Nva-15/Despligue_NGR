# Plan — Despliegues NGR

Sistema de administración de tiendas en **PHP 8 + MySQL**, sobre **XAMPP**.
Login por **sesión** (sin tokens propios). Estilo e identidad **NGR** (logo, paleta
vino/coral/oro, modo claro/oscuro).

La base y las tablas se crean solas al iniciar (migraciones en `app/migraciones/`);
los cambios de estructura futuros se aplican en la siguiente ejecución.

## Modelo de datos
- **tiendas**: nombre, marca, sistema, ip, direccion, codigo_sap, serie_sunat,
  cod_sunat, ho (N° Head Office de Pixel), sucursal, serie_doc_manuales, correo,
  estado (activo / inactivo / mantenimiento), mantenimiento_hasta,
  observacion_mantenimiento.
- **marcas**: nombre, color y logo. Precargadas: Bembos, China Wok, Don Belisario,
  Popeyes, Dunkin, Papa John's.
- **sistemas**: catálogo extensible. Precargados: Pixel, Symphony.
- **proveedores**: catálogo administrable. Precargados: Claro, Movistar, Entel,
  Bitel, Fiberlux, Starlink.
- **tipos_conexion**: catálogo extensible con marca "usa chip". Precargados: Fibra,
  HFC (sin chip), Router 4G, Satelital (con chip).
- **conexiones**: varias por tienda = proveedor + tipo + (CID si no usa chip, o
  número de chip si usa chip).
- **usuarios**: acceso local (arranque y respaldo).
- **roles_glpi_map**: mapeo de perfiles de GLPI a permisos del sistema.

## Roles (GLPI)
Más adelante el login usará los usuarios y perfiles de **GLPI**:
- Super-Admin / Admin → control total.
- N1_Help / N2_Sop → ver datos y vistas.
- Basico → por definir.

## Fases
- **F0 — Base (lista):** conexión a MySQL, login por sesión, layout con estilo NGR y logo.
- **F1 — Tiendas (lista):** CRUD de tiendas, catálogos de marcas (con color y logo)
  y sistemas, listado con filtros (marca, estado) y buscador, inicio con indicadores.
- **F2 — Conexiones (lista):** catálogos de proveedores y tipos de conexión;
  conexiones por tienda (proveedor + tipo + CID/número de chip); migraciones
  automáticas; renombrado a Despliegues NGR.
- **F3 — Estado y mantenimiento (lista):** cambio rápido de estado, mantenimiento
  con fecha y observación, reactivación automática al vencer, panel de inicio con
  las tiendas en mantenimiento.
- **F4 — Accesos y vistas (lista):** permisos por rol (edición vs solo ver);
  login con GLPI por perfil (adaptador listo, pendiente de probar con datos reales);
  vista por marcas con filtros y panel de detalles con copiar; importación de
  tiendas por CSV.
  - Pendiente / siguiente: exportar, auditoría, importación por API de GLPI.

## Pendientes por confirmar
- Rol **Basico**: sin acceso o solo ver (hoy mapeado a "sin acceso").
- Logos oficiales de cada marca (se colocan en `public/assets/marcas/`).
- Datos de GLPI para la conexión (URL, App-Token) para activarlo y probarlo.
