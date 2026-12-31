<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

$id = (int) ($_GET['id'] ?? 0);
$tienda = $id ? tienda_obtener($db, $id) : null;

if ($id && !$tienda) {
    flash('La tienda no existe.', 'warning');
    redirigir('tiendas.php');
}

$cred = $id ? credenciales_obtener($db, $id) : [];
$marcas = marcas_todas($db, true);
$sistemas = sistemas_todos($db, true);
$proveedores = $id ? proveedores_todos($db, true) : [];
$tipos = $id ? tipos_conexion_todos($db, true) : [];
$conexiones = $id ? conexiones_por_tienda($db, $id) : [];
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
            'licencia_pixel' => $limpio('licencia_pixel'),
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

            $clavePost = fn (string $c) => trim($_POST[$c] ?? '') !== '' ? trim($_POST[$c]) : null;
            $motores = ['mysql', 'sqlsrv', 'pgsql', 'firebird'];
            credenciales_guardar($db, $nuevoId, [
                'usuario_admin' => $limpio('usuario_admin'),
                'clave_admin' => $clavePost('clave_admin'),
                'usuario_caja' => $limpio('usuario_caja'),
                'clave_caja' => $clavePost('clave_caja'),
                'db_motor' => in_array($_POST['db_motor'] ?? '', $motores, true) ? $_POST['db_motor'] : null,
                'db_host' => $limpio('db_host'),
                'db_puerto' => trim($_POST['db_puerto'] ?? '') !== '' ? (int) $_POST['db_puerto'] : null,
                'db_nombre' => $limpio('db_nombre'),
                'db_usuario' => $limpio('db_usuario'),
                'db_clave' => $clavePost('db_clave'),
            ], $config['cripto_clave']);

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
                <label for="licencia_pixel" class="label">Licencia Pixel</label>
                <input id="licencia_pixel" name="licencia_pixel" type="text" class="input" value="<?= $valor('licencia_pixel') ?>">
            </div>
        </div>
    </div>

    <?php $vc = fn (string $c) => e($_POST[$c] ?? $cred[$c] ?? ''); ?>
    <?php $tieneClave = fn (string $c) => !empty($cred[$c]); ?>
    <div class="card">
        <div class="card-header"><h3 class="card-title"><i class="bi bi-shield-lock text-vino-700"></i> Accesos al equipo y base de datos</h3></div>
        <div class="card-body space-y-5">
            <div class="alert-info"><i class="bi bi-info-circle"></i><span>Usuarios y claves con los que el portal se conecta al equipo para desplegar archivos, correr scripts o consultas. Las contraseñas se guardan cifradas; deja el campo en blanco para conservar la actual.</span></div>

            <div>
                <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-stone-400">Usuario administrador del equipo</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="usuario_admin" class="label">Usuario administrador</label>
                        <input id="usuario_admin" name="usuario_admin" type="text" class="input" autocomplete="off" value="<?= $vc('usuario_admin') ?>">
                    </div>
                    <div>
                        <label for="clave_admin" class="label">Clave administrador <?= $tieneClave('clave_admin') ? '<span class="text-emerald-600 text-xs">· guardada</span>' : '' ?></label>
                        <input id="clave_admin" name="clave_admin" type="password" class="input" autocomplete="new-password" placeholder="<?= $tieneClave('clave_admin') ? '••••••••' : '' ?>">
                    </div>
                </div>
            </div>

            <div>
                <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-stone-400">Usuario de caja</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="usuario_caja" class="label">Usuario caja</label>
                        <input id="usuario_caja" name="usuario_caja" type="text" class="input" autocomplete="off" value="<?= $vc('usuario_caja') ?>">
                    </div>
                    <div>
                        <label for="clave_caja" class="label">Clave caja <?= $tieneClave('clave_caja') ? '<span class="text-emerald-600 text-xs">· guardada</span>' : '' ?></label>
                        <input id="clave_caja" name="clave_caja" type="password" class="input" autocomplete="new-password" placeholder="<?= $tieneClave('clave_caja') ? '••••••••' : '' ?>">
                    </div>
                </div>
            </div>

            <div>
                <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-stone-400">Base de datos del equipo</p>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label for="db_motor" class="label">Motor</label>
                        <select id="db_motor" name="db_motor" class="select">
                            <?php $motorActual = $_POST['db_motor'] ?? $cred['db_motor'] ?? ''; ?>
                            <option value="">— Sin configurar —</option>
                            <option value="mysql" <?= $motorActual === 'mysql' ? 'selected' : '' ?>>MySQL / MariaDB</option>
                            <option value="sqlsrv" <?= $motorActual === 'sqlsrv' ? 'selected' : '' ?>>SQL Server</option>
                            <option value="pgsql" <?= $motorActual === 'pgsql' ? 'selected' : '' ?>>PostgreSQL</option>
                            <option value="firebird" <?= $motorActual === 'firebird' ? 'selected' : '' ?>>Firebird</option>
                        </select>
                    </div>
                    <div>
                        <label for="db_host" class="label">Host (vacío = IP de la tienda)</label>
                        <input id="db_host" name="db_host" type="text" class="input" value="<?= $vc('db_host') ?>" placeholder="<?= e($tienda['ip'] ?? '') ?>">
                    </div>
                    <div>
                        <label for="db_puerto" class="label">Puerto</label>
                        <input id="db_puerto" name="db_puerto" type="number" class="input" value="<?= $vc('db_puerto') ?>" placeholder="3306">
                    </div>
                    <div>
                        <label for="db_nombre" class="label">Base de datos</label>
                        <input id="db_nombre" name="db_nombre" type="text" class="input" value="<?= $vc('db_nombre') ?>">
                    </div>
                    <div>
                        <label for="db_usuario" class="label">Usuario DB</label>
                        <input id="db_usuario" name="db_usuario" type="text" class="input" autocomplete="off" value="<?= $vc('db_usuario') ?>">
                    </div>
                    <div>
                        <label for="db_clave" class="label">Clave DB <?= $tieneClave('db_clave') ? '<span class="text-emerald-600 text-xs">· guardada</span>' : '' ?></label>
                        <input id="db_clave" name="db_clave" type="password" class="input" autocomplete="new-password" placeholder="<?= $tieneClave('db_clave') ? '••••••••' : '' ?>">
                    </div>
                </div>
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

