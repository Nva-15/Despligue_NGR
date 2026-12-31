<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

$glpi = $config['glpi'] ?? [];
$paleta = ['#9B1437', '#E0922E', '#2E7D32', '#1565C0', '#6A1B9A', '#00838F', '#C62828', '#5D4037'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validar($_POST['csrf'] ?? null)) {
        flash('La sesión expiró, intente nuevamente.', 'warning');
        redirigir('glpi-marcas.php');
    }

    $nombres = $_POST['nombre'] ?? [];
    $seleccion = $_POST['sel'] ?? [];
    $existentes = marcas_nombres_normalizados($db);
    $agregadas = 0;
    $color = 0;

    foreach ($nombres as $i => $nombre) {
        if (!isset($seleccion[$i])) {
            continue;
        }

        $nombre = trim((string) $nombre);
        $clave = mb_strtolower($nombre);

        if ($nombre === '' || isset($existentes[$clave])) {
            continue;
        }

        marca_guardar($db, [
            'nombre' => $nombre,
            'color' => $paleta[$color % count($paleta)],
            'logo' => '',
            'activo' => 1,
        ]);

        $existentes[$clave] = true;
        $agregadas++;
        $color++;
    }

    flash($agregadas > 0 ? "Se agregaron $agregadas marca(s)." : 'No se agregó ninguna marca nueva.', $agregadas > 0 ? 'success' : 'info');
    redirigir('marcas.php');
}

$resultado = glpi_grupos($glpi);
$existentes = marcas_nombres_normalizados($db);

$titulo = 'Marcas desde GLPI';
$activo = 'glpi-marcas';

ob_start();
?>
<div class="page-header">
    <div>
        <h2 class="page-title">Marcas desde GLPI</h2>
        <p class="page-subtitle">Elige qué grupos de GLPI son marcas y cárgalos al catálogo</p>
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

<?php if (!$resultado['ok']): ?>
    <div class="alert-danger"><i class="bi bi-exclamation-triangle"></i><span><?= e($resultado['error']) ?></span></div>
    <?php if ($pista = glpi_pista($resultado['error'])): ?>
        <div class="alert-warning mt-3"><i class="bi bi-lightbulb"></i><span><?= e($pista) ?></span></div>
    <?php endif; ?>
<?php elseif (!$resultado['grupos']): ?>
    <div class="alert-warning"><i class="bi bi-info-circle"></i><span>GLPI no devolvió grupos.</span></div>
<?php else: ?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <div class="card overflow-hidden">
            <div class="card-header flex items-center justify-between">
                <h3 class="card-title"><i class="bi bi-tags-fill text-vino-700"></i> Grupos en GLPI (<?= count($resultado['grupos']) ?>)</h3>
                <div class="flex items-center gap-2 text-sm">
                    <button type="button" id="todos" class="btn-secondary btn-sm">Marcar todos</button>
                    <button type="button" id="ninguno" class="btn-secondary btn-sm">Quitar todos</button>
                </div>
            </div>
            <p class="field-help px-4 pt-3">Pre-marcamos los que no empiezan con «Grupo» (probables marcas). Puedes editar el nombre, por ejemplo <code>BB → Bembos</code>. Los que ya existen quedan bloqueados.</p>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th class="w-12"></th><th>Grupo en GLPI</th><th>Nombre de la marca</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($resultado['grupos'] as $i => $g): ?>
                            <?php
                            $yaExiste = isset($existentes[mb_strtolower($g['nombre'])]);
                            $esArea = preg_match('/^grupo\b/iu', $g['nombre']) === 1;
                            $marcar = !$yaExiste && !$esArea;
                            ?>
                            <tr>
                                <td>
                                    <input type="checkbox" name="sel[<?= $i ?>]" value="1" class="fila-check h-4 w-4 accent-vino-700" <?= $marcar ? 'checked' : '' ?> <?= $yaExiste ? 'disabled' : '' ?>>
                                </td>
                                <td class="font-medium text-stone-900"><?= e($g['nombre']) ?></td>
                                <td>
                                    <input type="text" name="nombre[<?= $i ?>]" value="<?= e($g['nombre']) ?>" class="input w-64" <?= $yaExiste ? 'disabled' : '' ?>>
                                </td>
                                <td>
                                    <?php if ($yaExiste): ?><span class="badge-gray">ya existe</span><?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="flex justify-end gap-2 border-t border-stone-200 p-4">
                <a href="marcas.php" class="btn-secondary">Ver catálogo</a>
                <button type="submit" class="btn-primary"><i class="bi bi-download"></i> Cargar marcas seleccionadas</button>
            </div>
        </div>
    </form>
    <script>
        (function () {
            const checks = Array.from(document.querySelectorAll('.fila-check:not([disabled])'));
            document.getElementById('todos').addEventListener('click', () => checks.forEach(c => c.checked = true));
            document.getElementById('ninguno').addEventListener('click', () => checks.forEach(c => c.checked = false));
        })();
    </script>
<?php endif; ?>
<?php
$contenido = ob_get_clean();
require __DIR__ . '/../app/views/layout.php';
