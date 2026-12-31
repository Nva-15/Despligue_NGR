<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_login();

$id = (int) ($_GET['id'] ?? 0);
$tienda = $id ? tienda_obtener($db, $id) : null;

if ($id && !$tienda) {
    flash('La tienda no existe.', 'warning');
    redirigir('tiendas.php');
}

$marcas = marcas_todas($db, true);
$sistemas = sistemas_todos($db, true);
$error = null;

$valor = fn (string $campo) => e($_POST[$campo] ?? $tienda[$campo] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validar($_POST['csrf'] ?? null)) {
        $error = 'La sesión expiró, intente nuevamente.';
    } else {
        $limpio = fn (string $c) => trim($_POST[$c] ?? '') !== '' ? trim($_POST[$c]) : null;
        $estado = in_array($_POST['estado'] ?? '', ['activo', 'inactivo', 'mantenimiento'], true) ? $_POST['estado'] : 'activo';

        $d = [
            'id' => $id ?: null,
            'nombre' => trim($_POST['nombre'] ?? ''),
            'marca_id' => $limpio('marca_id'),
            'sistema_id' => $limpio('sistema_id'),
            'ip' => $limpio('ip'),
            'direccion' => $limpio('direccion'),
            'codigo_sap' => $limpio('codigo_sap'),
            'serie_sunat' => $limpio('serie_sunat'),
            'cod_sunat' => $limpio('cod_sunat'),
            'ho' => $limpio('ho'),
            'sucursal' => $limpio('sucursal'),
            'serie_doc_manuales' => $limpio('serie_doc_manuales'),
            'cid' => $limpio('cid'),
            'correo' => $limpio('correo'),
            'estado' => $estado,
            'mantenimiento_hasta' => $estado === 'mantenimiento' ? $limpio('mantenimiento_hasta') : null,
            'observacion_mantenimiento' => $estado === 'mantenimiento' ? $limpio('observacion_mantenimiento') : null,
        ];

        if ($d['nombre'] === '') {
            $error = 'El nombre de la tienda es obligatorio.';
        } else {
            $nuevoId = tienda_guardar($db, $d);
            flash($id ? 'Tienda actualizada.' : 'Tienda creada.', 'success');
            redirigir('tiendas.php');
        }
    }
}

$estadoActual = $_POST['estado'] ?? $tienda['estado'] ?? 'activo';

$titulo = $id ? 'Editar tienda' : 'Nueva tienda';
$activo = 'tiendas';

ob_start();
?>
<div class="page-header">
    <div>
        <h2 class="page-title"><?= $id ? 'Editar tienda' : 'Nueva tienda' ?></h2>
        <p class="page-subtitle"><?= $id ? e($tienda['nombre']) : 'Registrar una tienda nueva' ?></p>
    </div>
    <a href="tiendas.php" class="btn-secondary"><i class="bi bi-arrow-left"></i> Volver</a>
</div>

<?php if ($error): ?>
    <div class="alert-danger mb-4"><i class="bi bi-exclamation-triangle"></i><span><?= e($error) ?></span></div>
<?php endif; ?>

