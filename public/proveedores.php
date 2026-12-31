<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

$error = null;
$editar = (int) ($_GET['editar'] ?? 0);
$proveedor = $editar ? proveedor_obtener($db, $editar) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validar($_POST['csrf'] ?? null)) {
        $error = 'La sesión expiró, intente nuevamente.';
    } elseif (($_POST['accion'] ?? '') === 'eliminar') {
        proveedor_eliminar($db, (int) $_POST['id']);
        flash('Proveedor eliminado.', 'success');
        redirigir('proveedores.php');
    } else {
        $id = (int) ($_POST['id'] ?? 0);
        $nombre = trim($_POST['nombre'] ?? '');

        if ($nombre === '') {
            $error = 'El nombre del proveedor es obligatorio.';
        } else {
            proveedor_guardar($db, [
                'id' => $id ?: null,
                'nombre' => $nombre,
                'activo' => isset($_POST['activo']) ? 1 : 0,
            ]);
            flash($id ? 'Proveedor actualizado.' : 'Proveedor creado.', 'success');
            redirigir('proveedores.php');
        }
    }
}

$proveedores = proveedores_todos($db);

$titulo = 'Proveedores';
$activo = 'proveedores';

ob_start();
?>
<div class="page-header">
    <div>
        <h2 class="page-title">Proveedores</h2>
        <p class="page-subtitle">Empresas de internet y telefonía (Claro, Movistar, Fiberlux, Starlink…)</p>
    </div>
</div>

<?php if ($error): ?>
    <div class="alert-danger mb-4"><i class="bi bi-exclamation-triangle"></i><span><?= e($error) ?></span></div>
<?php endif; ?>

<div class="grid gap-4 lg:grid-cols-3">
    <div class="lg:col-span-1">
        <div class="card">
            <div class="card-header"><h3 class="card-title"><i class="bi bi-building text-vino-700"></i> <?= $proveedor ? 'Editar proveedor' : 'Nuevo proveedor' ?></h3></div>
            <div class="card-body">
                <form method="post" class="space-y-4">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="id" value="<?= e((string) ($proveedor['id'] ?? '')) ?>">
                    <div>
                        <label for="nombre" class="label">Nombre *</label>
                        <input id="nombre" name="nombre" type="text" class="input" required value="<?= e($_POST['nombre'] ?? $proveedor['nombre'] ?? '') ?>">
                    </div>
                    <label class="flex items-center gap-2 text-sm text-stone-700">
                        <input type="checkbox" name="activo" value="1" class="checkbox" <?= !$proveedor || (int) $proveedor['activo'] === 1 ? 'checked' : '' ?>> Activo
                    </label>
                    <div class="flex gap-2">
                        <button type="submit" class="btn-primary flex-1"><i class="bi bi-check-lg"></i> Guardar</button>
                        <?php if ($proveedor): ?>
                            <a href="proveedores.php" class="btn-secondary">Cancelar</a>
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
                        <tr><th>Proveedor</th><th>Estado</th><th class="text-right">Acciones</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($proveedores as $p): ?>
                            <tr>
                                <td class="font-medium text-stone-900"><?= e($p['nombre']) ?></td>
                                <td><?= (int) $p['activo'] === 1 ? '<span class="badge-green">Activo</span>' : '<span class="badge-gray">Inactivo</span>' ?></td>
                                <td>
                                    <div class="flex items-center justify-end gap-1">
                                        <a href="proveedores.php?editar=<?= $p['id'] ?>" class="btn-icon accion-editar" title="Editar"><i class="bi bi-pencil-square"></i></a>
                                        <form method="post" onsubmit="return confirm('¿Eliminar el proveedor <?= e(addslashes($p['nombre'])) ?>?');" class="inline">
                                            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="accion" value="eliminar">
                                            <input type="hidden" name="id" value="<?= $p['id'] ?>">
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
