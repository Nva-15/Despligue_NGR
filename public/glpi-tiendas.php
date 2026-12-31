<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

$glpi = $config['glpi'] ?? [];
$gruposSel = array_values(array_filter(array_map('intval', (array) ($_GET['grupos'] ?? []))));
$resultado = null;

if ($gruposSel) {
    $resultado = glpi_usuarios_de_grupos($glpi, $gruposSel);
}

$grupos = glpi_grupos($glpi);

$titulo = 'Tiendas desde GLPI';
$activo = 'glpi-tiendas';

ob_start();
?>
<div class="page-header">
    <div>
        <h2 class="page-title">Tiendas desde GLPI</h2>
        <p class="page-subtitle">Elige los grupos y revisa los usuarios (tiendas) que contienen</p>
    </div>
</div>

<div class="card mb-4">
    <div class="card-body">
        <div class="flex flex-wrap gap-4 text-sm">
            <span class="text-stone-500">GLPI: <span class="<?= !empty($glpi['activo']) ? 'badge-green' : 'badge-gray' ?>"><?= !empty($glpi['activo']) ? 'activo' : 'inactivo' ?></span></span>
            <span class="text-stone-500">URL: <span class="<?= !empty($glpi['url']) ? 'badge-green' : 'badge-amber' ?>"><?= !empty($glpi['url']) ? e($glpi['url']) : 'falta' ?></span></span>
        </div>
    </div>
</div>

<?php if (!$grupos['ok']): ?>
    <div class="alert-danger"><i class="bi bi-exclamation-triangle"></i><span><?= e($grupos['error']) ?></span></div>
    <?php if ($pista = glpi_pista($grupos['error'])): ?>
        <div class="alert-warning mt-3"><i class="bi bi-lightbulb"></i><span><?= e($pista) ?></span></div>
    <?php endif; ?>
<?php else: ?>
    <form method="get" class="card mb-4 overflow-hidden">
        <div class="card-header flex items-center justify-between">
            <h3 class="card-title"><i class="bi bi-collection text-vino-700"></i> Grupos en GLPI (<?= count($grupos['grupos']) ?>)</h3>
            <div class="flex items-center gap-2">
                <button type="button" id="todos" class="btn-secondary btn-sm">Marcar todos</button>
                <button type="button" id="ninguno" class="btn-secondary btn-sm">Quitar todos</button>
            </div>
        </div>
        <p class="field-help px-4 pt-3">Marca los grupos que son tiendas/marcas (no las áreas) y trae sus usuarios.</p>
        <div class="grid gap-2 p-4 sm:grid-cols-2 lg:grid-cols-3">
            <?php foreach ($grupos['grupos'] as $g): ?>
                <?php $esArea = preg_match('/^grupo\b/iu', $g['nombre']) === 1; ?>
                <label class="flex items-center gap-2 rounded-lg border border-stone-200 px-3 py-2 text-sm">
                    <input type="checkbox" name="grupos[]" value="<?= $g['id'] ?>" class="grupo-check h-4 w-4 accent-vino-700"
                        <?= in_array($g['id'], $gruposSel, true) || (!$gruposSel && !$esArea) ? 'checked' : '' ?>>
                    <span class="text-stone-800"><?= e($g['nombre']) ?></span>
                </label>
            <?php endforeach; ?>
        </div>
        <div class="flex justify-end border-t border-stone-200 p-4">
            <button type="submit" class="btn-primary"><i class="bi bi-people"></i> Ver usuarios de estos grupos</button>
        </div>
    </form>

    <?php if ($resultado !== null): ?>
        <?php if (!$resultado['ok']): ?>
            <div class="alert-danger"><i class="bi bi-exclamation-triangle"></i><span><?= e($resultado['error']) ?></span></div>
        <?php elseif (!$resultado['filas']): ?>
            <div class="alert-warning"><i class="bi bi-info-circle"></i><span>Esos grupos no tienen usuarios.</span></div>
        <?php else: ?>
            <div class="card overflow-hidden">
                <div class="card-header"><h3 class="card-title">Usuarios encontrados (<?= count($resultado['filas']) ?>)</h3></div>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Usuario (tienda)</th><th>Grupo (marca)</th><th>Correo</th><th>Teléfono</th></tr></thead>
                        <tbody>
                            <?php foreach ($resultado['filas'] as $f): ?>
                                <tr>
                                    <td class="font-medium text-stone-900"><?= e($f['usuario']) ?><?php if ($f['login'] && $f['login'] !== $f['usuario']): ?> <span class="text-stone-400">· <?= e($f['login']) ?></span><?php endif; ?></td>
                                    <td><?= e($f['grupo']) ?></td>
                                    <td><?= $f['correo'] !== '' ? e($f['correo']) : '<span class="text-stone-400">—</span>' ?></td>
                                    <td><?= $f['telefono'] !== '' ? e($f['telefono']) : '<span class="text-stone-400">—</span>' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div class="border-t border-stone-200 p-4 text-sm text-stone-600">
                    <i class="bi bi-info-circle text-vino-700"></i> Revisa que el <b>usuario</b> sea el nombre de la tienda y el <b>correo</b> salga bien. Si está correcto, dime y agrego el botón para <b>importar estas tiendas</b> (con su marca por grupo).
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <script>
        (function () {
            const checks = Array.from(document.querySelectorAll('.grupo-check'));
            const t = document.getElementById('todos'), n = document.getElementById('ninguno');
            if (t) t.addEventListener('click', () => checks.forEach(c => c.checked = true));
            if (n) n.addEventListener('click', () => checks.forEach(c => c.checked = false));
        })();
    </script>
<?php endif; ?>
<?php
$contenido = ob_get_clean();
require __DIR__ . '/../app/views/layout.php';
