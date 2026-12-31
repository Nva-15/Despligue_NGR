<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_login();

$filtros = [
    'q' => trim($_GET['q'] ?? ''),
    'marca' => $_GET['marca'] ?? '',
    'sistema' => $_GET['sistema'] ?? '',
    'estado' => $_GET['estado'] ?? '',
];

$porPagina = 25;
$pagina = max(1, (int) ($_GET['p'] ?? 1));
$total = tiendas_contar($db, $filtros);
$paginas = max(1, (int) ceil($total / $porPagina));
$pagina = min($pagina, $paginas);
$offset = ($pagina - 1) * $porPagina;

$tiendas = tiendas_listar($db, $filtros, $porPagina, $offset);
$marcas = marcas_todas($db);
$sistemas = sistemas_todos($db);

$qs = fn (array $extra) => http_build_query(array_merge($filtros, $extra));

$titulo = 'Tiendas';
$activo = 'tiendas';

ob_start();
?>
<div class="page-header">
    <div>
        <h2 class="page-title">Tiendas</h2>
        <p class="page-subtitle"><?= $total ?> tienda<?= $total === 1 ? '' : 's' ?> registrada<?= $total === 1 ? '' : 's' ?></p>
    </div>
    <?php if (auth_puede_editar()): ?>
        <a href="tienda-form.php" class="btn-primary"><i class="bi bi-plus-lg"></i> Nueva tienda</a>
    <?php endif; ?>
</div>

<div class="card mb-4">
    <div class="card-body">
        <form method="get" id="filtrosForm" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="lg:col-span-2">
                <div class="relative">
                    <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-stone-400"></i>
                    <input type="text" id="filtroQ" name="q" value="<?= e($filtros['q']) ?>" class="input pl-9!" placeholder="Buscar por nombre, IP, sucursal o SAP" autocomplete="off">
                </div>
            </div>
            <select name="marca" class="select" onchange="this.form.submit()">
                <option value="">Todas las marcas</option>
                <?php foreach ($marcas as $m): ?>
                    <option value="<?= $m['id'] ?>" <?= (string) $filtros['marca'] === (string) $m['id'] ? 'selected' : '' ?>><?= e($m['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
            <div class="flex gap-2">
                <select name="estado" class="select flex-1" onchange="this.form.submit()">
                    <option value="">Todos los estados</option>
                    <option value="activo" <?= $filtros['estado'] === 'activo' ? 'selected' : '' ?>>Activo</option>
                    <option value="inactivo" <?= $filtros['estado'] === 'inactivo' ? 'selected' : '' ?>>Inactivo</option>
                    <option value="mantenimiento" <?= $filtros['estado'] === 'mantenimiento' ? 'selected' : '' ?>>Mantenimiento</option>
                </select>
                <?php if ($filtros['q'] || $filtros['marca'] || $filtros['sistema'] || $filtros['estado']): ?>
                    <a href="tiendas.php" class="btn-secondary" title="Limpiar filtros"><i class="bi bi-x-lg"></i></a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Marca</th>
                    <th>Tienda</th>
                    <th>Sistema</th>
                    <th>Licencia Pixel</th>
                    <th>IP</th>
                    <th>Estado</th>
                    <th class="text-right">Acciones</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$tiendas): ?>
                    <tr>
                        <td colspan="7">
                            <div class="empty-state">
                                <i class="bi bi-shop text-3xl"></i>
                                <p>No hay tiendas que coincidan.</p>
                                <a href="tienda-form.php" class="btn-primary btn-sm mt-2"><i class="bi bi-plus-lg"></i> Agregar la primera</a>
                            </div>
                        </td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($tiendas as $t): ?>
                    <?php $ei = estado_info($t['estado']); ?>
                    <tr>
                        <td>
                            <span class="inline-flex items-center gap-2">
                                <?php if (!empty($t['marca_logo'])): ?>
                                    <img src="<?= e($t['marca_logo']) ?>" alt="" class="size-6 rounded object-contain">
                                <?php else: ?>
                                    <span class="inline-block size-2.5 rounded-full" style="background:<?= e($t['marca_color'] ?? '#a8a29e') ?>"></span>
                                <?php endif; ?>
                                <span class="text-stone-700"><?= e($t['marca_nombre'] ?? '—') ?></span>
                            </span>
                        </td>
                        <td>
                            <div class="font-medium text-stone-900"><?= e($t['nombre']) ?></div>
                            <?php if (!empty($t['sucursal'])): ?>
                                <div class="text-xs text-stone-500"><?= e($t['sucursal']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= e($t['sistema_nombre'] ?? '—') ?></td>
                        <td class="text-stone-600"><?= e($t['licencia_pixel'] ?: '—') ?></td>
                        <td class="tabular-nums text-stone-600"><?= e($t['ip'] ?: '—') ?></td>
                        <td>
                            <span class="<?= $ei['clase'] ?>"><i class="bi <?= $ei['icono'] ?>"></i> <?= $ei['etiqueta'] ?></span>
                            <?php if ($t['estado'] === 'mantenimiento' && !empty($t['mantenimiento_hasta'])): ?>
                                <div class="mt-1 text-xs text-stone-500">hasta <?= e(fecha_corta($t['mantenimiento_hasta'])) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="flex items-center justify-end gap-1">
                                <a href="vista.php?ver=<?= $t['id'] ?>" class="btn-icon accion-ver" title="Ver detalles"><i class="bi bi-eye"></i></a>
                                <?php if (auth_puede_editar()): ?>
                                    <a href="tienda-estado.php?id=<?= $t['id'] ?>" class="btn-icon" title="Cambiar estado"><i class="bi bi-toggles"></i></a>
                                    <a href="tienda-form.php?id=<?= $t['id'] ?>" class="btn-icon accion-editar" title="Editar"><i class="bi bi-pencil-square"></i></a>
                                    <form method="post" action="tienda-eliminar.php" onsubmit="return confirm('¿Eliminar la tienda <?= e(addslashes($t['nombre'])) ?>?');" class="inline">
                                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="id" value="<?= $t['id'] ?>">
                                        <button type="submit" class="btn-icon accion-eliminar" title="Eliminar"><i class="bi bi-trash3"></i></button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($paginas > 1): ?>
        <div class="flex items-center justify-between gap-3 border-t border-stone-100 px-5 py-3 text-sm">
            <span class="text-stone-500">Página <?= $pagina ?> de <?= $paginas ?></span>
            <div class="flex gap-2">
                <a href="?<?= e($qs(['p' => $pagina - 1])) ?>" class="btn-secondary btn-sm <?= $pagina <= 1 ? 'pointer-events-none opacity-40' : '' ?>"><i class="bi bi-chevron-left"></i> Anterior</a>
                <a href="?<?= e($qs(['p' => $pagina + 1])) ?>" class="btn-secondary btn-sm <?= $pagina >= $paginas ? 'pointer-events-none opacity-40' : '' ?>">Siguiente <i class="bi bi-chevron-right"></i></a>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
    (function () {
        var q = document.getElementById('filtroQ');
        if (!q) return;
        var form = document.getElementById('filtrosForm');
        var t;
        q.addEventListener('input', function () {
            clearTimeout(t);
            t = setTimeout(function () { form.submit(); }, 500);
        });
        q.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { clearTimeout(t); }
        });
    })();
</script>
<?php
$contenido = ob_get_clean();
require __DIR__ . '/../app/views/layout.php';
