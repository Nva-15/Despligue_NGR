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

## Estado
Fase F0 lista: conexión a MySQL, login por sesión y layout con el estilo NGR.
El plan completo está en `PLAN.md`.
