<?php
$u = auth_usuario();
$f = flash();
$activo = $activo ?? '';
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title><?= e($titulo) ?> · Despliegues NGR</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#9B1437">
    <link rel="icon" type="image/svg+xml" href="assets/favicon.svg">
    <link rel="stylesheet" href="assets/bootstrap-icons/bootstrap-icons.css">
    <link rel="stylesheet" href="assets/app.css">
    <script src="assets/tema.js"></script>
</head>
<body>
<div class="flex min-h-screen">
    <aside class="tema-fijo flex w-64 flex-col bg-stone-950 text-stone-300">
        <div class="menu-cabecera flex h-16 items-center gap-3 border-b border-white/10 px-5">
            <img src="assets/logo-ngr.svg" alt="NGR" class="size-9">
            <div class="logo-texto leading-tight">
                <p class="font-semibold tracking-tight text-white">Despliegues NGR</p>
                <p class="text-xs text-stone-400">Tiendas y despliegues</p>
            </div>
        </div>
        <nav class="flex-1 space-y-1 p-3">
            <a href="index.php" class="menu-item flex items-center gap-3 rounded-lg px-3 py-2 text-sm <?= $activo === 'inicio' ? 'menu-activo' : '' ?>">
                <i class="menu-icono bi bi-grid-1x2-fill"></i><span class="menu-texto">Inicio</span>
            </a>
            <a href="tiendas.php" class="menu-item flex items-center gap-3 rounded-lg px-3 py-2 text-sm <?= $activo === 'tiendas' ? 'menu-activo' : '' ?>">
                <i class="menu-icono bi bi-shop"></i><span class="menu-texto">Tiendas</span>
            </a>
            <a href="vista.php" class="menu-item flex items-center gap-3 rounded-lg px-3 py-2 text-sm <?= $activo === 'vista' ? 'menu-activo' : '' ?>">
                <i class="menu-icono bi bi-grid"></i><span class="menu-texto">Vista por marcas</span>
            </a>
            <?php if (auth_puede_editar()): ?>
                <a href="importar.php" class="menu-item flex items-center gap-3 rounded-lg px-3 py-2 text-sm <?= $activo === 'importar' ? 'menu-activo' : '' ?>">
                    <i class="menu-icono bi bi-upload"></i><span class="menu-texto">Importar</span>
                </a>
                <p class="menu-titulo-grupo px-3 pb-1 pt-4 text-[0.65rem] font-semibold uppercase tracking-wide text-stone-500">Catálogos</p>
                <a href="marcas.php" class="menu-item flex items-center gap-3 rounded-lg px-3 py-2 text-sm <?= $activo === 'marcas' ? 'menu-activo' : '' ?>">
                    <i class="menu-icono bi bi-tags"></i><span class="menu-texto">Marcas</span>
                </a>
                <a href="sistemas.php" class="menu-item flex items-center gap-3 rounded-lg px-3 py-2 text-sm <?= $activo === 'sistemas' ? 'menu-activo' : '' ?>">
                    <i class="menu-icono bi bi-pc-display"></i><span class="menu-texto">Sistemas</span>
                </a>
                <a href="proveedores.php" class="menu-item flex items-center gap-3 rounded-lg px-3 py-2 text-sm <?= $activo === 'proveedores' ? 'menu-activo' : '' ?>">
                    <i class="menu-icono bi bi-building"></i><span class="menu-texto">Proveedores</span>
                </a>
                <a href="tipos.php" class="menu-item flex items-center gap-3 rounded-lg px-3 py-2 text-sm <?= $activo === 'tipos' ? 'menu-activo' : '' ?>">
                    <i class="menu-icono bi bi-ethernet"></i><span class="menu-texto">Tipos de conexión</span>
                </a>
                <a href="glpi-test.php" class="menu-item flex items-center gap-3 rounded-lg px-3 py-2 text-sm <?= $activo === 'glpi' ? 'menu-activo' : '' ?>">
                    <i class="menu-icono bi bi-shield-lock"></i><span class="menu-texto">Acceso GLPI</span>
                </a>
                <a href="glpi-import.php" class="menu-item flex items-center gap-3 rounded-lg px-3 py-2 text-sm <?= $activo === 'glpi-import' ? 'menu-activo' : '' ?>">
                    <i class="menu-icono bi bi-cloud-download"></i><span class="menu-texto">Datos desde GLPI</span>
                </a>
                <a href="glpi-marcas.php" class="menu-item flex items-center gap-3 rounded-lg px-3 py-2 text-sm <?= $activo === 'glpi-marcas' ? 'menu-activo' : '' ?>">
                    <i class="menu-icono bi bi-tags-fill"></i><span class="menu-texto">Marcas desde GLPI</span>
                </a>
                <a href="glpi-tiendas.php" class="menu-item flex items-center gap-3 rounded-lg px-3 py-2 text-sm <?= $activo === 'glpi-tiendas' ? 'menu-activo' : '' ?>">
                    <i class="menu-icono bi bi-shop"></i><span class="menu-texto">Tiendas desde GLPI</span>
                </a>
            <?php endif; ?>
        </nav>
        <div class="menu-usuario flex items-center gap-3 border-t border-white/10 p-4">
            <span class="avatar size-9 text-sm"><?= e(iniciales($u['nombre'])) ?></span>
            <div class="menu-usuario-datos min-w-0 flex-1">
                <p class="truncate text-sm font-medium text-white"><?= e($u['nombre']) ?></p>
                <p class="truncate text-xs text-stone-400"><?= e($u['rol']) ?></p>
            </div>
            <a href="logout.php" class="btn-icon text-stone-400 hover:text-white" title="Cerrar sesión"><i class="bi bi-box-arrow-right"></i></a>
        </div>
    </aside>
    <div class="flex min-w-0 flex-1 flex-col">
        <header class="flex h-16 items-center justify-between gap-4 border-b border-stone-200 bg-superficie px-6">
            <h1 class="text-lg font-semibold text-stone-900"><?= e($titulo) ?></h1>
            <button type="button" id="btnTema" class="btn-icon" title="Cambiar tema"><i class="bi bi-moon-stars text-lg"></i></button>
        </header>
        <main class="flex-1 p-6">
            <?php if ($f): ?>
                <div class="alert-<?= e($f['tipo']) ?> mb-4"><i class="bi bi-info-circle"></i><span><?= e($f['mensaje']) ?></span></div>
            <?php endif; ?>
            <?= $contenido ?>
        </main>
    </div>
</div>
<script>
    (function () {
        var btn = document.getElementById('btnTema');
        function pintar() {
            var oscuro = document.documentElement.classList.contains('dark');
            btn.querySelector('i').className = oscuro ? 'bi bi-sun text-lg' : 'bi bi-moon-stars text-lg';
        }
        btn.addEventListener('click', function () {
            var oscuro = document.documentElement.classList.toggle('dark');
            try { localStorage.setItem('tema', oscuro ? 'oscuro' : 'claro'); } catch (e) {}
            pintar();
        });
        pintar();
    })();
</script>
</body>
</html>
