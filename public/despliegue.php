<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

$marcas = marcas_todas($db, true);
$filtroMarca = (int) ($_GET['marca'] ?? 0) ?: null;
$tiendas = tiendas_listar($db, ['marca' => $filtroMarca], 1000, 0);
$gdb = config_db_obtener($db, $config['cripto_clave']);
$resultados = [];
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'db') {
    if (!csrf_validar($_POST['csrf'] ?? null)) {
        flash('La sesión expiró, intente nuevamente.', 'warning');
    } else {
        $motores = ['mysql', 'sqlsrv', 'pgsql', 'firebird'];
        $texto = fn (string $c) => trim($_POST[$c] ?? '') !== '' ? trim($_POST[$c]) : null;
        config_db_guardar($db, [
            'admin_usuario' => $texto('admin_usuario'),
            'admin_clave' => $texto('admin_clave'),
            'caja_usuario' => $texto('caja_usuario'),
            'caja_clave' => $texto('caja_clave'),
            'db_motor' => in_array($_POST['db_motor'] ?? '', $motores, true) ? $_POST['db_motor'] : 'mysql',
            'db_puerto' => trim($_POST['db_puerto'] ?? '') !== '' ? (string) (int) $_POST['db_puerto'] : null,
            'db_nombre' => $texto('db_nombre'),
            'db_usuario' => $texto('db_usuario'),
            'db_clave' => $texto('db_clave'),
        ], $config['cripto_clave']);
        flash('Accesos globales guardados.', 'success');
    }
    redirigir('despliegue.php' . ($filtroMarca ? '?marca=' . $filtroMarca : ''));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validar($_POST['csrf'] ?? null)) {
        $error = 'La sesión expiró, intente nuevamente.';
    } else {
        $ids = array_values(array_filter(array_map('intval', (array) ($_POST['tiendas'] ?? []))));
        $accion = in_array($_POST['accion'] ?? '', ['copiar', 'script', 'sql'], true) ? $_POST['accion'] : '';
        $cuenta = in_array($_POST['cuenta'] ?? 'auto', ['auto', 'admin', 'caja'], true) ? $_POST['cuenta'] : 'auto';
        $usuarioSesion = auth_usuario();

        if (!$ids) {
            $error = 'Seleccione al menos una tienda.';
        } elseif ($accion === '') {
            $error = 'Seleccione una acción.';
        } else {
            $origenTmp = null;
            $ext = 'ps1';

            if ($accion === 'copiar') {
                if (empty($_FILES['archivo_copiar']['tmp_name']) || !is_uploaded_file($_FILES['archivo_copiar']['tmp_name'])) {
                    $error = 'Suba el archivo a copiar.';
                } elseif (trim($_POST['destino'] ?? '') === '') {
                    $error = 'Indique la ruta de destino en el equipo.';
                } else {
                    $origenTmp = sys_get_temp_dir() . '/ngrup_' . bin2hex(random_bytes(6)) . '_' . basename($_FILES['archivo_copiar']['name']);
                    move_uploaded_file($_FILES['archivo_copiar']['tmp_name'], $origenTmp);
                }
            } elseif ($accion === 'script') {
                $texto = trim($_POST['script_texto'] ?? '');
                if (!empty($_FILES['archivo_script']['tmp_name']) && is_uploaded_file($_FILES['archivo_script']['tmp_name'])) {
                    $ext = strtolower(pathinfo($_FILES['archivo_script']['name'], PATHINFO_EXTENSION)) === 'bat' ? 'bat' : 'ps1';
                    $origenTmp = sys_get_temp_dir() . '/ngrsc_' . bin2hex(random_bytes(6)) . '.' . $ext;
                    move_uploaded_file($_FILES['archivo_script']['tmp_name'], $origenTmp);
                } elseif ($texto !== '') {
                    $ext = ($_POST['script_tipo'] ?? 'ps1') === 'bat' ? 'bat' : 'ps1';
                    $origenTmp = sys_get_temp_dir() . '/ngrsc_' . bin2hex(random_bytes(6)) . '.' . $ext;
                    file_put_contents($origenTmp, $texto);
                } else {
                    $error = 'Suba un archivo .ps1/.bat o escriba el script.';
                }
            } elseif ($accion === 'sql' && trim($_POST['sql_texto'] ?? '') === '') {
                $error = 'Escriba la consulta SQL.';
            }

            if (!$error) {
                foreach ($ids as $tid) {
                    $t = tienda_obtener($db, $tid);
                    if (!$t) {
                        continue;
                    }

                    if ($accion === 'sql') {
                        $sql = trim($_POST['sql_texto']);
                        $efectiva = [
                            'db_motor' => $gdb['db_motor'],
                            'db_host' => $t['ip'],
                            'db_puerto' => $gdb['db_puerto'],
                            'db_nombre' => $gdb['db_nombre'],
                            'db_usuario' => $gdb['db_usuario'],
                            'db_clave' => $gdb['db_clave'],
                        ];
                        $r = despliegue_sql($efectiva, (string) $t['ip'], $sql);
                        $resultados[] = ['tienda' => $t['nombre'], 'ip' => $t['ip'], 'ok' => $r['ok'], 'sql' => $r, 'salida' => $r['mensaje']];
                        despliegue_registrar($db, $usuarioSesion, $t, 'sql', null, $sql, $r['ok'], $r['mensaje']);
                        continue;
                    }

                    if ($accion === 'copiar') {
                        $acc = ['tipo' => 'copiar', 'origen' => $origenTmp, 'destino' => trim($_POST['destino'])];
                        $detalle = 'Copiar ' . basename($origenTmp) . ' → ' . trim($_POST['destino']);
                    } else {
                        $acc = ['tipo' => 'script', 'archivo' => $origenTmp, 'ext' => $ext];
                        $detalle = 'Ejecutar script .' . $ext;
                    }

                    $intentos = $cuenta === 'auto' ? ['admin', 'caja'] : [$cuenta];
                    $r = ['ok' => false, 'salida' => 'No hay usuario/clave en los accesos globales.'];
                    $cuentaUsada = null;

                    foreach ($intentos as $cta) {
                        if ($cta === 'caja') {
                            $usuario = $gdb['caja_usuario'];
                            $pass = $gdb['caja_clave'];
                        } else {
                            $usuario = $gdb['admin_usuario'];
                            $pass = $gdb['admin_clave'];
                        }
                        if (trim((string) $usuario) === '' || (string) $pass === '') {
                            continue;
                        }
                        $cuentaUsada = $cta;
                        $r = despliegue_ps_remoto((string) $t['ip'], (string) $usuario, (string) $pass, $acc);
                        if ($r['ok']) {
                            break;
                        }
                    }

                    $etiquetaCuenta = $cuenta === 'auto' ? ('auto' . ($cuentaUsada ? '→' . $cuentaUsada : '')) : $cuenta;
                    $resultados[] = ['tienda' => $t['nombre'], 'ip' => $t['ip'], 'ok' => $r['ok'], 'salida' => ($cuentaUsada ? "[cuenta: $cuentaUsada]\n" : '') . $r['salida']];
                    despliegue_registrar($db, $usuarioSesion, $t, $accion, $etiquetaCuenta, $detalle, $r['ok'], $r['salida']);
                }

                if ($origenTmp && is_file($origenTmp)) {
                    @unlink($origenTmp);
                }
            }
        }
    }
}

