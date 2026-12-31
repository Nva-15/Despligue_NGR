<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

$error = null;
$editar = (int) ($_GET['editar'] ?? 0);
$tipo = $editar ? tipo_conexion_obtener($db, $editar) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validar($_POST['csrf'] ?? null)) {
        $error = 'La sesión expiró, intente nuevamente.';
    } elseif (($_POST['accion'] ?? '') === 'eliminar') {
        tipo_conexion_eliminar($db, (int) $_POST['id']);
        flash('Tipo de conexión eliminado.', 'success');
        redirigir('tipos.php');
    } else {
        $id = (int) ($_POST['id'] ?? 0);
        $nombre = trim($_POST['nombre'] ?? '');

        if ($nombre === '') {
            $error = 'El nombre del tipo es obligatorio.';
        } else {
            tipo_conexion_guardar($db, [
                'id' => $id ?: null,
                'nombre' => $nombre,
                'usa_chip' => isset($_POST['usa_chip']) ? 1 : 0,
                'activo' => isset($_POST['activo']) ? 1 : 0,
            ]);
            flash($id ? 'Tipo actualizado.' : 'Tipo creado.', 'success');
            redirigir('tipos.php');
        }
    }
}

$tipos = tipos_conexion_todos($db);

$titulo = 'Tipos de conexión';
$activo = 'tipos';

ob_start();
?>
<div class="page-header">
    <div>
        <h2 class="page-title">Tipos de conexión</h2>
        <p class="page-subtitle">Los que usan chip piden número de chip; el resto, CID</p>
    </div>
</div>

<?php if ($error): ?>
    <div class="alert-danger mb-4"><i class="bi bi-exclamation-triangle"></i><span><?= e($error) ?></span></div>
<?php endif; ?>

<div class="grid gap-4 lg:grid-cols-3">
    <div class="lg:col-span-1">
        <div class="card">
            <div class="card-header"><h3 class="card-title"><i class="bi bi-ethernet text-vino-700"></i> <?= $tipo ? 'Editar tipo' : 'Nuevo tipo' ?></h3></div>
            <div class="card-body">
                <form method="post" class="space-y-4">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="id" value="<?= e((string) ($tipo['id'] ?? '')) ?>">
                    <div>
                        <label for="nombre" class="label">Nombre *</label>
                        <input id="nombre" name="nombre" type="text" class="input" required value="<?= e($_POST['nombre'] ?? $tipo['nombre'] ?? '') ?>" placeholder="Fibra, Router 4G, Satelital…">
                    </div>
                    <label class="flex items-center gap-2 text-sm text-stone-700">
                        <input type="checkbox" name="usa_chip" value="1" class="checkbox" <?= $tipo && (int) $tipo['usa_chip'] === 1 ? 'checked' : '' ?>> Usa chip (pide número de chip)
                    </label>
                    <label class="flex items-center gap-2 text-sm text-stone-700">
                        <input type="checkbox" name="activo" value="1" class="checkbox" <?= !$tipo || (int) $tipo['activo'] === 1 ? 'checked' : '' ?>> Activo
                    </label>
                    <div class="flex gap-2">
                        <button type="submit" class="btn-primary flex-1"><i class="bi bi-check-lg"></i> Guardar</button>
                        <?php if ($tipo): ?>
                            <a href="tipos.php" class="btn-secondary">Cancelar</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="lg:col-span-2">
        <div class="card">
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr><th>Tipo</th><th>Pide</th><th>Estado</th><th class="text-right">Acciones</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tipos as $t): ?>
                            <tr>
                                <td class="font-medium text-stone-900"><?= e($t['nombre']) ?></td>
                                <td><?= (int) $t['usa_chip'] === 1 ? '<span class="badge-blue">Número de chip</span>' : '<span class="badge-gray">CID</span>' ?></td>
                                <td><?= (int) $t['activo'] === 1 ? '<span class="badge-green">Activo</span>' : '<span class="badge-gray">Inactivo</span>' ?></td>
                                <td>
                                    <div class="flex items-center justify-end gap-1">
                                        <a href="tipos.php?editar=<?= $t['id'] ?>" class="btn-icon accion-editar" title="Editar"><i class="bi bi-pencil-square"></i></a>
                                        <form method="post" onsubmit="return confirm('¿Eliminar el tipo <?= e(addslashes($t['nombre'])) ?>?');" class="inline">
                                            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="accion" value="eliminar">
                                            <input type="hidden" name="id" value="<?= $t['id'] ?>">
                                            <button type="submit" class="btn-icon accion-eliminar" title="Eliminar"><i class="bi bi-trash3"></i></button>
                                        </form>
                                    </div>
                                </td>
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
