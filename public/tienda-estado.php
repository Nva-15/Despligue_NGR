<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

$id = (int) ($_GET['id'] ?? 0);
$tienda = $id ? tienda_obtener($db, $id) : null;

if (!$tienda) {
    flash('La tienda no existe.', 'warning');
    redirigir('tiendas.php');
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validar($_POST['csrf'] ?? null)) {
        $error = 'La sesión expiró, intente nuevamente.';
    } else {
        $estado = in_array($_POST['estado'] ?? '', ['activo', 'inactivo', 'mantenimiento'], true) ? $_POST['estado'] : 'activo';
        $hasta = ($estado === 'mantenimiento' && trim($_POST['mantenimiento_hasta'] ?? '') !== '') ? $_POST['mantenimiento_hasta'] : null;
        $obs = ($estado === 'mantenimiento' && trim($_POST['observacion_mantenimiento'] ?? '') !== '') ? trim($_POST['observacion_mantenimiento']) : null;

        tienda_cambiar_estado($db, $id, $estado, $hasta, $obs);
        flash('Estado actualizado.', 'success');
        redirigir('tiendas.php');
    }
}

$estadoActual = $_POST['estado'] ?? $tienda['estado'];

$titulo = 'Cambiar estado';
$activo = 'tiendas';

ob_start();
?>
<div class="page-header">
    <div>
        <h2 class="page-title">Cambiar estado</h2>
        <p class="page-subtitle"><?= e($tienda['nombre']) ?></p>
    </div>
    <a href="tiendas.php" class="btn-secondary"><i class="bi bi-arrow-left"></i> Volver</a>
</div>

<?php if ($error): ?>
    <div class="alert-danger mb-4"><i class="bi bi-exclamation-triangle"></i><span><?= e($error) ?></span></div>
<?php endif; ?>

<div class="max-w-xl">
    <div class="card">
        <div class="card-body">
            <form method="post" class="space-y-4">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <div>
                    <label for="estado" class="label">Estado</label>
                    <select id="estado" name="estado" class="select">
                        <option value="activo" <?= $estadoActual === 'activo' ? 'selected' : '' ?>>Activo</option>
                        <option value="inactivo" <?= $estadoActual === 'inactivo' ? 'selected' : '' ?>>Inactivo</option>
                        <option value="mantenimiento" <?= $estadoActual === 'mantenimiento' ? 'selected' : '' ?>>Mantenimiento</option>
                    </select>
                </div>
                <div id="campoHasta" class="<?= $estadoActual === 'mantenimiento' ? '' : 'hidden' ?>">
                    <label for="mantenimiento_hasta" class="label">En mantenimiento hasta</label>
                    <input id="mantenimiento_hasta" name="mantenimiento_hasta" type="date" class="input" value="<?= e($tienda['mantenimiento_hasta'] ?? '') ?>">
                    <p class="field-help">Al pasar esta fecha, la tienda vuelve a <b>Activo</b> automáticamente.</p>
                </div>
                <div id="campoObs" class="<?= $estadoActual === 'mantenimiento' ? '' : 'hidden' ?>">
                    <label for="observacion_mantenimiento" class="label">Observación</label>
                    <textarea id="observacion_mantenimiento" name="observacion_mantenimiento" class="textarea"><?= e($tienda['observacion_mantenimiento'] ?? '') ?></textarea>
                </div>
                <div class="flex justify-end gap-2">
                    <a href="tiendas.php" class="btn-secondary">Cancelar</a>
                    <button type="submit" class="btn-primary"><i class="bi bi-check-lg"></i> Guardar estado</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    (function () {
        var estado = document.getElementById('estado');
        var hasta = document.getElementById('campoHasta');
        var obs = document.getElementById('campoObs');
        estado.addEventListener('change', function () {
            var mant = estado.value === 'mantenimiento';
            hasta.classList.toggle('hidden', !mant);
            obs.classList.toggle('hidden', !mant);
        });
    })();
</script>
<?php
$contenido = ob_get_clean();
require __DIR__ . '/../app/views/layout.php';