<div class="card mt-4">
    <div class="card-header"><h3 class="card-title"><i class="bi bi-hdd-network text-vino-700"></i> Conexiones de internet</h3></div>
    <?php if (!$id): ?>
        <div class="card-body text-sm text-stone-500">Guarda la tienda para agregar sus conexiones.</div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr><th>Proveedor</th><th>Tipo</th><th>CID / N° chip</th><th>Estado</th><th class="text-right">Acciones</th></tr>
                </thead>
                <tbody>
                    <?php if (!$conexiones): ?>
                        <tr><td colspan="5"><div class="empty-state py-8"><i class="bi bi-hdd-network text-2xl"></i><p>Sin conexiones todavía.</p></div></td></tr>
                    <?php endif; ?>
                    <?php foreach ($conexiones as $c): ?>
                        <tr data-con='<?= e(json_encode(["id" => $c["id"], "proveedor_id" => $c["proveedor_id"], "tipo_id" => $c["tipo_id"], "cid" => $c["cid"], "numero_chip" => $c["numero_chip"], "activo" => $c["activo"]])) ?>'>
                            <td class="font-medium text-stone-900"><?= e($c['proveedor_nombre'] ?? '—') ?></td>
                            <td><?= e($c['tipo_nombre'] ?? '—') ?></td>
                            <td class="tabular-nums text-stone-600">
                                <?php if ((int) $c['usa_chip'] === 1): ?>
                                    <span class="badge-blue"><i class="bi bi-sim"></i> <?= e($c['numero_chip'] ?: '—') ?></span>
                                <?php else: ?>
                                    <?= e($c['cid'] ?: '—') ?>
                                <?php endif; ?>
                            </td>
                            <td><?= (int) $c['activo'] === 1 ? '<span class="badge-green">Activa</span>' : '<span class="badge-gray">Inactiva</span>' ?></td>
                            <td>
                                <div class="flex items-center justify-end gap-1">
                                    <button type="button" class="btn-icon accion-editar editar-con" title="Editar"><i class="bi bi-pencil-square"></i></button>
                                    <form method="post" action="conexion-eliminar.php" onsubmit="return confirm('¿Eliminar esta conexión?');" class="inline">
                                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="id" value="<?= $c['id'] ?>">
                                        <button type="submit" class="btn-icon accion-eliminar" title="Eliminar"><i class="bi bi-trash3"></i></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="border-t border-stone-100 p-5">
            <form method="post" action="conexion-guardar.php?tienda=<?= $id ?>" id="formCon" class="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="con_id" id="con_id" value="">
                <div>
                    <label for="c_prov" class="label">Proveedor</label>
                    <select id="c_prov" name="proveedor_id" class="select">
                        <option value="">—</option>
                        <?php foreach ($proveedores as $p): ?>
                            <option value="<?= $p['id'] ?>"><?= e($p['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="c_tipo" class="label">Tipo</label>
                    <select id="c_tipo" name="tipo_id" class="select">
                        <option value="" data-chip="0">—</option>
                        <?php foreach ($tipos as $t): ?>
                            <option value="<?= $t['id'] ?>" data-chip="<?= (int) $t['usa_chip'] ?>"><?= e($t['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div id="c_cid">
                    <label for="c_cid_input" class="label">CID</label>
                    <input id="c_cid_input" name="cid" type="text" class="input">
                </div>
                <div id="c_chip" class="hidden">
                    <label for="c_chip_input" class="label">N° de chip</label>
                    <input id="c_chip_input" name="numero_chip" type="text" class="input">
                </div>
                <div class="flex gap-2 sm:col-span-2 lg:col-span-4">
                    <button type="submit" class="btn-primary" id="btnCon"><i class="bi bi-plus-lg"></i> Agregar conexión</button>
                    <button type="button" class="btn-secondary hidden" id="btnConCancelar">Cancelar edición</button>
                </div>
            </form>
        </div>
    <?php endif; ?>
</div>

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

    (function () {
        var tipo = document.getElementById('c_tipo');
        if (!tipo) return;
        var cid = document.getElementById('c_cid');
        var chip = document.getElementById('c_chip');
        var form = document.getElementById('formCon');
        var conId = document.getElementById('con_id');
        var btn = document.getElementById('btnCon');
        var cancelar = document.getElementById('btnConCancelar');

        function alternar() {
            var usa = tipo.options[tipo.selectedIndex].dataset.chip === '1';
            chip.classList.toggle('hidden', !usa);
            cid.classList.toggle('hidden', usa);
        }
        tipo.addEventListener('change', alternar);
        alternar();

        function reiniciar() {
            form.reset();
            conId.value = '';
            btn.innerHTML = '<i class="bi bi-plus-lg"></i> Agregar conexión';
            cancelar.classList.add('hidden');
            alternar();
        }
        cancelar.addEventListener('click', reiniciar);

        document.querySelectorAll('.editar-con').forEach(function (boton) {
            boton.addEventListener('click', function () {
                var d = JSON.parse(this.closest('tr').dataset.con);
                conId.value = d.id;
                document.getElementById('c_prov').value = d.proveedor_id || '';
                tipo.value = d.tipo_id || '';
                alternar();
                document.getElementById('c_cid_input').value = d.cid || '';
                document.getElementById('c_chip_input').value = d.numero_chip || '';
                btn.innerHTML = '<i class="bi bi-check-lg"></i> Actualizar';
                cancelar.classList.remove('hidden');
                form.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
        });
    })();
</script>
<?php
$contenido = ob_get_clean();
require __DIR__ . '/../app/views/layout.php';
