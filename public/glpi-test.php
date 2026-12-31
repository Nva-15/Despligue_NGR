<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

$glpi = $config['glpi'] ?? [];
$resultado = null;
$usuarioPrueba = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validar($_POST['csrf'] ?? null)) {
        flash('La sesión expiró, intente nuevamente.', 'warning');
        redirigir('glpi-test.php');
    }

    $accion = $_POST['accion'] ?? '';

    if ($accion === 'guardar') {
        config_guardar($db, 'glpi_activo', isset($_POST['activo']) ? '1' : '0');
        config_guardar($db, 'glpi_url', trim($_POST['url'] ?? ''));
        if (trim($_POST['app_token'] ?? '') !== '') {
            config_guardar($db, 'glpi_app_token', trim($_POST['app_token']));
        }
        if (trim($_POST['user_token'] ?? '') !== '') {
            config_guardar($db, 'glpi_user_token', trim($_POST['user_token']));
        }
        flash('Configuración de GLPI guardada.', 'success');
        redirigir('glpi-test.php');
    }

    if ($accion === 'probar') {
        $usuarioPrueba = trim($_POST['usuario'] ?? '');
        $resultado = glpi_probar($glpi, $db, $usuarioPrueba, $_POST['clave'] ?? '');
    }
}

$mapa = $db->query('SELECT perfil_glpi, permisos, activo FROM roles_glpi_map ORDER BY perfil_glpi')->fetchAll();
$permNombre = ['admin' => 'Edición total', 'ver' => 'Solo ver', 'ninguno' => 'Sin acceso'];

$titulo = 'Acceso GLPI';
$activo = 'glpi';

ob_start();
?>
<div class="page-header">
    <div>
        <h2 class="page-title">Acceso GLPI</h2>
        <p class="page-subtitle">Configura y prueba la conexión con GLPI. El token se guarda en la base de datos, no en el código.</p>
    </div>
</div>

<div class="grid gap-4 lg:grid-cols-2">
    <div class="space-y-4">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Configuración de GLPI</h3></div>
            <div class="card-body">
                <form method="post" class="space-y-4">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="accion" value="guardar">
                    <label class="flex items-center gap-2 text-sm font-medium text-stone-700">
                        <input type="checkbox" name="activo" class="size-4 rounded border-stone-300" <?= !empty($glpi['activo']) ? 'checked' : '' ?>> Activar ingreso con GLPI
                    </label>
                    <div>
                        <label for="url" class="label">URL de la API (apirest.php)</label>
                        <input id="url" name="url" type="text" value="<?= e($glpi['url'] ?? '') ?>" class="input" placeholder="https://helpdesk.ngr.com.pe/apirest.php">
                    </div>
                    <div>
                        <label for="app_token" class="label">App-Token <span class="text-stone-400">(cliente API)</span></label>
                        <input id="app_token" name="app_token" type="password" class="input" autocomplete="off" placeholder="<?= !empty($glpi['app_token']) ? '•••••• guardado — dejar en blanco para conservarlo' : 'opcional según tu GLPI' ?>">
                    </div>
                    <div>
                        <label for="user_token" class="label">User-Token <span class="text-stone-400">(servicio, para traer data)</span></label>
                        <input id="user_token" name="user_token" type="password" class="input" autocomplete="off" placeholder="<?= !empty($glpi['user_token']) ? '•••••• guardado — dejar en blanco para conservarlo' : 'token personal de GLPI' ?>">
                    </div>
                    <p class="field-help">Los tokens guardados no se muestran. Deja el campo en blanco para conservar el actual, o escribe uno nuevo para reemplazarlo.</p>
                    <div class="flex justify-end">
                        <button type="submit" class="btn-primary"><i class="bi bi-save"></i> Guardar</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="card-title">Estado actual</h3></div>
            <div class="card-body space-y-2 text-sm">
                <div class="flex items-center justify-between"><span class="text-stone-500">Ingreso con GLPI</span><span class="<?= !empty($glpi['activo']) ? 'badge-green' : 'badge-gray' ?>"><?= !empty($glpi['activo']) ? 'Activo' : 'Inactivo' ?></span></div>
                <div class="flex items-center justify-between"><span class="text-stone-500">URL</span><span class="<?= !empty($glpi['url']) ? 'badge-green' : 'badge-amber' ?>"><?= !empty($glpi['url']) ? e($glpi['url']) : 'falta' ?></span></div>
                <div class="flex items-center justify-between"><span class="text-stone-500">App-Token</span><span class="<?= !empty($glpi['app_token']) ? 'badge-green' : 'badge-gray' ?>"><?= !empty($glpi['app_token']) ? 'definido' : 'no definido' ?></span></div>
                <div class="flex items-center justify-between"><span class="text-stone-500">User-Token</span><span class="<?= !empty($glpi['user_token']) ? 'badge-green' : 'badge-gray' ?>"><?= !empty($glpi['user_token']) ? 'definido' : 'no definido' ?></span></div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="card-title">Prueba de ingreso</h3></div>
            <div class="card-body">
                <form method="post" class="space-y-4">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="accion" value="probar">
                    <div>
                        <label for="usuario" class="label">Usuario de GLPI</label>
                        <input id="usuario" name="usuario" type="text" value="<?= e($usuarioPrueba) ?>" required class="input" autocomplete="off">
                    </div>
                    <div>
                        <label for="clave" class="label">Contraseña de GLPI</label>
                        <input id="clave" name="clave" type="password" required class="input" autocomplete="off">
                        <p class="field-help">Solo se usa para esta prueba. No se guarda.</p>
                    </div>
                    <div class="flex justify-end">
                        <button type="submit" class="btn-primary"><i class="bi bi-plug"></i> Probar conexión</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="space-y-4">
        <?php if ($resultado): ?>
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Resultado</h3>
                    <span class="<?= $resultado['exito'] ? 'badge-green' : 'badge-amber' ?>"><?= $resultado['exito'] ? 'Ingreso correcto' : 'No pasó' ?></span>
                </div>
                <div class="card-body space-y-3">
                    <?php foreach ($resultado['pasos'] as $p): ?>
                        <div class="flex items-start gap-3">
                            <i class="bi <?= $p['ok'] ? 'bi-check-circle-fill text-emerald-500' : 'bi-x-circle-fill text-red-500' ?> mt-0.5"></i>
                            <div>
                                <p class="text-sm font-medium text-stone-900"><?= e($p['nombre']) ?></p>
                                <p class="text-sm text-stone-500"><?= e($p['detalle']) ?></p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php $ult = end($resultado['pasos']); if (!$resultado['exito'] && ($pista = glpi_pista($ult['detalle'] ?? ''))): ?>
                        <div class="alert-warning"><i class="bi bi-lightbulb"></i><span><?= e($pista) ?></span></div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header"><h3 class="card-title">Perfiles de GLPI → permiso</h3></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Perfil en GLPI</th><th>Permiso</th><th>Activo</th></tr></thead>
                    <tbody>
                        <?php foreach ($mapa as $r): ?>
                            <tr>
                                <td class="font-medium text-stone-900"><?= e($r['perfil_glpi']) ?></td>
                                <td><?= e($permNombre[$r['permisos']] ?? $r['permisos']) ?></td>
                                <td><span class="<?= $r['activo'] ? 'badge-green' : 'badge-gray' ?>"><?= $r['activo'] ? 'Sí' : 'No' ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php
$contenido = ob_get_clean();
require __DIR__ . '/../app/views/layout.php';