<form method="post" class="space-y-4">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

    <div class="card">
        <div class="card-header"><h3 class="card-title"><i class="bi bi-shop text-vino-700"></i> Datos generales</h3></div>
        <div class="card-body grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label for="nombre" class="label">Tienda *</label>
                <input id="nombre" name="nombre" type="text" class="input" required value="<?= $valor('nombre') ?>">
            </div>
            <div>
                <label for="marca_id" class="label">Marca</label>
                <select id="marca_id" name="marca_id" class="select">
                    <option value="">— Sin marca —</option>
                    <?php foreach ($marcas as $m): ?>
                        <option value="<?= $m['id'] ?>" <?= (string) ($_POST['marca_id'] ?? $tienda['marca_id'] ?? '') === (string) $m['id'] ? 'selected' : '' ?>><?= e($m['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="sistema_id" class="label">Sistema</label>
                <select id="sistema_id" name="sistema_id" class="select">
                    <option value="">— Sin sistema —</option>
                    <?php foreach ($sistemas as $s): ?>
                        <option value="<?= $s['id'] ?>" <?= (string) ($_POST['sistema_id'] ?? $tienda['sistema_id'] ?? '') === (string) $s['id'] ? 'selected' : '' ?>><?= e($s['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="ip" class="label">IP</label>
                <input id="ip" name="ip" type="text" class="input" value="<?= $valor('ip') ?>" placeholder="192.168.0.10">
            </div>
            <div>
                <label for="sucursal" class="label">Sucursal</label>
                <input id="sucursal" name="sucursal" type="text" class="input" value="<?= $valor('sucursal') ?>">
            </div>
            <div class="sm:col-span-2">
                <label for="direccion" class="label">Dirección</label>
                <input id="direccion" name="direccion" type="text" class="input" value="<?= $valor('direccion') ?>">
            </div>
            <div>
                <label for="correo" class="label">Correo</label>
                <input id="correo" name="correo" type="email" class="input" value="<?= $valor('correo') ?>">
            </div>
            <div>
                <label for="ho" class="label">N° HO (Head Office · Pixel)</label>
                <input id="ho" name="ho" type="text" class="input" value="<?= $valor('ho') ?>">
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3 class="card-title"><i class="bi bi-receipt text-vino-700"></i> Facturación y códigos</h3></div>
        <div class="card-body grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <label for="codigo_sap" class="label">Código SAP</label>
                <input id="codigo_sap" name="codigo_sap" type="text" class="input" value="<?= $valor('codigo_sap') ?>">
            </div>
            <div>
                <label for="serie_sunat" class="label">Serie SUNAT</label>
                <input id="serie_sunat" name="serie_sunat" type="text" class="input" value="<?= $valor('serie_sunat') ?>">
            </div>
            <div>
                <label for="cod_sunat" class="label">Cód. SUNAT</label>
                <input id="cod_sunat" name="cod_sunat" type="text" class="input" value="<?= $valor('cod_sunat') ?>">
            </div>
            <div>
                <label for="serie_doc_manuales" class="label">Serie doc. manuales</label>
                <input id="serie_doc_manuales" name="serie_doc_manuales" type="text" class="input" value="<?= $valor('serie_doc_manuales') ?>">
            </div>
            <div>
                <label for="cid" class="label">CID</label>
                <input id="cid" name="cid" type="text" class="input" value="<?= $valor('cid') ?>">
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3 class="card-title"><i class="bi bi-wrench-adjustable text-vino-700"></i> Estado</h3></div>
        <div class="card-body grid gap-4 sm:grid-cols-2">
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
                <input id="mantenimiento_hasta" name="mantenimiento_hasta" type="date" class="input" value="<?= $valor('mantenimiento_hasta') ?>">
            </div>
            <div id="campoObs" class="sm:col-span-2 <?= $estadoActual === 'mantenimiento' ? '' : 'hidden' ?>">
                <label for="observacion_mantenimiento" class="label">Observación</label>
                <textarea id="observacion_mantenimiento" name="observacion_mantenimiento" class="textarea"><?= $valor('observacion_mantenimiento') ?></textarea>
            </div>
        </div>
    </div>

    <div class="flex justify-end gap-2">
        <a href="tiendas.php" class="btn-secondary">Cancelar</a>
        <button type="submit" class="btn-primary"><i class="bi bi-check-lg"></i> Guardar</button>
    </div>
</form>

<script>
    (function () {
        var estado = document.getElementById('estado');
        var hasta = document.getElementById('campoHasta');
        var obs = document.getElementById('campoObs');
        function pintar() {
            var mant = estado.value === 'mantenimiento';
            hasta.classList.toggle('hidden', !mant);
            obs.classList.toggle('hidden', !mant);
        }
        estado.addEventListener('change', pintar);
    })();
</script>
<?php
$contenido = ob_get_clean();
require __DIR__ . '/../app/views/layout.php';
