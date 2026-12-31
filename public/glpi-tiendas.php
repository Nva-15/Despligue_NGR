<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

$glpi = $config['glpi'] ?? [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validar($_POST['csrf'] ?? null)) {
        flash('La sesión expiró, intente nuevamente.', 'warning');
        redirigir('glpi-tiendas.php');
    }

    $marcaExistente = [];
    foreach (marcas_todas($db) as $m) {
        $marcaExistente[mb_strtolower(trim((string) $m['nombre']))] = (int) $m['id'];
    }

    $marcaDeGrupo = [];
    foreach ((array) ($_POST['marca'] ?? []) as $gid => $valor) {
        $gid = (int) $gid;

        if ($valor === 'nuevo') {
            $nombreGrupo = trim((string) ($_POST['grupo_nombre'][$gid] ?? ''));
            if ($nombreGrupo === '') {
                continue;
            }
            $clave = mb_strtolower($nombreGrupo);
            if (isset($marcaExistente[$clave])) {
                $marcaDeGrupo[$gid] = $marcaExistente[$clave];
            } else {
                $nuevo = marca_guardar($db, ['nombre' => $nombreGrupo, 'color' => '#9B1437', 'logo' => '', 'activo' => 1]);
                $marcaExistente[$clave] = $nuevo;
                $marcaDeGrupo[$gid] = $nuevo;
            }
        } elseif ((int) $valor > 0) {
            $marcaDeGrupo[$gid] = (int) $valor;
        }
    }

    $existentes = tiendas_nombres_normalizados($db);
    $nombres = (array) ($_POST['nombre'] ?? []);
    $correos = (array) ($_POST['correo'] ?? []);
    $gruposFila = (array) ($_POST['grupo_id'] ?? []);
    $seleccion = (array) ($_POST['sel'] ?? []);
    $creadas = 0;

    foreach ($nombres as $i => $nombre) {
        if (!isset($seleccion[$i])) {
            continue;
        }

        $nombre = trim((string) $nombre);
        $clave = mb_strtolower($nombre);

        if ($nombre === '' || isset($existentes[$clave])) {
            continue;
        }

        $gid = (int) ($gruposFila[$i] ?? 0);

        tienda_guardar($db, [
            'nombre' => $nombre,
            'marca_id' => $marcaDeGrupo[$gid] ?? null,
            'sistema_id' => null,
            'ip' => null,
            'direccion' => null,
            'codigo_sap' => null,
            'serie_sunat' => null,
            'cod_sunat' => null,
            'ho' => null,
            'sucursal' => null,
            'serie_doc_manuales' => null,
            'correo' => trim((string) ($correos[$i] ?? '')) ?: null,
            'estado' => 'activo',
            'mantenimiento_hasta' => null,
            'observacion_mantenimiento' => null,
        ]);

        $existentes[$clave] = true;
        $creadas++;
    }

    flash($creadas > 0 ? "Se importaron $creadas tienda(s) desde GLPI." : 'No se importó ninguna tienda nueva.', $creadas > 0 ? 'success' : 'info');
    redirigir('tiendas.php');
}

$gruposSel = array_values(array_filter(array_map('intval', (array) ($_GET['grupos'] ?? []))));
$resultado = $gruposSel ? glpi_usuarios_de_grupos($glpi, $gruposSel) : null;
$grupos = glpi_grupos($glpi);
$marcas = marcas_todas($db);
$existentesTienda = tiendas_nombres_normalizados($db);

$titulo = 'Tiendas desde GLPI';
$activo = 'glpi-tiendas';

