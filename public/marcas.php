<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

$error = null;
$editar = (int) ($_GET['editar'] ?? 0);
$marca = $editar ? marca_obtener($db, $editar) : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validar($_POST['csrf'] ?? null)) {
        $error = 'La sesión expiró, intente nuevamente.';
    } elseif (($_POST['accion'] ?? '') === 'eliminar') {
        marca_eliminar($db, (int) $_POST['id']);
        flash('Marca eliminada.', 'success');
        redirigir('marcas.php');
    } else {
        $id = (int) ($_POST['id'] ?? 0);
        $nombre = trim($_POST['nombre'] ?? '');
        $color = preg_match('/^#[0-9A-Fa-f]{6}$/', $_POST['color'] ?? '') ? $_POST['color'] : '#9B1437';
        $logo = $_POST['logo_actual'] ?? null;

        if (($_POST['quitar_logo'] ?? '') === '1') {
            $logo = null;
        }

        if (!empty($_FILES['logo']['name']) && is_uploaded_file($_FILES['logo']['tmp_name'])) {
            $ext = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['svg', 'png', 'jpg', 'jpeg', 'webp'], true) && $_FILES['logo']['size'] <= 1048576) {
                $nombreArchivo = 'marca_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
                if (move_uploaded_file($_FILES['logo']['tmp_name'], __DIR__ . '/assets/marcas/' . $nombreArchivo)) {
                    $logo = 'assets/marcas/' . $nombreArchivo;
                }
            } else {
                $error = 'El logo debe ser SVG, PNG, JPG o WEBP y pesar menos de 1 MB.';
            }
        }

        if ($error === null && $nombre === '') {
            $error = 'El nombre de la marca es obligatorio.';
        }

        if ($error === null) {
            marca_guardar($db, [
                'id' => $id ?: null,
                'nombre' => $nombre,
                'color' => $color,
                'logo' => $logo,
                'activo' => isset($_POST['activo']) ? 1 : 0,
            ]);
            flash($id ? 'Marca actualizada.' : 'Marca creada.', 'success');
            redirigir('marcas.php');
        }
    }
}

$marcas = marcas_todas($db);
$vColor = $_POST['color'] ?? $marca['color'] ?? '#9B1437';

$titulo = 'Marcas';
$activo = 'marcas';

ob_start();
?>
<div class="page-header">
    <div>
        <h2 class="page-title">Marcas</h2>
        <p class="page-subtitle">Color y logo de cada marca</p>
    </div>
</div>

<?php if ($error): ?>
    <div class="alert-danger mb-4"><i class="bi bi-exclamation-triangle"></i><span><?= e($error) ?></span></div>
<?php endif; ?>

<div class="grid gap-4 lg:grid-cols-3">
    <div class="lg:col-span-1">
        <div class="card">
            <div class="card-header"><h3 class="card-title"><i class="bi bi-tags text-vino-700"></i> <?= $marca ? 'Editar marca' : 'Nueva marca' ?></h3></div>
            <div class="card-body">
                <form method="post" enctype="multipart/form-data" class="space-y-4">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="id" value="<?= e((string) ($marca['id'] ?? '')) ?>">
                    <input type="hidden" name="logo_actual" value="<?= e($marca['logo'] ?? '') ?>">
                    <div>
                        <label for="nombre" class="label">Nombre *</label>
                        <input id="nombre" name="nombre" type="text" class="input" required value="<?= e($_POST['nombre'] ?? $marca['nombre'] ?? '') ?>">
                    </div>
                    <div>
                        <label for="color" class="label">Color</label>
                        <div class="flex items-center gap-3">
                            <input id="color" name="color" type="color" value="<?= e($vColor) ?>" class="h-9 w-14 cursor-pointer rounded border border-stone-300 bg-superficie">
                            <span class="text-sm text-stone-500"><?= e($vColor) ?></span>
                        </div>
                    </div>
                    <div>
                        <label for="logo" class="label">Logo (opcional)</label>
                        <?php if (!empty($marca['logo'])): ?>
                            <div class="mb-2 flex items-center gap-3">
                                <img src="<?= e($marca['logo']) ?>" alt="" class="size-10 rounded object-contain ring-1 ring-stone-200">
                                <label class="flex items-center gap-1.5 text-xs text-stone-500"><input type="checkbox" name="quitar_logo" value="1" class="checkbox"> Quitar logo</label>
                            </div>
                        <?php endif; ?>
                        <input id="logo" name="logo" type="file" accept=".svg,.png,.jpg,.jpeg,.webp" class="input">
                        <p class="field-help">SVG, PNG, JPG o WEBP. Máx. 1 MB.</p>
                    </div>
                    <label class="flex items-center gap-2 text-sm text-stone-700">
                        <input type="checkbox" name="activo" value="1" class="checkbox" <?= !$marca || (int) $marca['activo'] === 1 ? 'checked' : '' ?>> Activa
                    </label>
                    <div class="flex gap-2">
                        <button type="submit" class="btn-primary flex-1"><i class="bi bi-check-lg"></i> Guardar</button>
                        <?php if ($marca): ?>
                            <a href="marcas.php" class="btn-secondary">Cancelar</a>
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
                        <tr><th>Marca</th><th>Color</th><th>Estado</th><th class="text-right">Acciones</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($marcas as $m): ?>
                            <tr>
                                <td>
                                    <span class="inline-flex items-center gap-2 font-medium text-stone-900">
                                        <?php if (!empty($m['logo'])): ?>
                                            <img src="<?= e($m['logo']) ?>" alt="" class="size-7 rounded object-contain">
                                        <?php else: ?>
                                            <span class="inline-block size-4 rounded-full" style="background:<?= e($m['color']) ?>"></span>
                                        <?php endif; ?>
                                        <?= e($m['nombre']) ?>
                                    </span>
                                </td>
                                <td class="tabular-nums text-stone-500"><?= e($m['color']) ?></td>
                                <td><?= (int) $m['activo'] === 1 ? '<span class="badge-green">Activa</span>' : '<span class="badge-gray">Inactiva</span>' ?></td>
                                <td>
                                    <div class="flex items-center justify-end gap-1">
                                        <a href="marcas.php?editar=<?= $m['id'] ?>" class="btn-icon accion-editar" title="Editar"><i class="bi bi-pencil-square"></i></a>
                                        <form method="post" onsubmit="return confirm('¿Eliminar la marca <?= e(addslashes($m['nombre'])) ?>?');" class="inline">
                                            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="accion" value="eliminar">
                                            <input type="hidden" name="id" value="<?= $m['id'] ?>">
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

<script>
    (function () {
        var color = document.getElementById('color');
        if (!color) return;
        var etiqueta = color.nextElementSibling;
        color.addEventListener('input', function () { etiqueta.textContent = color.value.toUpperCase(); });
    })();
</script>
<?php
$contenido = ob_get_clean();
require __DIR__ . '/../app/views/layout.php';
