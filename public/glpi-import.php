<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

$glpi = $config['glpi'] ?? [];
$itemtype = trim($_GET['itemtype'] ?? 'Computer');
$limite = min(30, max(1, (int) ($_GET['limite'] ?? 10)));
$muestra = null;

$exploracion = null;
$accion = $_GET['accion'] ?? '';

if ($accion === 'muestra' && $itemtype !== '') {
    $muestra = glpi_muestra($glpi, $itemtype, $limite);
} elseif ($accion === 'explorar') {
    $exploracion = glpi_explorar($glpi, [
        'Entity', 'Location', 'Group', 'Computer', 'NetworkEquipment', 'Phone',
        'Peripheral', 'Printer', 'Monitor', 'Software', 'Supplier', 'Contact', 'User', 'Ticket',
    ]);
}

$sugeridos = ['Computer', 'Entity', 'Location', 'NetworkEquipment', 'Phone', 'Peripheral'];

$valor = function ($v): string {
    if (is_array($v)) {
        return json_encode($v, JSON_UNESCAPED_UNICODE);
    }

    return (string) $v;
};

$titulo = 'Datos desde GLPI';
$activo = 'glpi-import';

ob_start();
?>
<div class="page-header">
    <div>
        <h2 class="page-title">Datos desde GLPI</h2>
        <p class="page-subtitle">Trae una muestra con tu user_token para ver qué campos expone tu GLPI</p>
    </div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <div class="mb-3 flex flex-wrap gap-4 text-sm">
            <span class="text-stone-500">GLPI: <span class="<?= !empty($glpi['activo']) ? 'badge-green' : 'badge-gray' ?>"><?= !empty($glpi['activo']) ? 'activo' : 'inactivo' ?></span></span>
            <span class="text-stone-500">URL: <span class="<?= !empty($glpi['url']) ? 'badge-green' : 'badge-amber' ?>"><?= !empty($glpi['url']) ? e($glpi['url']) : 'falta' ?></span></span>
            <span class="text-stone-500">user_token: <span class="<?= !empty($glpi['user_token']) ? 'badge-green' : 'badge-amber' ?>"><?= !empty($glpi['user_token']) ? 'definido' : 'falta' ?></span></span>
        </div>
        <form method="get" class="flex flex-wrap items-end gap-3">
            <input type="hidden" name="accion" value="muestra">
            <div>
                <label for="itemtype" class="label">Tipo de dato (itemtype)</label>
                <input id="itemtype" name="itemtype" list="tipos" value="<?= e($itemtype) ?>" class="input w-64" placeholder="Computer">
                <datalist id="tipos">
                    <?php foreach ($sugeridos as $s): ?><option value="<?= $s ?>"></option><?php endforeach; ?>
                </datalist>
            </div>
            <div>
                <label for="limite" class="label">Filas</label>
                <input id="limite" name="limite" type="number" min="1" max="30" value="<?= $limite ?>" class="input w-24">
            </div>
            <button type="submit" class="btn-primary"><i class="bi bi-cloud-download"></i> Traer muestra</button>
            <a href="?accion=explorar" class="btn-secondary"><i class="bi bi-search"></i> Explorar tipos</a>
        </form>
        <p class="field-help mt-2">¿No sabes qué tipo trae tus tiendas? Dale <b>Explorar tipos</b> y te dice cuáles tienen datos. Cuando veas los datos, dime qué columnas son la tienda, la IP y el correo para armar la importación.</p>
    </div>
</div>

<?php if ($exploracion !== null): ?>
    <?php if (!$exploracion['ok']): ?>
        <div class="alert-danger mb-4"><i class="bi bi-exclamation-triangle"></i><span><?= e($exploracion['error']) ?></span></div>
        <?php if ($pista = glpi_pista($exploracion['error'])): ?>
            <div class="alert-warning"><i class="bi bi-lightbulb"></i><span><?= e($pista) ?></span></div>
        <?php endif; ?>
    <?php else: ?>
        <div class="card mb-4 overflow-hidden">
            <div class="card-header"><h3 class="card-title">Tipos con datos</h3></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Tipo (itemtype)</th><th>¿Hay datos?</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($exploracion['items'] as $it): ?>
                            <tr>
                                <td class="font-medium text-stone-900"><?= e($it['itemtype']) ?></td>
                                <td>
                                    <?php if ($it['estado'] === 'con datos'): ?>
                                        <span class="badge-green">con datos</span>
                                    <?php elseif ($it['estado'] === 'vacío'): ?>
                                        <span class="badge-gray">vacío</span>
                                    <?php else: ?>
                                        <span class="badge-amber" title="<?= e($it['detalle']) ?>">no disponible</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-right">
                                    <?php if ($it['estado'] === 'con datos'): ?>
                                        <a href="?accion=muestra&itemtype=<?= e(rawurlencode($it['itemtype'])) ?>&limite=10" class="btn-secondary btn-sm">Ver muestra</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php if ($muestra !== null): ?>
    <?php if (!$muestra['ok']): ?>
        <div class="alert-danger"><i class="bi bi-exclamation-triangle"></i><span><?= e($muestra['error']) ?></span></div>
        <?php if ($pista = glpi_pista($muestra['error'])): ?>
            <div class="alert-warning mt-3"><i class="bi bi-lightbulb"></i><span><?= e($pista) ?></span></div>
        <?php endif; ?>
    <?php elseif (!$muestra['filas']): ?>
        <div class="alert-warning"><i class="bi bi-info-circle"></i><span>La conexión funcionó pero GLPI no devolvió filas para «<?= e($itemtype) ?>».</span></div>
    <?php else: ?>
        <div class="alert-success mb-4"><i class="bi bi-check-circle"></i><span>Conexión correcta · <?= count($muestra['filas']) ?> fila(s) de «<?= e($itemtype) ?>» con <?= count($muestra['columnas']) ?> columnas.</span></div>
        <div class="card overflow-hidden">
            <div class="table-wrap overflow-x-auto">
                <table class="table whitespace-nowrap text-xs">
                    <thead>
                        <tr><?php foreach ($muestra['columnas'] as $c): ?><th><?= e($c) ?></th><?php endforeach; ?></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($muestra['filas'] as $fila): ?>
                            <tr>
                                <?php foreach ($muestra['columnas'] as $c): ?>
                                    <td class="max-w-xs truncate text-stone-600" title="<?= e($valor($fila[$c] ?? '')) ?>"><?= e($valor($fila[$c] ?? '')) ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>
<?php
$contenido = ob_get_clean();
require __DIR__ . '/../app/views/layout.php';