ob_start();
?>
<div class="page-header">
    <div>
        <h2 class="page-title">Tiendas desde GLPI</h2>
        <p class="page-subtitle">Elige los grupos, revisa los usuarios (tiendas) e impórtalos</p>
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
            <?php
            $gruposEnResultado = [];
            foreach ($resultado['filas'] as $f) {
                $gruposEnResultado[$f['grupo_id']] = $f['grupo'];
            }
            $nuevas = 0;
            foreach ($resultado['filas'] as $f) {
                if (!isset($existentesTienda[mb_strtolower(trim($f['usuario']))])) {
                    $nuevas++;
                }
            }
            ?>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

                <div class="card mb-4">
                    <div class="card-header"><h3 class="card-title"><i class="bi bi-diagram-3 text-vino-700"></i> Marca de cada grupo</h3></div>
                    <div class="card-body grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <?php foreach ($gruposEnResultado as $gid => $gnombre): ?>
                            <div>
                                <label class="label"><?= e($gnombre) ?></label>
                                <input type="hidden" name="grupo_nombre[<?= $gid ?>]" value="<?= e($gnombre) ?>">
                                <select name="marca[<?= $gid ?>]" class="input w-full">
                                    <?php foreach ($marcas as $m): ?>
                                        <option value="<?= $m['id'] ?>" <?= mb_strtolower(trim($m['nombre'])) === mb_strtolower(trim($gnombre)) ? 'selected' : '' ?>><?= e($m['nombre']) ?></option>
                                    <?php endforeach; ?>
                                    <option value="nuevo">➕ Crear marca «<?= e($gnombre) ?>»</option>
                                </select>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="card overflow-hidden">
                    <div class="card-header flex items-center justify-between">
                        <h3 class="card-title">Usuarios (<?= count($resultado['filas']) ?>) · nuevas: <?= $nuevas ?></h3>
                        <div class="flex items-center gap-2">
                            <button type="button" id="selTodos" class="btn-secondary btn-sm">Marcar todas</button>
                            <button type="button" id="selNinguno" class="btn-secondary btn-sm">Quitar todas</button>
                        </div>
                    </div>
                    <div class="table-wrap">
                        <table class="table">
                            <thead><tr><th class="w-12"></th><th>Usuario (tienda)</th><th>Grupo (marca)</th><th>Correo</th><th></th></tr></thead>
                            <tbody>
                                <?php foreach ($resultado['filas'] as $i => $f): ?>
                                    <?php $yaExiste = isset($existentesTienda[mb_strtolower(trim($f['usuario']))]); ?>
                                    <tr>
                                        <td>
                                            <input type="checkbox" name="sel[<?= $i ?>]" value="1" class="tienda-check h-4 w-4 accent-vino-700" <?= $yaExiste ? 'disabled' : 'checked' ?>>
                                            <input type="hidden" name="nombre[<?= $i ?>]" value="<?= e($f['usuario']) ?>">
                                            <input type="hidden" name="correo[<?= $i ?>]" value="<?= e($f['correo']) ?>">
                                            <input type="hidden" name="grupo_id[<?= $i ?>]" value="<?= $f['grupo_id'] ?>">
                                        </td>
                                        <td class="font-medium text-stone-900"><?= e($f['usuario']) ?></td>
                                        <td><?= e($f['grupo']) ?></td>
                                        <td><?= $f['correo'] !== '' ? e($f['correo']) : '<span class="text-stone-400">—</span>' ?></td>
                                        <td><?php if ($yaExiste): ?><span class="badge-gray">ya existe</span><?php endif; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="flex justify-end gap-2 border-t border-stone-200 p-4">
                        <a href="tiendas.php" class="btn-secondary">Ver tiendas</a>
                        <button type="submit" class="btn-primary"><i class="bi bi-download"></i> Importar tiendas seleccionadas</button>
                    </div>
                </div>
            </form>
        <?php endif; ?>
    <?php endif; ?>

    <script>
        (function () {
            const g = Array.from(document.querySelectorAll('.grupo-check'));
            const bt = document.getElementById('todos'), bn = document.getElementById('ninguno');
            if (bt) bt.addEventListener('click', () => g.forEach(c => c.checked = true));
            if (bn) bn.addEventListener('click', () => g.forEach(c => c.checked = false));
            const t = Array.from(document.querySelectorAll('.tienda-check:not([disabled])'));
            const st = document.getElementById('selTodos'), sn = document.getElementById('selNinguno');
            if (st) st.addEventListener('click', () => t.forEach(c => c.checked = true));
            if (sn) sn.addEventListener('click', () => t.forEach(c => c.checked = false));
        })();
    </script>
<?php endif; ?>
<?php
$contenido = ob_get_clean();
require __DIR__ . '/../app/views/layout.php';
