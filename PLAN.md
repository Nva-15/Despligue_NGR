# Plan — Control NGR

Sistema de administración de tiendas en **PHP 8 + MySQL**, sobre **XAMPP**.
Login por **sesión** (sin tokens propios). Estilo e identidad **NGR** (logo, paleta
vino/coral/oro, modo claro/oscuro).

## Modelo de datos
- **tiendas**: nombre, marca, sistema, ip, direccion, codigo_sap, serie_sunat,
  cod_sunat, ho (N° Head Office de Pixel), sucursal, serie_doc_manuales, cid,
  correo, estado (activo / inactivo / mantenimiento), mantenimiento_hasta,
  observacion_mantenimiento.
- **marcas**: nombre, color y logo. Precargadas: Bembos, China Wok, Don Belisario,
  Popeyes, Dunkin, Papa John's.
- **sistemas**: catálogo extensible. Precargados: Pixel, Symphony.
- **conexiones**: varias por tienda (fibra / HFC / chip 4G / satelital), con CID,
  operador, si es chip y el número del chip.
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
- **F2 — Conexiones (CID):** varias por tienda, con sub-formulario dinámico.
- **F3 — Estado y mantenimiento:** activo / inactivo / mantenimiento con fecha y
  observación; reactivación automática al vencer.
- **F4 — Accesos y vistas:** login con GLPI y permisos por perfil; vista por marcas
  (con logo y filtros) y panel de detalles con copiar; importación de tiendas
  (CSV y/o API de GLPI); exportar; auditoría.

## Pendientes por confirmar
- Rol **Basico**: sin acceso o solo ver.
- Logos oficiales de cada marca (se colocan en `public/assets/marcas/`).
- Datos de GLPI para la conexión (URL, App-Token, token de usuario) cuando toque F4.
