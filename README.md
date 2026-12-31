# Despliegues NGR

Sistema de administración de tiendas (PHP 8 + MySQL). Inventario de tiendas con IP,
sistema (Pixel / Symphony), marca, conexiones de internet (CID), estado y
mantenimiento. Login por sesión; más adelante, roles desde GLPI.

## Requisitos
- XAMPP (Apache + PHP 8.1+ + MySQL/MariaDB).

## Instalación (XAMPP)
1. Copia el proyecto dentro de `htdocs/` (por ejemplo `htdocs/despligue_ngr/`).
2. Copia `app/config/config.example.php` a `app/config/config.php` y pon los datos de tu MySQL.
3. Abre `http://localhost/despligue_ngr/public/` y sigue la configuración inicial para crear el administrador.

La base de datos (`despligue_ngr`) y las tablas **se crean solas** la primera vez,
y los cambios de estructura posteriores se aplican automáticamente en la siguiente
ejecución (ver `app/migraciones/`). No necesitas importar nada en phpMyAdmin;
`sql/schema.sql` queda solo como volcado de referencia.

> `app/config/config.php` no se sube al repositorio (datos de conexión locales).
> El usuario de MySQL debe poder crear/alterar tablas (en XAMPP, `root` puede).

## Estructura
| Carpeta | Contenido |
|---|---|
| `public/` | Punto de entrada (Apache apunta aquí). Páginas e `assets/`. |
| `app/config/` | Configuración (`config.php` local, `config.example.php` plantilla). |
| `app/lib/` | Conexión a BD, sesión/login y utilidades. |
| `app/views/` | Plantillas (layout, login, configuración inicial). |
| `sql/` | `schema.sql` (estructura + datos iniciales). |
| `build/` | Fuente del CSS (Tailwind 4). Ver abajo. |

## Estilo (CSS)
El look usa el tema NGR compilado a un CSS estático (`public/assets/app.css`), así
que en producción no hace falta compilar nada. Para regenerarlo tras cambiar
estilos o agregar clases:

```bash
cd build
npm install
npm run build
```

## Acceso con GLPI (opcional)
El login funciona con el usuario local (admin). Para además permitir el ingreso
con las cuentas de GLPI, entra como admin al menú **Acceso GLPI** y completa ahí
la URL (`https://TU-GLPI/apirest.php`), el App-Token y, si lo usarás para traer
data, el User-Token. **Todo se guarda en la base de datos**, no en el código ni
en el repositorio, y los tokens nunca se muestran de vuelta.

Al iniciar sesión se valida primero contra GLPI (usuario y contraseña de GLPI) y,
si no, contra el usuario local. El perfil de GLPI define el permiso según la tabla
`roles_glpi_map`: Super-Admin y Admin editan; N1_Help y N2_Sop solo ven; Basico
queda sin acceso.

Para **traer data de GLPI** (tiendas, IP, correos) usa el menú **Datos desde
GLPI**: con el User-Token trae una muestra para ver qué campos expone tu GLPI y
así mapear la importación.

## Roles
- **Edición** (admin / Super-Admin / Admin): todo el sistema.
- **Solo ver** (N1_Help / N2_Sop): Inicio, Tiendas y Vista por marcas.

## Estado
F0 a F4 listas: BD y migraciones automáticas, login por sesión (local y GLPI),
tiendas, conexiones, estado/mantenimiento, vista por marcas e importación CSV.
El plan completo está en `PLAN.md`.
