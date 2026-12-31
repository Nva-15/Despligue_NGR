<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

$marcas = marcas_todas($db, true);
$filtroMarca = (int) ($_GET['marca'] ?? 0) ?: null;
$tiendas = tiendas_listar($db, ['marca' => $filtroMarca], 1000, 0);
$resultados = [];
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validar($_POST['csrf'] ?? null)) {
        $error = 'La sesión expiró, intente nuevamente.';
    } else {
        $ids = array_values(array_filter(array_map('intval', (array) ($_POST['tiendas'] ?? []))));
        $accion = in_array($_POST['accion'] ?? '', ['copiar', 'script', 'sql'], true) ? $_POST['accion'] : '';
        $cuenta = ($_POST['cuenta'] ?? 'admin') === 'caja' ? 'caja' : 'admin';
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
                    $cred = credenciales_descifradas(credenciales_obtener($db, $tid), $config['cripto_clave']);

                    if ($accion === 'sql') {
                        $sql = trim($_POST['sql_texto']);
                        $r = despliegue_sql($cred, (string) $t['ip'], $sql);
                        $resultados[] = ['tienda' => $t['nombre'], 'ip' => $t['ip'], 'ok' => $r['ok'], 'sql' => $r, 'salida' => $r['ok'] ? $r['mensaje'] : $r['mensaje']];
                        despliegue_registrar($db, $usuarioSesion, $t, 'sql', null, $sql, $r['ok'], $r['ok'] ? $r['mensaje'] : $r['mensaje']);
                        continue;
                    }

                    $usuario = $cuenta === 'caja' ? ($cred['usuario_caja'] ?? '') : ($cred['usuario_admin'] ?? '');
                    $pass = $cuenta === 'caja' ? ($cred['clave_caja'] ?? '') : ($cred['clave_admin'] ?? '');

                    if ($accion === 'copiar') {
                        $acc = ['tipo' => 'copiar', 'origen' => $origenTmp, 'destino' => trim($_POST['destino'])];
                        $detalle = 'Copiar ' . basename($origenTmp) . ' → ' . trim($_POST['destino']);
                    } else {
                        $acc = ['tipo' => 'script', 'archivo' => $origenTmp, 'ext' => $ext];
                        $detalle = 'Ejecutar script .' . $ext;
                    }

                    $r = despliegue_ps_remoto((string) $t['ip'], (string) $usuario, (string) $pass, $acc);
                    $resultados[] = ['tienda' => $t['nombre'], 'ip' => $t['ip'], 'ok' => $r['ok'], 'salida' => $r['salida']];
                    despliegue_registrar($db, $usuarioSesion, $t, $accion, $cuenta, $detalle, $r['ok'], $r['salida']);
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
        <div class="card lg:col-span-2">
            <div class="card-header">
                <h3 class="card-title"><i class="bi bi-shop text-vino-700"></i> Tiendas</h3>
                <form method="get" class="flex items-center gap-2">
                    <select name="marca" class="select w-auto py-1.5" onchange="this.form.submit()">
                        <option value="">Todas las marcas</option>
                        <?php foreach ($marcas as $m): ?>
                            <option value="<?= $m['id'] ?>" <?= (string) $filtroMarca === (string) $m['id'] ? 'selected' : '' ?>><?= e($m['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
            <div class="flex items-center gap-3 border-b border-stone-100 px-4 py-2 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" id="chkTodas" class="h-4 w-4 accent-vino-700"> Seleccionar todas</label>
                <span class="text-stone-400">·</span>
                <span class="text-stone-500"><span id="conteoSel">0</span> seleccionadas</span>
            </div>
            <div class="max-h-[28rem] space-y-1 overflow-auto p-3">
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

        <div class="card lg:col-span-3">
            <div class="card-header"><h3 class="card-title"><i class="bi bi-rocket-takeoff text-vino-700"></i> Acción</h3></div>
            <div class="card-body space-y-4">
                <div>
                    <label class="label">Cuenta para conectarse (archivos y scripts)</label>
                    <div class="flex gap-4">
                        <label class="flex items-center gap-2 text-sm"><input type="radio" name="cuenta" value="admin" class="accent-vino-700" checked> .\administrador</label>
                        <label class="flex items-center gap-2 text-sm"><input type="radio" name="cuenta" value="caja" class="accent-vino-700"> .\caja</label>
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
                    <div>
                        <label for="sql_texto" class="label">Consulta SQL (usa la base de datos configurada en cada tienda)</label>
                        <textarea id="sql_texto" name="sql_texto" rows="5" class="textarea font-mono text-xs" placeholder="SELECT TOP 10 * FROM ventas"></textarea>
                    </div>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="btn-primary" id="btnEjecutar"><i class="bi bi-play-fill"></i> Ejecutar</button>
                </div>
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
