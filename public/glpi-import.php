<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

$glpi = $config['glpi'] ?? [];
$itemtype = trim($_GET['itemtype'] ?? 'Computer');
$limite = min(30, max(1, (int) ($_GET['limite'] ?? 10)));
$muestra = null;

if (($_GET['accion'] ?? '') === 'muestra' && $itemtype !== '') {
    $muestra = glpi_muestra($glpi, $itemtype, $limite);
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
        </form>
        <p class="field-help mt-2">Prueba con <code>Computer</code>, <code>Entity</code> o <code>Location</code>. Cuando veas los datos, dime qué columnas son la tienda, la IP y el correo para armar la importación.</p>
    </div>
</div>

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