$log = despliegue_log_listar($db, 40);
$psOk = despliegue_powershell_bin() !== null;

$titulo = 'Despliegue';
$activo = 'despliegue';

ob_start();
?>
<div class="page-header">
    <div>
        <h2 class="page-title">Despliegue a equipos</h2>
        <p class="page-subtitle">Copia de archivos, scripts .ps1/.bat y consultas SQL en las tiendas</p>
    </div>
</div>

<?php if ($error): ?>
    <div class="alert-danger mb-4"><i class="bi bi-exclamation-triangle"></i><span><?= e($error) ?></span></div>
<?php endif; ?>

<?php if (!$psOk): ?>
    <div class="alert-warning mb-4"><i class="bi bi-info-circle"></i><span>Este servidor no tiene PowerShell disponible, así que copiar archivos y correr scripts solo funcionará cuando el portal corra en el servidor Windows con WinRM. Las consultas SQL sí funcionan desde aquí.</span></div>
<?php endif; ?>

<?php $accesosOk = trim((string) $gdb['admin_usuario']) !== '' || trim((string) $gdb['db_usuario']) !== ''; ?>
<details class="card mb-4" <?= $accesosOk ? '' : 'open' ?>>
    <summary class="card-header flex cursor-pointer select-none items-center justify-between">
        <h3 class="card-title"><i class="bi bi-database-lock text-vino-700"></i> Accesos globales · usuario y clave de administrador, caja y base de datos</h3>
        <span class="<?= $accesosOk ? 'badge-green' : 'badge-amber' ?>"><i class="bi bi-<?= $accesosOk ? 'check-circle' : 'exclamation-triangle' ?>"></i> <?= $accesosOk ? 'Configurado' : 'Falta configurar' ?></span>
    </summary>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="form" value="db">
        <div class="card-body space-y-5 border-t border-stone-100">
            <div class="alert-info"><i class="bi bi-info-circle"></i><span>Se configura una sola vez y sirve para todas las tiendas. Las claves se guardan cifradas; déjalas en blanco para conservar la actual.</span></div>

            <div>
                <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-stone-400">Cuenta administrador (.\administrador)</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="admin_usuario" class="label">Usuario administrador</label>
                        <input id="admin_usuario" name="admin_usuario" type="text" class="input" autocomplete="off" value="<?= e((string) $gdb['admin_usuario']) ?>" placeholder="administrador">
                    </div>
                    <div>
                        <label for="admin_clave" class="label">Clave administrador <?= $gdb['tiene_admin'] ? '<span class="text-emerald-600 text-xs">· guardada</span>' : '' ?></label>
                        <input id="admin_clave" name="admin_clave" type="password" class="input" autocomplete="new-password" placeholder="<?= $gdb['tiene_admin'] ? '••••••••' : '' ?>">
                    </div>
                </div>
            </div>

            <div>
                <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-stone-400">Cuenta caja (.\caja)</p>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="caja_usuario" class="label">Usuario caja</label>
                        <input id="caja_usuario" name="caja_usuario" type="text" class="input" autocomplete="off" value="<?= e((string) $gdb['caja_usuario']) ?>" placeholder="caja">
                    </div>
                    <div>
                        <label for="caja_clave" class="label">Clave caja <?= $gdb['tiene_caja'] ? '<span class="text-emerald-600 text-xs">· guardada</span>' : '' ?></label>
                        <input id="caja_clave" name="caja_clave" type="password" class="input" autocomplete="new-password" placeholder="<?= $gdb['tiene_caja'] ? '••••••••' : '' ?>">
                    </div>
                </div>
            </div>

            <div>
                <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-stone-400">Base de datos del equipo</p>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label for="db_motor" class="label">Motor</label>
                        <select id="db_motor" name="db_motor" class="select">
                            <?php foreach (['mysql' => 'MySQL / MariaDB', 'sqlsrv' => 'SQL Server', 'pgsql' => 'PostgreSQL', 'firebird' => 'Firebird'] as $k => $v): ?>
                                <option value="<?= $k ?>" <?= $gdb['db_motor'] === $k ? 'selected' : '' ?>><?= e($v) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="db_puerto" class="label">Puerto</label>
                        <input id="db_puerto" name="db_puerto" type="number" class="input" value="<?= e((string) $gdb['db_puerto']) ?>" placeholder="3306">
                    </div>
                    <div>
                        <label for="db_nombre" class="label">Base de datos</label>
                        <input id="db_nombre" name="db_nombre" type="text" class="input" value="<?= e((string) $gdb['db_nombre']) ?>">
                    </div>
                    <div>
                        <label for="db_usuario" class="label">Usuario DB</label>
                        <input id="db_usuario" name="db_usuario" type="text" class="input" autocomplete="off" value="<?= e((string) $gdb['db_usuario']) ?>">
                    </div>
                    <div>
                        <label for="db_clave" class="label">Clave DB <?= $gdb['tiene_clave'] ? '<span class="text-emerald-600 text-xs">· guardada</span>' : '' ?></label>
                        <input id="db_clave" name="db_clave" type="password" class="input" autocomplete="new-password" placeholder="<?= $gdb['tiene_clave'] ? '••••••••' : '' ?>">
                    </div>
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="btn-primary"><i class="bi bi-save"></i> Guardar accesos</button>
            </div>
        </div>
    </form>
