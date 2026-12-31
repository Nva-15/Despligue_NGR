<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_login();

$u = auth_usuario();

$totales = $db->query(
    "SELECT
        COUNT(*) AS total,
        SUM(estado = 'activo') AS activas,
        SUM(estado = 'inactivo') AS inactivas,
        SUM(estado = 'mantenimiento') AS mantenimiento
     FROM tiendas"
)->fetch();

$marcasTotal = (int) $db->query('SELECT COUNT(*) FROM marcas')->fetchColumn();
$mantenimiento = tiendas_en_mantenimiento($db);

$titulo = 'Inicio';
$activo = 'inicio';

$tarjeta = function (string $etiqueta, int $valor, string $icono, string $color) {
    return '<div class="card"><div class="card-body flex items-center justify-between">'
        . '<div><p class="stat-label">' . e($etiqueta) . '</p><p class="stat-value mt-1">' . $valor . '</p></div>'
        . '<span class="flex size-11 items-center justify-center rounded-xl ' . $color . '"><i class="bi ' . $icono . ' text-xl"></i></span>'
        . '</div></div>';
};

ob_start();
?>
<div class="mb-6">
    <h2 class="text-xl font-semibold text-stone-900">Hola, <?= e($u['nombre']) ?></h2>
    <p class="text-stone-500">Resumen de tus tiendas.</p>
</div>

<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <?= $tarjeta('Tiendas', (int) $totales['total'], 'bi-shop', 'bg-vino-50 text-vino-700') ?>
    <?= $tarjeta('Activas', (int) $totales['activas'], 'bi-check-circle', 'bg-emerald-50 text-emerald-700') ?>
    <?= $tarjeta('En mantenimiento', (int) $totales['mantenimiento'], 'bi-wrench-adjustable', 'bg-amber-50 text-amber-700') ?>
    <?= $tarjeta('Marcas', $marcasTotal, 'bi-tags', 'bg-oro-50 text-oro-700') ?>
</div>

<div class="mt-6 flex flex-wrap gap-3">
    <a href="tiendas.php" class="btn-primary"><i class="bi bi-shop"></i> Ver tiendas</a>
    <a href="tienda-form.php" class="btn-secondary"><i class="bi bi-plus-lg"></i> Nueva tienda</a>
    <a href="marcas.php" class="btn-secondary"><i class="bi bi-tags"></i> Marcas</a>
    <a href="sistemas.php" class="btn-secondary"><i class="bi bi-pc-display"></i> Sistemas</a>
</div>

<?php if ($mantenimiento): ?>
    <div class="card mt-6">
        <div class="card-header">
            <h3 class="card-title"><i class="bi bi-wrench-adjustable text-amber-600"></i> En mantenimiento</h3>
            <span class="badge-amber"><?= count($mantenimiento) ?></span>
        </div>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr><th>Tienda</th><th>Hasta</th><th>Observación</th><th class="text-right">Acción</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($mantenimiento as $t): ?>
                        <tr>
                            <td>
                                <span class="inline-flex items-center gap-2 font-medium text-stone-900">
                                    <span class="inline-block size-2.5 rounded-full" style="background:<?= e($t['marca_color'] ?? '#a8a29e') ?>"></span>
                                    <?= e($t['nombre']) ?>
                                </span>
                            </td>
                            <td class="text-stone-600"><?= $t['mantenimiento_hasta'] ? e(fecha_corta($t['mantenimiento_hasta'])) : '<span class="text-stone-400">sin fecha</span>' ?></td>
                            <td class="text-stone-500"><?= e($t['observacion_mantenimiento'] ?: '—') ?></td>
                            <td class="text-right"><a href="tienda-estado.php?id=<?= $t['id'] ?>" class="btn-secondary btn-sm">Cambiar</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
<?php
$contenido = ob_get_clean();
require __DIR__ . '/../app/views/layout.php';
