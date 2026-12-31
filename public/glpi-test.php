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

    $usuarioPrueba = trim($_POST['usuario'] ?? '');
    $resultado = glpi_probar($glpi, $db, $usuarioPrueba, $_POST['clave'] ?? '');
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
        <p class="page-subtitle">Prueba la conexión con GLPI sin guardar ninguna clave</p>
    </div>
</div>

<div class="grid gap-4 lg:grid-cols-2">
    <div class="space-y-4">
        <div class="card">
            <div class="card-header"><h3 class="card-title">Configuración actual</h3></div>
            <div class="card-body space-y-2 text-sm">
                <div class="flex items-center justify-between"><span class="text-stone-500">Estado</span><span class="<?= !empty($glpi['activo']) ? 'badge-green' : 'badge-gray' ?>"><?= !empty($glpi['activo']) ? 'Activo' : 'Inactivo' ?></span></div>
                <div class="flex items-center justify-between"><span class="text-stone-500">URL (apirest.php)</span><span class="<?= !empty($glpi['url']) ? 'badge-green' : 'badge-amber' ?>"><?= !empty($glpi['url']) ? e($glpi['url']) : 'falta' ?></span></div>
                <div class="flex items-center justify-between"><span class="text-stone-500">App-Token</span><span class="<?= !empty($glpi['app_token']) ? 'badge-green' : 'badge-amber' ?>"><?= !empty($glpi['app_token']) ? 'definido' : 'falta' ?></span></div>
                <p class="field-help">Estos valores se editan en <code>app/config/config.php</code> (local, fuera del repositorio). El token nunca se muestra ni se guarda aquí.</p>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="card-title">Prueba de ingreso</h3></div>
            <div class="card-body">
                <form method="post" class="space-y-4">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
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