</details>

<?php if ($resultados): ?>
    <div class="card mb-4">
        <div class="card-header"><h3 class="card-title"><i class="bi bi-list-check text-vino-700"></i> Resultado (<?= count($resultados) ?>)</h3></div>
        <div class="space-y-3 p-4">
            <?php foreach ($resultados as $r): ?>
                <div class="rounded-lg border <?= $r['ok'] ? 'border-emerald-200' : 'border-red-200' ?> overflow-hidden">
                    <div class="flex items-center justify-between gap-2 px-3 py-2 <?= $r['ok'] ? 'bg-emerald-50' : 'bg-red-50' ?>">
                        <span class="font-medium text-stone-800"><?= e($r['tienda']) ?> <span class="text-xs text-stone-500"><?= e($r['ip'] ?: 's/IP') ?></span></span>
                        <span class="<?= $r['ok'] ? 'badge-green' : 'badge-red' ?>"><?= $r['ok'] ? 'OK' : 'Error' ?></span>
                    </div>
                    <?php if (!empty($r['sql']) && $r['sql']['ok'] && $r['sql']['columnas']): ?>
                        <div class="table-wrap max-h-80 overflow-auto">
                            <table class="table text-xs">
                                <thead><tr><?php foreach ($r['sql']['columnas'] as $c): ?><th><?= e((string) $c) ?></th><?php endforeach; ?></tr></thead>
                                <tbody>
                                    <?php foreach ($r['sql']['filas'] as $fila): ?>
                                        <tr><?php foreach ($r['sql']['columnas'] as $c): ?><td class="whitespace-nowrap"><?= e((string) ($fila[$c] ?? '')) ?></td><?php endforeach; ?></tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="px-3 py-1.5 text-xs text-stone-500"><?= e($r['sql']['mensaje']) ?></div>
                    <?php else: ?>
                        <pre class="whitespace-pre-wrap break-all px-3 py-2 text-xs text-stone-700"><?= e($r['salida']) ?></pre>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="space-y-4" id="formDespliegue">
    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

    <div class="grid gap-4 lg:grid-cols-5">
        <div class="card lg:col-span-3">
            <div class="card-header"><h3 class="card-title"><i class="bi bi-rocket-takeoff text-vino-700"></i> Acción</h3></div>
            <div class="card-body space-y-4">
                <div>
                    <label class="label">Cuenta para conectarse (archivos y scripts)</label>
                    <div class="flex flex-wrap gap-4">
                        <label class="flex items-center gap-2 text-sm"><input type="radio" name="cuenta" value="auto" class="accent-vino-700" checked> Automático (admin y si falla, caja)</label>
                        <label class="flex items-center gap-2 text-sm"><input type="radio" name="cuenta" value="admin" class="accent-vino-700"> Solo .\administrador</label>
                        <label class="flex items-center gap-2 text-sm"><input type="radio" name="cuenta" value="caja" class="accent-vino-700"> Solo .\caja</label>
                    </div>
                </div>

                <div>
                    <label class="label">¿Qué deseas hacer?</label>
                    <div class="grid gap-2 sm:grid-cols-3">
                        <label class="acc-opt flex cursor-pointer items-center gap-2 rounded-lg border border-stone-200 px-3 py-2 text-sm"><input type="radio" name="accion" value="copiar" class="accent-vino-700" checked> <i class="bi bi-files"></i> Copiar archivo</label>
                        <label class="acc-opt flex cursor-pointer items-center gap-2 rounded-lg border border-stone-200 px-3 py-2 text-sm"><input type="radio" name="accion" value="script" class="accent-vino-700"> <i class="bi bi-terminal"></i> Script .ps1/.bat</label>
                        <label class="acc-opt flex cursor-pointer items-center gap-2 rounded-lg border border-stone-200 px-3 py-2 text-sm"><input type="radio" name="accion" value="sql" class="accent-vino-700"> <i class="bi bi-database"></i> Consulta SQL</label>
                    </div>
                </div>

                <div data-panel="copiar" class="space-y-3">
                    <div>
                        <label for="archivo_copiar" class="label">Archivo a copiar</label>
                        <input id="archivo_copiar" name="archivo_copiar" type="file" class="input">
                    </div>
                    <div>
                        <label for="destino" class="label">Ruta destino en el equipo</label>
                        <input id="destino" name="destino" type="text" class="input" placeholder="C:\NGR\deploy\">
                    </div>
                </div>

                <div data-panel="script" class="hidden space-y-3">
                    <div>
                        <label for="archivo_script" class="label">Subir .ps1 o .bat (opcional)</label>
                        <input id="archivo_script" name="archivo_script" type="file" accept=".ps1,.bat" class="input">
                    </div>
                    <div>
                        <label for="script_texto" class="label">…o escribir el script</label>
                        <textarea id="script_texto" name="script_texto" rows="6" class="textarea font-mono text-xs" placeholder="Write-Output 'Hola desde NGR'"></textarea>
                    </div>
                    <div>
                        <label class="label">Tipo (si lo escribes aquí)</label>
                        <div class="flex gap-4">
                            <label class="flex items-center gap-2 text-sm"><input type="radio" name="script_tipo" value="ps1" class="accent-vino-700" checked> PowerShell (.ps1)</label>
                            <label class="flex items-center gap-2 text-sm"><input type="radio" name="script_tipo" value="bat" class="accent-vino-700"> Batch (.bat)</label>
                        </div>
                    </div>
                </div>

                <div data-panel="sql" class="hidden space-y-3">
                    <div class="alert-info"><i class="bi bi-info-circle"></i><span>Usa el acceso de base de datos global (abajo). El host es la IP de cada tienda. Sirve para SELECT y también UPDATE/INSERT.</span></div>
                    <div>
                        <label for="sql_texto" class="label">Consulta o update SQL</label>
                        <textarea id="sql_texto" name="sql_texto" rows="5" class="textarea font-mono text-xs" placeholder="SELECT * FROM ventas  /  UPDATE config SET valor='x' WHERE clave='y'"></textarea>
                    </div>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="btn-primary" id="btnEjecutar"><i class="bi bi-play-fill"></i> Ejecutar</button>
                </div>
            </div>
        </div>

        <div class="card lg:col-span-2">
            <div class="card-header">
                <h3 class="card-title"><i class="bi bi-shop text-vino-700"></i> Tiendas</h3>
                <select class="select w-auto py-1.5" onchange="window.location = 'despliegue.php' + (this.value ? ('?marca=' + this.value) : '')">
                    <option value="">Todas las marcas</option>
                    <?php foreach ($marcas as $m): ?>
                        <option value="<?= $m['id'] ?>" <?= (string) $filtroMarca === (string) $m['id'] ? 'selected' : '' ?>><?= e($m['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="flex items-center gap-3 border-b border-stone-100 px-4 py-2 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" id="chkTodas" class="h-4 w-4 accent-vino-700"> Seleccionar todas</label>
                <span class="text-stone-400">·</span>
                <span class="text-stone-500"><span id="conteoSel">0</span> seleccionadas</span>
            </div>
            <div class="max-h-[22rem] space-y-1 overflow-auto p-3">
                <?php if (!$tiendas): ?>
                    <p class="p-4 text-sm text-stone-500">No hay tiendas.</p>
                <?php endif; ?>
                <?php foreach ($tiendas as $t): ?>
                    <label class="flex items-center gap-2 rounded px-2 py-1.5 text-sm hover:bg-stone-50">
                        <input type="checkbox" name="tiendas[]" value="<?= $t['id'] ?>" class="chk-tienda h-4 w-4 accent-vino-700" <?= $t['ip'] ? '' : 'disabled title="Sin IP"' ?>>
                        <span class="font-medium text-stone-800"><?= e($t['nombre']) ?></span>
                        <span class="ml-auto text-xs tabular-nums text-stone-500"><?= e($t['ip'] ?: 'sin IP') ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</form>

<div class="card mt-4">
    <div class="card-header"><h3 class="card-title"><i class="bi bi-clock-history text-vino-700"></i> Historial</h3></div>
    <div class="table-wrap max-h-96 overflow-auto">
        <table class="table text-sm">
            <thead><tr><th>Fecha</th><th>Usuario</th><th>Tienda</th><th>Acción</th><th>Detalle</th><th>Resultado</th></tr></thead>
            <tbody>
                <?php if (!$log): ?>
                    <tr><td colspan="6"><div class="empty-state py-6"><i class="bi bi-clock-history text-2xl"></i><p>Sin despliegues todavía.</p></div></td></tr>
                <?php endif; ?>
                <?php foreach ($log as $l): ?>
                    <tr>
                        <td class="whitespace-nowrap text-xs text-stone-500"><?= e(date('d/m/Y H:i', strtotime((string) $l['created_at']))) ?></td>
                        <td class="text-stone-700"><?= e($l['usuario_nombre'] ?? '—') ?></td>
                        <td class="text-stone-700"><?= e($l['tienda_nombre'] ?? '—') ?></td>
                        <td><span class="badge-gray"><?= e($l['accion']) ?><?= $l['cuenta'] ? ' · ' . e($l['cuenta']) : '' ?></span></td>
                        <td class="max-w-xs truncate text-xs text-stone-600" title="<?= e((string) $l['detalle']) ?>"><?= e((string) $l['detalle']) ?></td>
                        <td><?= $l['resultado'] === 'ok' ? '<span class="badge-green">OK</span>' : '<span class="badge-red">Error</span>' ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
    (function () {
        var chks = Array.prototype.slice.call(document.querySelectorAll('.chk-tienda:not([disabled])'));
        var todas = document.getElementById('chkTodas');
        var conteo = document.getElementById('conteoSel');
        function actualizar() {
            conteo.textContent = chks.filter(function (c) { return c.checked; }).length;
        }
        todas.addEventListener('change', function () { chks.forEach(function (c) { c.checked = todas.checked; }); actualizar(); });
        chks.forEach(function (c) { c.addEventListener('change', actualizar); });
        actualizar();

        var paneles = { copiar: document.querySelector('[data-panel=copiar]'), script: document.querySelector('[data-panel=script]'), sql: document.querySelector('[data-panel=sql]') };
        function pintar() {
            var v = document.querySelector('input[name=accion]:checked').value;
            Object.keys(paneles).forEach(function (k) { paneles[k].classList.toggle('hidden', k !== v); });
        }
        document.querySelectorAll('input[name=accion]').forEach(function (r) { r.addEventListener('change', pintar); });
        pintar();

        document.getElementById('formDespliegue').addEventListener('submit', function (e) {
            var n = chks.filter(function (c) { return c.checked; }).length;
            if (n === 0) { e.preventDefault(); alert('Selecciona al menos una tienda.'); return; }
            var v = document.querySelector('input[name=accion]:checked').value;
            if (!confirm('Vas a ejecutar "' + v + '" en ' + n + ' tienda(s). ¿Continuar?')) { e.preventDefault(); }
        });
    })();
</script>
<?php
$contenido = ob_get_clean();
require __DIR__ . '/../app/views/layout.php';
