<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

$marcas = marcas_todas($db, true);
$filtroMarca = (int) ($_GET['marca'] ?? 0) ?: null;
$tiendas = tiendas_listar($db, ['marca' => null], 2000, 0);
$gdb = config_db_obtener($db, $config['cripto_clave']);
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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'cancelar_prog') {
    if (csrf_validar($_POST['csrf'] ?? null)) {
        if (programacion_cancelar($db, (int) ($_POST['prog_id'] ?? 0))) {
            flash('Programación cancelada.', 'success');
        } else {
            flash('No se pudo cancelar: ya se ejecutó o no existe.', 'warning');
        }
    }
    redirigir('despliegue.php' . ($filtroMarca ? '?marca=' . $filtroMarca : ''));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'cancelar_ejec') {
    if (csrf_validar($_POST['csrf'] ?? null)) {
        if (programacion_cancelar_ejecucion($db, (int) ($_POST['job_id'] ?? 0))) {
            flash('Ejecución cancelada.', 'success');
        } else {
            flash('La ejecución ya había terminado.', 'warning');
        }
    }
    redirigir('despliegue.php?panel=1');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'reintentar_job') {
    if (csrf_validar($_POST['csrf'] ?? null)) {
        $nuevo = programacion_reintentar($db, (int) ($_POST['job_id'] ?? 0));
        if ($nuevo) {
            $db->prepare("UPDATE despliegue_programacion SET estado = 'en_proceso', iniciado_en = NOW() WHERE id = ?")->execute([$nuevo]);
            redirigir('despliegue.php?ejec=' . $nuevo);
        }
        flash('No hay tiendas con error para reintentar.', 'warning');
    }
    redirigir('despliegue.php?panel=1');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validar($_POST['csrf'] ?? null)) {
        $error = 'La sesión expiró, intente nuevamente.';
    } else {
        $ids = array_values(array_filter(array_map('intval', (array) ($_POST['tiendas'] ?? []))));
        $accion = in_array($_POST['accion'] ?? '', ['copiar', 'script', 'sql', 'winrm', 'pixelpos', 'servicios', 'backup'], true) ? $_POST['accion'] : '';
        $cuenta = in_array($_POST['cuenta'] ?? 'auto', ['auto', 'admin', 'caja'], true) ? $_POST['cuenta'] : 'auto';
        $modo = in_array($_POST['modo'] ?? 'winrm', ['winrm', 'tarea'], true) ? $_POST['modo'] : 'winrm';
        $cuando = ($_POST['cuando'] ?? 'ahora') === 'programar' ? 'programar' : 'ahora';
        $datosSql = ($_POST['accion'] ?? '') === 'backup' ? trim($_POST['backup_tablas'] ?? '') : trim($_POST['sql_texto'] ?? '');
        $destino = ($_POST['accion'] ?? '') === 'backup' ? trim($_POST['backup_carpeta'] ?? '') : trim($_POST['destino'] ?? '');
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
            } elseif ($accion === 'pixelpos') {
                if (empty($_FILES['archivo_pixelpos']['tmp_name']) || !is_uploaded_file($_FILES['archivo_pixelpos']['tmp_name'])) {
                    $error = 'Suba el .zip con los componentes a desplegar.';
                } elseif (strtolower(pathinfo($_FILES['archivo_pixelpos']['name'], PATHINFO_EXTENSION)) !== 'zip') {
                    $error = 'El paquete de componentes debe ser un archivo .zip.';
                } else {
                    $ext = 'zip';
                    $origenTmp = sys_get_temp_dir() . '/ngrpp_' . bin2hex(random_bytes(6)) . '.zip';
                    move_uploaded_file($_FILES['archivo_pixelpos']['tmp_name'], $origenTmp);
                }
            } elseif ($accion === 'sql' && trim($_POST['sql_texto'] ?? '') === '') {
                $error = 'Escriba la consulta SQL.';
            } elseif ($accion === 'backup' && trim($_POST['backup_tablas'] ?? '') === '') {
                $error = 'Indique al menos una tabla a respaldar.';
            }

            if (!$error && $cuando === 'programar') {
                $ts = strtotime((string) ($_POST['programado_en'] ?? ''));
                if (!$ts) {
                    $error = 'Indique la fecha y hora de la programación.';
                } elseif ($ts < time() + 30) {
                    $error = 'La fecha y hora debe ser futura.';
                }
                if ($error) {
                    if ($origenTmp && is_file($origenTmp)) {
                        @unlink($origenTmp);
                    }
                } else {
                    $origenProg = null;
                    $origenNombre = null;
                    if ($origenTmp) {
                        $origenProg = programacion_almacen() . '/' . bin2hex(random_bytes(8)) . '.' . $ext;
                        @rename($origenTmp, $origenProg);
                        $origenNombre = $accion === 'pixelpos'
                            ? basename((string) ($_FILES['archivo_pixelpos']['name'] ?? 'paquete.zip'))
                            : ($accion === 'copiar' ? basename((string) ($_FILES['archivo_copiar']['name'] ?? '')) : ('script.' . $ext));
                    }
                    programacion_crear($db, [
                        'nombre' => trim($_POST['prog_nombre'] ?? '') !== '' ? trim($_POST['prog_nombre']) : (ucfirst($accion) . ' · ' . count($ids) . ' tienda(s)'),
                        'accion' => $accion,
                        'modo' => $modo,
                        'forzar' => !empty($_POST['forzar']) ? 1 : 0,
                        'cuenta' => $cuenta,
                        'origen' => $origenProg,
                        'origen_nombre' => $origenNombre,
                        'ext' => $ext,
                        'destino' => $destino,
                        'sql_texto' => $datosSql,
                        'ids' => $ids,
                        'programado_en' => date('Y-m-d H:i:s', $ts),
                        'usuario_id' => $usuarioSesion['id'] ?? null,
                        'usuario_nombre' => $usuarioSesion['nombre'] ?? ($usuarioSesion['usuario'] ?? null),
                    ]);
                    flash('Despliegue programado para ' . date('d/m/Y H:i', $ts) . ' en ' . count($ids) . ' tienda(s).', 'success');
                    redirigir('despliegue.php' . ($filtroMarca ? '?marca=' . $filtroMarca : ''));
                }
            }

            if (!$error && $cuando === 'ahora' && in_array($accion, ['pixelpos', 'servicios'], true)) {
                $origenProg = null;
                $origenNombre = null;
                if ($origenTmp) {
                    $origenProg = programacion_almacen() . '/' . bin2hex(random_bytes(8)) . '.' . $ext;
                    @rename($origenTmp, $origenProg);
                    $origenNombre = basename((string) ($_FILES['archivo_pixelpos']['name'] ?? 'paquete.zip'));
                }
                $jid = programacion_crear($db, [
                    'nombre' => trim($_POST['prog_nombre'] ?? '') !== '' ? trim($_POST['prog_nombre']) : (ucfirst($accion) . ' · ' . count($ids) . ' tienda(s)'),
                    'accion' => $accion,
                    'modo' => $modo,
                    'forzar' => !empty($_POST['forzar']) ? 1 : 0,
                    'cuenta' => $cuenta,
                    'origen' => $origenProg,
                    'origen_nombre' => $origenNombre,
                    'ext' => $ext,
                    'destino' => $destino,
                    'sql_texto' => $datosSql,
                    'ids' => $ids,
                    'programado_en' => date('Y-m-d H:i:s'),
                    'es_inmediato' => 1,
                    'usuario_id' => $usuarioSesion['id'] ?? null,
                    'usuario_nombre' => $usuarioSesion['nombre'] ?? ($usuarioSesion['usuario'] ?? null),
                ]);
                $db->prepare("UPDATE despliegue_programacion SET estado = 'en_proceso', iniciado_en = NOW() WHERE id = ?")->execute([$jid]);
                redirigir('despliegue.php?ejec=' . $jid);
            }

            if (!$error && $cuando === 'ahora') {
                if (!empty($_SESSION['deploy_job']['origen']) && is_file($_SESSION['deploy_job']['origen'])) {
                    @unlink($_SESSION['deploy_job']['origen']);
                }
                $_SESSION['deploy_job'] = [
                    'token' => bin2hex(random_bytes(8)),
                    'tipo' => $accion,
                    'cuenta' => $cuenta,
                    'origen' => $origenTmp,
                    'ext' => $ext,
                    'destino' => $destino,
                    'sql' => $datosSql,
                    'modo' => $modo,
                    'forzar' => !empty($_POST['forzar']) ? 1 : 0,
                    'ids' => $ids,
                ];
                redirigir('despliegue.php?proceso=1');
            }
        }
    }
}

$panel = isset($_GET['panel']);
$ejecId = isset($_GET['ejec']) ? (int) $_GET['ejec'] : 0;
$job = null;
$jobId = 0;
$hechosPrevios = [];
$ejecProg = null;
if ($ejecId > 0) {
    $ejecProg = programacion_obtener($db, $ejecId);
    if ($ejecProg) {
        $job = programacion_a_job($ejecProg);
        $jobId = $ejecId;
        foreach (programacion_item_listar($db, $ejecId) as $it) {
            $hechosPrevios[] = [
                'i' => (int) $it['idx'],
                'tienda' => (string) $it['tienda'],
                'ip' => (string) $it['ip'],
                'ok' => (int) $it['ok'] === 1,
                'mensaje' => (string) $it['mensaje'],
                'salida' => (string) $it['salida'],
            ];
        }
    }
}
if ($job === null && isset($_GET['proceso']) && !empty($_SESSION['deploy_job'])) {
    $job = $_SESSION['deploy_job'];
}
$proceso = $job !== null;
$log = despliegue_log_listar($db, 40);
$programaciones = programacion_listar($db);
$panelJobs = programacion_panel_listar($db);
$panelActivos = 0;
foreach ($panelJobs as $pj) {
    if (in_array($pj['estado'], ['pendiente', 'en_proceso'], true)) {
        $panelActivos++;
    }
}
$backupRuns = backup_runs_listar();
$psOk = despliegue_powershell_bin() !== null;

$titulo = 'Despliegue';
$activo = 'despliegue';

ob_start();
?>
<div class="page-header">
    <div>
        <h2 class="page-title">Despliegue a equipos</h2>
        <p class="page-subtitle">Despliegue PixelPOS, reinicio de servicios, copia de archivos, scripts, consultas SQL y backup de tablas en las tiendas</p>
    </div>
</div>

<?php if ($panel): ?>
<div class="card">
    <div class="card-header flex items-center justify-between">
        <h3 class="card-title"><i class="bi bi-grid-1x2-fill text-vino-700"></i> Panel de despliegues</h3>
        <div class="flex items-center gap-3">
            <span id="panelAuto" class="hidden text-xs text-stone-400 sm:inline"></span>
            <a href="despliegue.php" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> Nuevo despliegue</a>
        </div>
    </div>
    <div class="p-4">
        <p class="mb-3 text-sm text-stone-500">Cada despliegue corre en el servidor en segundo plano. Puedes lanzar varias marcas a la vez; aquí ves el estado de todas y reintentas las que fallaron. La vista se actualiza sola.</p>
        <div id="panelLista" class="space-y-3"></div>
        <div id="panelVacio" class="hidden rounded-lg border border-dashed border-stone-200 p-6 text-center text-sm text-stone-400">Aún no hay despliegues en segundo plano. <a href="despliegue.php" class="text-vino-700 underline">Lanza uno</a>.</div>
    </div>
</div>
<script>
(function () {
    var CSRF = <?= json_encode(csrf_token()) ?>;
    var lista = document.getElementById('panelLista');
    var vacio = document.getElementById('panelVacio');
    var auto = document.getElementById('panelAuto');
    var abiertos = {};
    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    function accionLabel(a) { return a === 'pixelpos' ? 'PixelPOS' : (a === 'servicios' ? 'Reinicio de servicios' : a); }
    function badge(j) {
        if (j.estado === 'pendiente') return ['En cola', 'bg-stone-100 text-stone-600'];
        if (j.estado === 'en_proceso') return ['En curso', 'bg-sky-100 text-sky-700'];
        if (j.estado === 'cancelado') return ['Cancelado', 'bg-stone-100 text-stone-500'];
        if (j.estado === 'error') return ['Con errores', 'bg-red-100 text-red-700'];
        return j.err > 0 ? ['Terminado · con errores', 'bg-amber-100 text-amber-700'] : ['Completado', 'bg-emerald-100 text-emerald-700'];
    }
    function hora(s) { return s ? String(s).substring(11, 16) : ''; }
    function tarjeta(j) {
        var b = badge(j);
        var pct = j.total ? Math.round(j.procesadas * 100 / j.total) : 0;
        var activo = j.estado === 'en_proceso' || j.estado === 'pendiente';
        var barra = activo ? 'bg-sky-500' : (j.err > 0 ? 'bg-amber-500' : 'bg-emerald-500');
        var h = '<div class="rounded-lg border border-stone-200 p-3">';
        h += '<div class="flex flex-wrap items-center justify-between gap-2">';
        h += '<div class="min-w-0"><div class="truncate font-medium text-stone-800">' + esc(j.nombre) + '</div>';
        h += '<div class="text-xs text-stone-400">' + esc(accionLabel(j.accion)) + ' · ' + esc(j.modo) + (j.usuario ? (' · ' + esc(j.usuario)) : '') + (j.iniciado_en ? (' · ' + hora(j.iniciado_en)) : '') + '</div></div>';
        h += '<span class="shrink-0 inline-flex items-center rounded px-2 py-0.5 text-xs ' + b[1] + '">' + b[0] + '</span></div>';
        h += '<div class="mt-2 flex items-center gap-3 text-xs">';
        h += '<div class="h-2 flex-1 overflow-hidden rounded bg-stone-100"><div class="h-full ' + barra + '" style="width:' + pct + '%"></div></div>';
        h += '<span class="shrink-0 tabular-nums text-stone-500">' + j.procesadas + '/' + j.total + '</span>';
        h += '<span class="shrink-0 text-emerald-600">' + j.ok + ' ok</span>';
        h += '<span class="shrink-0 ' + (j.err > 0 ? 'text-red-600' : 'text-stone-400') + '">' + j.err + ' error</span>';
        h += '</div>';
        h += '<div class="mt-2 flex flex-wrap items-center gap-2">';
        h += '<a href="despliegue.php?ejec=' + j.id + '" class="btn btn-primary btn-sm"><i class="bi bi-box-arrow-up-right"></i> ' + (activo ? 'Abrir y continuar' : 'Ver ejecución') + '</a>';
        h += '<button type="button" class="btn btn-secondary btn-sm" data-det="' + j.id + '"><i class="bi bi-list-ul"></i> Ver detalle</button>';
        if (activo) {
            h += '<form method="post" class="inline"><input type="hidden" name="csrf" value="' + esc(CSRF) + '"><input type="hidden" name="form" value="cancelar_ejec"><input type="hidden" name="job_id" value="' + j.id + '"><button class="btn btn-secondary btn-sm text-red-700"><i class="bi bi-stop-circle"></i> Cancelar</button></form>';
        }
        if (j.tiene_errores && !activo) {
            h += '<form method="post" class="inline"><input type="hidden" name="csrf" value="' + esc(CSRF) + '"><input type="hidden" name="form" value="reintentar_job"><input type="hidden" name="job_id" value="' + j.id + '"><button class="btn btn-secondary btn-sm"><i class="bi bi-arrow-clockwise"></i> Reintentar errores</button></form>';
        }
        h += '</div>';
        h += '<div id="det' + j.id + '" class="mt-2 ' + (abiertos[j.id] ? '' : 'hidden') + '"></div>';
        h += '</div>';
        return h;
    }
    function render(jobs) {
        if (!jobs.length) { vacio.classList.remove('hidden'); lista.innerHTML = ''; return; }
        vacio.classList.add('hidden');
        lista.innerHTML = jobs.map(tarjeta).join('');
        Object.keys(abiertos).forEach(function (id) { if (abiertos[id]) cargarDetalle(id); });
    }
    function cargarDetalle(id) {
        var cont = document.getElementById('det' + id);
        if (!cont) return;
        fetch('despliegue-panel.php?detalle=' + id, { headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.json(); }).then(function (d) {
            if (!d.ok) { cont.innerHTML = '<div class="text-xs text-stone-400">Sin detalle.</div>'; return; }
            if (!d.detalle.length) { cont.innerHTML = '<div class="text-xs text-stone-400">Aún sin tiendas procesadas…</div>'; return; }
            var h = '<div class="rounded border border-stone-100">';
            d.detalle.forEach(function (s) {
                h += '<div class="flex items-center justify-between gap-2 border-b border-stone-50 px-2 py-1 text-xs"><span class="truncate text-stone-700">' + esc(s.tienda) + (s.ip ? (' <span class="text-stone-400">' + esc(s.ip) + '</span>') : '') + '</span><span class="shrink-0 font-medium ' + (s.ok ? 'text-emerald-600' : 'text-red-600') + '">' + esc(s.mensaje || (s.ok ? 'OK' : 'Error')) + '</span></div>';
            });
            h += '</div>';
            cont.innerHTML = h;
        }).catch(function () {});
    }
    lista.addEventListener('click', function (e) {
        var b = e.target.closest('[data-det]');
        if (!b) return;
        var id = b.getAttribute('data-det');
        var cont = document.getElementById('det' + id);
        abiertos[id] = !abiertos[id];
        cont.classList.toggle('hidden', !abiertos[id]);
        if (abiertos[id]) cargarDetalle(id);
    });
    var init = <?= json_encode(array_map(static fn ($j) => [
        'id' => (int) $j['id'], 'nombre' => $j['nombre'], 'accion' => $j['accion'], 'modo' => $j['modo'],
        'total' => (int) $j['total'], 'procesadas' => (int) $j['procesadas'], 'ok' => (int) $j['ok_count'], 'err' => (int) $j['err_count'],
        'estado' => $j['estado'], 'tiene_errores' => (int) ($j['tiene_errores'] ?? 0) === 1, 'iniciado_en' => $j['iniciado_en'], 'usuario' => $j['usuario_nombre'],
    ], $panelJobs), JSON_UNESCAPED_UNICODE) ?>;
    render(init);
    function poll() {
        fetch('despliegue-panel.php?json=1', { headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.json(); }).then(function (d) {
            if (d.ok) { render(d.jobs); auto.classList.remove('hidden'); auto.textContent = 'Actualizado ' + new Date().toLocaleTimeString(); }
        }).catch(function () {}).finally(function () { setTimeout(poll, 3000); });
    }
    setTimeout(poll, 3000);
})();
</script>
<?php elseif ($proceso): $total = count($job['ids']);
    $jobInfo = [];
    $ordenIds = array_map('intval', $job['ids']);
    if ($ordenIds) {
        $ph = implode(',', array_fill(0, count($ordenIds), '?'));
        $stmtJob = $db->prepare("SELECT id, nombre, ip FROM tiendas WHERE id IN ($ph)");
        $stmtJob->execute($ordenIds);
        $porId = [];
        foreach ($stmtJob->fetchAll() as $row) { $porId[(int) $row['id']] = $row; }
        foreach ($ordenIds as $jid) {
            $r = $porId[$jid] ?? null;
            $jobInfo[] = ['tienda' => $r['nombre'] ?? ('Tienda #' . $jid), 'ip' => (string) ($r['ip'] ?? '')];
        }
    }
?>
<style>@keyframes ngrspin{to{transform:rotate(360deg)}}.ngr-spin{display:inline-block;animation:ngrspin 1s linear infinite}</style>
<div class="card mb-4">
    <div class="card-header">
        <h3 class="card-title"><i class="bi bi-hourglass-split text-vino-700"></i> Proceso de despliegue</h3>
        <a href="<?= $jobId ? 'despliegue.php?panel=1' : 'despliegue.php' ?>" id="btnVolver" class="btn-secondary btn-sm"><i class="bi bi-arrow-left"></i> <?= $jobId ? 'Volver al panel' : 'Volver' ?></a>
    </div>
    <div class="card-body space-y-4">
        <?php if ($jobId): ?>
        <div class="flex items-start gap-2 rounded-lg border border-sky-100 bg-sky-50 px-3 py-2 text-xs text-sky-800">
            <i class="bi bi-info-circle mt-0.5"></i>
            <span>Esta ejecución avanza mientras esta vista esté abierta. Si vuelves al panel se <b>pausa</b> (no se cancela) y la retomas con <b>«Abrir y continuar»</b>; lo ya hecho se conserva. Para revisar <b>otra</b> ejecución sin pausar esta, ábrela en una <b>pestaña nueva</b>. Para detenerla de verdad usa <b>Cancelar</b>.</span>
        </div>
        <?php endif; ?>
        <div class="flex items-center justify-between text-sm">
            <span id="pEstado" class="font-medium text-stone-700"><i class="bi bi-arrow-repeat"></i> Ejecutando…</span>
            <span class="text-stone-500"><span id="pHechas">0</span>/<?= $total ?> · <span class="text-emerald-600" id="pOk">0</span> ok · <span class="text-red-600" id="pErr">0</span> error</span>
        </div>
        <div class="h-2 w-full overflow-hidden rounded-full bg-stone-200"><div id="pBar" class="h-full bg-vino-700 transition-all duration-300" style="width:0%"></div></div>
        <div class="flex flex-wrap items-center gap-2">
            <label class="flex items-center gap-2 text-sm text-stone-600">Ejecutar de
                <select id="concurrencia" class="select w-auto py-1">
                    <option value="1">1 en 1</option>
                    <option value="3">3 en 3</option>
                    <option value="5" selected>5 en 5</option>
                    <option value="10">10 en 10</option>
                    <option value="20">20 en 20</option>
                </select>
            </label>
            <label class="flex items-center gap-2 text-sm text-stone-600"><input type="checkbox" id="autoReanudar" class="h-4 w-4 rounded border-stone-300" checked> Reanudar automáticamente</label>
            <label class="flex items-center gap-2 text-sm text-stone-600"><input type="checkbox" id="incluirDetalle" class="h-4 w-4 rounded border-stone-300" checked> Incluir datos/salida en el informe</label>
            <span class="flex-1"></span>
            <button type="button" id="btnCancelar" class="btn-sm hidden rounded-lg border border-red-300 bg-white px-3 py-1.5 text-red-700 hover:bg-red-50"><i class="bi bi-stop-circle"></i> Cancelar</button>
            <button type="button" id="btnContinuar" class="btn-primary btn-sm hidden"><i class="bi bi-play-fill"></i> Continuar (<span id="nPend">0</span>)</button>
            <button type="button" id="btnReintentar" class="btn-secondary btn-sm hidden"><i class="bi bi-arrow-clockwise"></i> Reintentar errores (<span id="nErr2">0</span>)</button>
            <button type="button" id="btnExportar" class="btn-secondary btn-sm"><i class="bi bi-file-earmark-excel"></i> Exportar informe (Excel)</button>
        </div>
        <div id="rFiltro" class="flex flex-wrap items-center gap-2 text-sm">
            <span class="text-stone-500">Mostrar:</span>
            <button type="button" data-f="todos" class="fBtn btn-primary btn-sm">Todos (<span id="fTodos">0</span>)</button>
            <button type="button" data-f="ok" class="fBtn btn-secondary btn-sm">OK (<span id="fOk">0</span>)</button>
            <button type="button" data-f="error" class="fBtn btn-secondary btn-sm">Con error (<span id="fErr">0</span>)</button>
        </div>
        <div id="pLista" class="space-y-3"></div>
        <p id="pVacio" class="hidden py-6 text-center text-sm text-stone-500">No hay resultados en este filtro.</p>
        <div id="rPagi" class="hidden items-center justify-between gap-2 text-sm">
            <button type="button" id="rPrev" class="btn-secondary btn-sm disabled:opacity-40"><i class="bi bi-chevron-left"></i> Anterior</button>
            <span class="text-stone-500">Página <span id="rActual">1</span> de <span id="rTotal">1</span></span>
            <button type="button" id="rNext" class="btn-secondary btn-sm disabled:opacity-40">Siguiente <i class="bi bi-chevron-right"></i></button>
        </div>
    </div>
</div>
<script>
    (function () {
        var total = <?= $total ?>, csrf = <?= json_encode(csrf_token()) ?>, clave = 'ngr_deploy_' + <?= json_encode($job['token']) ?>;
        var jobId = <?= (int) $jobId ?>;
        var jobEstado = <?= json_encode($ejecProg['estado'] ?? '') ?>;
        var hechosPrevios = <?= json_encode($hechosPrevios, JSON_UNESCAPED_UNICODE) ?>;
        function runURL(extra) { return 'despliegue-run.php?' + extra + '&csrf=' + encodeURIComponent(csrf) + (jobId ? ('&job=' + jobId) : ''); }
        var tiendasJob = <?= json_encode($jobInfo, JSON_UNESCAPED_UNICODE) ?>;
        var jobTipo = <?= json_encode($job['tipo']) ?>;
        var jobModo = <?= json_encode($job['modo'] ?? 'winrm') ?>;
        var peekEnabled = (jobTipo === 'pixelpos' || jobTipo === 'servicios') && jobModo === 'winrm';
        var peekLive = {};
        var timeoutMs = jobTipo === 'pixelpos' ? 960000 : (jobTipo === 'servicios' ? 300000 : (jobTipo === 'backup' ? 600000 : 180000));
        var bar = document.getElementById('pBar'), hechasEl = document.getElementById('pHechas'), okc = document.getElementById('pOk'), errc = document.getElementById('pErr'), lista = document.getElementById('pLista'), estado = document.getElementById('pEstado');
        var rPrev = document.getElementById('rPrev'), rNext = document.getElementById('rNext'), rActual = document.getElementById('rActual'), rTotal = document.getElementById('rTotal'), rPagi = document.getElementById('rPagi');
        var btnReint = document.getElementById('btnReintentar'), nErr2 = document.getElementById('nErr2'), btnExport = document.getElementById('btnExportar');
        var btnCont = document.getElementById('btnContinuar'), nPend = document.getElementById('nPend');
        var btnCancelar = document.getElementById('btnCancelar');
        var autoReanudar = document.getElementById('autoReanudar');
        var incluirDetalle = document.getElementById('incluirDetalle');
        var autoTimer = null, autoStall = 0, ultimoPend = Infinity;
        var selConc = document.getElementById('concurrencia');
        var fBtns = Array.prototype.slice.call(document.querySelectorAll('.fBtn')), fTodos = document.getElementById('fTodos'), fOk = document.getElementById('fOk'), fErr = document.getElementById('fErr'), pVacio = document.getElementById('pVacio');
        var res = {}, ejecutando = false, rTam = 10, rPag = 1, fEstado = 'todos', cancelado = false, ctrls = [], enProceso = {};
        function concurrencia() { return Math.max(1, parseInt(selConc && selConc.value, 10) || 5); }

        function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
        function ordenados() { return Object.keys(res).map(Number).sort(function (a, b) { return b - a; }).map(function (k) { return res[k]; }); }
        function mostrados() { return ordenados().filter(function (r) { return fEstado === 'todos' || (fEstado === 'ok' ? r.ok : !r.ok); }); }
        function enProcesoLista() { return Object.keys(enProceso).map(Number).sort(function (a, b) { return b - a; }); }
        function listaItems() {
            var items = [];
            if (fEstado !== 'error') {
                enProcesoLista().forEach(function (i) { items.push({ __proc: true, i: i }); });
            }
            mostrados().forEach(function (r) { items.push(r); });
            return items;
        }
        function fallidos() { return Object.keys(res).map(Number).filter(function (k) { return !res[k].ok; }); }
        function pendientes() { var a = []; for (var i = 0; i < total; i++) { if (!(i in res)) a.push(i); } return a; }

        function persistir() { try { sessionStorage.setItem(clave, JSON.stringify({ res: ordenados() })); } catch (e) {} }

        function textoCopia(r) {
            var enc = r.tienda + ' (' + (r.ip || 's/IP') + ') · ' + (r.ok ? 'OK' : 'Error') + '\n';
            if (r.columnas && r.columnas.length) {
                var t = r.columnas.join('\t') + '\n';
                r.filas.forEach(function (f) { t += r.columnas.map(function (c) { return f[c] == null ? '' : f[c]; }).join('\t') + '\n'; });
                return enc + t + (r.mensaje || '');
            }
            return enc + (r.salida || r.mensaje || '');
        }
        function copiar(texto, btn) {
            var hecho = function () { var o = btn.innerHTML; btn.innerHTML = '<i class="bi bi-check2"></i> Copiado'; setTimeout(function () { btn.innerHTML = o; }, 1500); };
            if (navigator.clipboard && navigator.clipboard.writeText) { navigator.clipboard.writeText(texto).then(hecho, function () { fallback(texto); hecho(); }); }
            else { fallback(texto); hecho(); }
        }
        function fallback(texto) {
            var ta = document.createElement('textarea'); ta.value = texto; ta.style.position = 'fixed'; ta.style.opacity = '0';
            document.body.appendChild(ta); ta.select();
            try { document.execCommand('copy'); } catch (e) {}
            document.body.removeChild(ta);
        }
        function parseServicios(txt) {
            if (!txt) return null;
            var orden = [], est = {}, resultado = '';
            txt.split(/\r?\n/).forEach(function (ln) {
                var body = ln.replace(/^\s*\[[0-9:\-\/ ]+\]\s*/, '');
                var mr = body.match(/^RESULTADO:\s*(.+)$/i);
                if (mr) { resultado = mr[1].trim().replace(/\.$/, ''); return; }
                var m = body.match(/^\[([^\]]+)\]\s*(.+)$/);
                if (!m) return;
                var svc = m[1].trim(), rest = m[2].toLowerCase(), e = null;
                if (/^cuenta/i.test(svc)) return;
                if (/no existe|se omite/.test(rest)) e = 'omitido';
                else if (/deteniendo/.test(rest)) e = 'deteniendo';
                else if (/detenido/.test(rest)) e = 'detenido';
                else if (/iniciando/.test(rest)) e = 'iniciando';
                else if (/iniciado/.test(rest)) e = 'iniciado';
                else if (/ok - en ejecuc|en ejecuc/.test(rest)) e = 'ok';
                else if (/fallo|error/.test(rest)) e = 'fallo';
                else if (/estado:/.test(rest)) e = (svc in est) ? est[svc] : 'pendiente';
                if (e === null) return;
                if (!(svc in est)) orden.push(svc);
                est[svc] = e;
            });
            return orden.length ? { orden: orden, est: est, resultado: resultado } : null;
        }
        function chipEstado(nombre, label, clase) {
            return '<div class="flex items-center justify-between gap-2 border-b border-stone-100 py-0.5" style="min-width:0"><span class="truncate text-stone-700">' + esc(nombre) + '</span><span class="shrink-0 font-medium ' + clase + '">' + label + '</span></div>';
        }
        function gridEstados(items, resultado) {
            var h = '<div class="px-3 py-2 text-xs" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));column-gap:1.5rem">' + items.join('') + '</div>';
            if (resultado) h += '<div class="px-3 pb-2 text-xs text-stone-600"><i class="bi bi-check2-circle text-emerald-700"></i> ' + esc(resultado) + '</div>';
            return h;
        }
        function tablaServicios(p) {
            var est = {
                pendiente: ['En cola', 'text-stone-500'],
                deteniendo: ['Deteniendo…', 'text-amber-700'],
                detenido: ['Detenido', 'text-stone-500'],
                iniciando: ['Iniciando…', 'text-sky-700'],
                iniciado: ['Iniciado', 'text-emerald-700'],
                ok: ['En ejecución', 'text-emerald-700'],
                fallo: ['Falló', 'text-red-700'],
                omitido: ['No instalado', 'text-stone-400']
            };
            var orden = p.orden.filter(function (s) { return p.est[s] !== 'omitido'; })
                .concat(p.orden.filter(function (s) { return p.est[s] === 'omitido'; }));
            var items = orden.map(function (s) { var e = est[p.est[s]] || ['—', 'text-stone-400']; return chipEstado(s, e[0], e[1]); });
            return gridEstados(items, p.resultado);
        }
        function parsePixelpos(txt) {
            if (!txt) return null;
            var pasos = [
                ['Preparar paquete', /^=*\s*INICIO|^ZIP:|^Descomprimid|^Origen a copiar/i],
                ['Cerrar aplicaciones', /^-+\s*Cerrando aplicaciones/i],
                ['Soltar compartido', /^-+\s*Soltando el compartido/i],
                ['Detener servicios', /^-+\s*Deteniendo servicios/i],
                ['Respaldo previo', /^-+\s*Respaldo previo|^Respaldo listo/i],
                ['Copiar componentes', /^-+\s*Copiando componentes|^robocopy codigo/i],
                ['Reabrir aplicaciones', /^-+\s*Reabriendo aplicaciones|^\[reabrir/i],
                ['Iniciar servicios', /^-+\s*Iniciando servicios/i]
            ];
            var maxIdx = -1, resultado = '', visto = false;
            txt.split(/\r?\n/).forEach(function (ln) {
                var b = ln.replace(/^\s*\[[0-9:\-\/ ]+\]\s*/, '');
                var mr = b.match(/^RESULTADO:\s*(.+)$/i);
                if (mr) { resultado = mr[1].trim().replace(/\.$/, ''); visto = true; return; }
                for (var k = pasos.length - 1; k >= 0; k--) {
                    if (pasos[k][1].test(b)) { if (k > maxIdx) maxIdx = k; visto = true; break; }
                }
            });
            if (!visto) return null;
            var hecho = !!resultado;
            var est = pasos.map(function (p, idx) {
                var e = hecho || idx < maxIdx ? 'ok' : (idx === maxIdx ? 'activo' : 'pendiente');
                return { nombre: p[0], estado: e };
            });
            return { pasos: est, resultado: resultado };
        }
        function tablaPasos(p) {
            var est = { pendiente: ['En cola', 'text-stone-500'], activo: ['En curso…', 'text-sky-700'], ok: ['Hecho', 'text-emerald-700'] };
            var items = p.pasos.map(function (s, idx) { var e = est[s.estado]; return chipEstado((idx + 1) + '. ' + s.nombre, e[0], e[1]); });
            return gridEstados(items, p.resultado);
        }
        function tablaSeguimiento(txt) {
            if (jobTipo === 'servicios') { var p = parseServicios(txt); return p ? tablaServicios(p) : null; }
            if (jobTipo === 'pixelpos') { var q = parsePixelpos(txt); return q ? tablaPasos(q) : null; }
            return null;
        }
        function detalleLog(txt) {
            return '<details class="border-t border-stone-100"><summary class="cursor-pointer px-3 py-1.5 text-xs text-stone-500 hover:text-stone-700">Ver log completo</summary><pre class="max-h-72 overflow-auto whitespace-pre-wrap break-all px-3 py-2 text-xs text-stone-600">' + esc(txt) + '</pre></details>';
        }
        function tarjetaNodo(r) {
            var cls = r.ok ? 'border-emerald-200' : 'border-red-200', hd = r.ok ? 'bg-emerald-50' : 'bg-red-50', bg = r.ok ? 'badge-green' : 'badge-red';
            var html = '<div class="rounded-lg border ' + cls + ' overflow-hidden"><div class="flex items-center justify-between gap-2 px-3 py-2 ' + hd + '"><span class="font-medium text-stone-800">' + esc(r.tienda) + ' <span class="text-xs text-stone-500">' + esc(r.ip || 's/IP') + '</span></span><div class="flex items-center gap-2"><button type="button" class="btnCopiar inline-flex items-center gap-1 rounded-md border border-stone-300 bg-white px-2 py-0.5 text-xs text-stone-600 hover:bg-stone-50" title="Copiar mensaje"><i class="bi bi-clipboard"></i> Copiar</button><span class="' + bg + '">' + (r.ok ? 'OK' : 'Error') + '</span></div></div>';
            if (r.columnas && r.columnas.length) {
                html += '<div class="table-wrap max-h-72 overflow-auto"><table class="table text-xs"><thead><tr>';
                r.columnas.forEach(function (c) { html += '<th>' + esc(c) + '</th>'; });
                html += '</tr></thead><tbody>';
                r.filas.forEach(function (f) { html += '<tr>'; r.columnas.forEach(function (c) { html += '<td class="whitespace-nowrap">' + esc(f[c]) + '</td>'; }); html += '</tr>'; });
                html += '</tbody></table></div><div class="px-3 py-1.5 text-xs text-stone-500">' + esc(r.mensaje) + '</div>';
            } else {
                var tabla = tablaSeguimiento(r.salida);
                if (tabla) {
                    html += tabla + detalleLog(r.salida || r.mensaje);
                } else {
                    html += '<pre class="max-h-72 overflow-auto whitespace-pre-wrap break-all px-3 py-2 text-xs text-stone-700">' + esc(r.salida || r.mensaje) + '</pre>';
                }
            }
            html += '</div>';
            var div = document.createElement('div'); div.innerHTML = html;
            var nodo = div.firstChild;
            nodo.querySelector('.btnCopiar').addEventListener('click', function () { copiar(textoCopia(r), this); });
            return nodo;
        }
        function tarjetaProceso(i) {
            var t = tiendasJob[i] || {};
            var live = peekLive[i];
            var tablaLive = live ? tablaSeguimiento(live) : null;
            var cuerpo = tablaLive
                ? tablaLive
                : (live
                    ? '<pre class="preLive max-h-72 overflow-auto whitespace-pre-wrap break-all px-3 py-2 text-xs text-stone-700">' + esc(live) + '</pre>'
                    : '<div class="px-3 py-2 text-xs text-stone-500">Conectando al equipo, espera la respuesta…</div>');
            var html = '<div class="rounded-lg border border-amber-200 overflow-hidden"><div class="flex items-center justify-between gap-2 px-3 py-2 bg-amber-50"><span class="font-medium text-stone-800">' + esc(t.tienda || ('Tienda #' + (i + 1))) + ' <span class="text-xs text-stone-500">' + esc(t.ip || 's/IP') + '</span></span><span class="badge-amber inline-flex items-center gap-1"><i class="bi bi-arrow-repeat ngr-spin"></i> Procesando…</span></div>' + cuerpo + '</div>';
            var div = document.createElement('div'); div.innerHTML = html; return div.firstChild;
        }
        function peekLoop(i) {
            if (!peekEnabled || !enProceso[i] || res[i]) return;
            var pc = new AbortController();
            var pto = setTimeout(function () { pc.abort(); }, 20000);
            fetch('despliegue-peek.php?i=' + i + '&csrf=' + encodeURIComponent(csrf) + (jobId ? ('&job=' + jobId) : ''), { signal: pc.signal })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    clearTimeout(pto);
                    if (enProceso[i] && !res[i] && d && d.salida) { peekLive[i] = d.salida; renderLista(); }
                    if (enProceso[i] && !res[i]) setTimeout(function () { peekLoop(i); }, 2500);
                })
                .catch(function () { clearTimeout(pto); if (enProceso[i] && !res[i]) setTimeout(function () { peekLoop(i); }, 3000); });
        }
        function renderLista() {
            var arr = listaItems();
            var paginas = Math.max(1, Math.ceil(arr.length / rTam));
            if (rPag > paginas) rPag = paginas;
            if (rPag < 1) rPag = 1;
            var ini = (rPag - 1) * rTam;
            lista.innerHTML = '';
            arr.slice(ini, ini + rTam).forEach(function (r) { lista.appendChild(r.__proc ? tarjetaProceso(r.i) : tarjetaNodo(r)); });
            lista.querySelectorAll('.preLive').forEach(function (p) { p.scrollTop = p.scrollHeight; });
            pVacio.classList.toggle('hidden', arr.length !== 0);
            rActual.textContent = rPag; rTotal.textContent = paginas;
            rPrev.disabled = rPag <= 1; rNext.disabled = rPag >= paginas;
            rPagi.classList.toggle('hidden', arr.length <= rTam);
            rPagi.classList.toggle('flex', arr.length > rTam);
        }
        function pintar() {
            var arr = ordenados(), ok = 0, err = 0;
            arr.forEach(function (r) { if (r.ok) ok++; else err++; });
            okc.textContent = ok; errc.textContent = err; hechasEl.textContent = arr.length;
            bar.style.width = Math.round(arr.length / total * 100) + '%';
            nErr2.textContent = err;
            var pend = pendientes().length;
            nPend.textContent = pend;
            btnCont.classList.toggle('hidden', !(pend > 0 && !ejecutando));
            btnCancelar.classList.toggle('hidden', !ejecutando);
            fTodos.textContent = arr.length; fOk.textContent = ok; fErr.textContent = err;
            fBtns.forEach(function (bt) {
                var act = bt.getAttribute('data-f') === fEstado;
                bt.classList.toggle('btn-primary', act); bt.classList.toggle('btn-secondary', !act);
            });
            btnReint.classList.toggle('hidden', !(err > 0 && !ejecutando));
            if (ejecutando) { var enCurso = enProcesoLista().length; estado.innerHTML = '<i class="bi bi-arrow-repeat ngr-spin"></i> Ejecutando… (' + enCurso + ' en curso · ' + Math.max(0, pend - enCurso) + ' en cola)'; estado.className = 'font-medium text-stone-700'; }
            else if (cancelado && pend > 0) { estado.innerHTML = '<i class="bi bi-stop-circle"></i> Cancelado · ' + pend + ' pendiente(s)'; estado.className = 'font-medium text-red-700'; }
            else if (pend) { estado.innerHTML = '<i class="bi bi-pause-circle"></i> En pausa'; estado.className = 'font-medium text-amber-700'; }
            else if (err > 0) { estado.innerHTML = '<i class="bi bi-check-circle"></i> Completado · ' + ok + ' correctas · ' + err + ' con error'; estado.className = 'font-medium text-amber-700'; }
            else { estado.innerHTML = '<i class="bi bi-check-circle"></i> Completado · ' + ok + ' correctas'; estado.className = 'font-medium text-emerald-700'; }
        }
        function correr(cola) {
            ejecutando = true; cancelado = false; pintar();
            var activos = 0, cortado = false;
            function terminoUno(r) {
                activos--;
                if (r && r.error) { cortado = true; estado.textContent = 'Error: ' + r.error; estado.className = 'font-medium text-red-700'; }
                else if (r && typeof r.i !== 'undefined') { res[r.i] = r; delete peekLive[r.i]; if (ejecutando) rPag = 1; }
                persistir(); renderLista(); pintar();
                bombear();
            }
            function errorRes(i, mensaje, salida) {
                var t = tiendasJob[i] || {};
                return { i: i, tienda: t.tienda || ('Tienda #' + (i + 1)), ip: t.ip || '', ok: false, mensaje: mensaje, salida: salida };
            }
            function bombear() {
                if (cortado || cancelado) { if (activos === 0) { ejecutando = false; pintar(); } return; }
                if (!cola.length) { if (activos === 0) { ejecutando = false; persistir(); pintar(); programarAuto(); } return; }
                while (!cortado && !cancelado && cola.length && activos < concurrencia()) {
                    (function (i) {
                        activos++;
                        enProceso[i] = true;
                        if (peekEnabled) setTimeout(function () { peekLoop(i); }, 1500);
                        if (ejecutando) rPag = 1;
                        var ctrl = new AbortController();
                        ctrls.push(ctrl);
                        var to = setTimeout(function () { ctrl.abort(); }, timeoutMs);
                        fetch(runURL('i=' + i), { signal: ctrl.signal })
                            .then(function (r) { clearTimeout(to); return r.text().then(function (t) { return { status: r.status, text: t }; }); })
                            .then(function (o) {
                                delete enProceso[i];
                                var data = null;
                                try { data = JSON.parse(o.text); } catch (e) {}
                                if (data && (typeof data.i !== 'undefined' || data.error)) { terminoUno(data); }
                                else { terminoUno(errorRes(i, 'Respuesta no válida (HTTP ' + o.status + ')', 'HTTP ' + o.status + '\n' + (o.text ? o.text.slice(0, 3000) : '(respuesta vacía)'))); }
                            })
                            .catch(function (err) {
                                clearTimeout(to); delete enProceso[i];
                                var ab = err && err.name === 'AbortError';
                                if (ab && cancelado) { activos--; persistir(); renderLista(); pintar(); bombear(); return; }
                                terminoUno(ab
                                    ? errorRes(i, 'No respondió a tiempo', 'La tienda no respondió dentro de ' + Math.round(timeoutMs / 1000) + 's (posible cuelgue de WinRM o equipo inalcanzable).')
                                    : errorRes(i, 'Error de conexión', 'No se pudo contactar al servidor del portal: ' + (err && err.message ? err.message : 'error de red') + '.'));
                            });
                    })(cola.shift());
                }
                renderLista(); pintar();
            }
            bombear();
        }
        function programarAuto() {
            if (autoTimer) { clearTimeout(autoTimer); autoTimer = null; }
            if (cancelado || !autoReanudar.checked) return;
            var pend = pendientes().length;
            if (!pend) return;
            if (pend >= ultimoPend) { autoStall++; } else { autoStall = 0; }
            ultimoPend = pend;
            if (autoStall >= 3) {
                estado.innerHTML = '<i class="bi bi-pause-circle"></i> En pausa · ' + pend + ' sin respuesta (usa Continuar)';
                estado.className = 'font-medium text-amber-700';
                return;
            }
            var seg = 4;
            function tick() {
                if (cancelado || ejecutando || !autoReanudar.checked) { autoTimer = null; pintar(); return; }
                if (seg <= 0) { autoTimer = null; correr(pendientes()); return; }
                estado.innerHTML = '<i class="bi bi-arrow-repeat"></i> Reanudando automáticamente en ' + seg + 's… (' + pend + ' pendiente(s))';
                estado.className = 'font-medium text-stone-700';
                seg--; autoTimer = setTimeout(tick, 1000);
            }
            tick();
        }
        function continuar() {
            if (autoTimer) { clearTimeout(autoTimer); autoTimer = null; }
            autoStall = 0; ultimoPend = Infinity;
            if (!ejecutando && pendientes().length) correr(pendientes());
        }
        function cancelar() {
            if (!ejecutando) return;
            if (!confirm('¿Seguro que quieres cancelar el proceso? Se detendrá el despliegue; las tiendas ya hechas se conservan y podrás Continuar con las pendientes.')) return;
            if (autoTimer) { clearTimeout(autoTimer); autoTimer = null; }
            cancelado = true;
            jobEstado = 'cancelado';
            ctrls.forEach(function (c) { try { c.abort(); } catch (e) {} });
            ctrls = [];
            if (jobId) { try { fetch(runURL('cancelar=1'), { keepalive: true }); } catch (e) {} }
            estado.innerHTML = '<i class="bi bi-stop-circle"></i> Cancelado';
            estado.className = 'font-medium text-red-700';
        }
        function reintentar() {
            var f = fallidos();
            if (!f.length || ejecutando) return;
            f.forEach(function (k) { delete res[k]; });
            persistir(); renderLista(); pintar();
            correr(f.slice());
        }
        function textoDetalle(r) {
            if (r.columnas && r.columnas.length) {
                var lineas = [r.columnas.join(' | ')];
                (r.filas || []).forEach(function (f) { lineas.push(r.columnas.map(function (c) { return f[c] == null ? '' : f[c]; }).join(' | ')); });
                var extra = (r.mensaje || '').trim();
                return lineas.join('\n') + (extra ? '\n(' + extra + ')' : '');
            }
            return (r.salida || r.mensaje || '').trim();
        }
        function exportar() {
            var arr = mostrados();
            if (!arr.length) { alert('No hay resultados para exportar en este filtro.'); return; }
            var detalle = incluirDetalle.checked;
            var encabezados = detalle ? ['Tienda', 'IP', 'Estado', 'Mensaje', 'Detalle'] : ['Tienda', 'IP', 'Estado', 'Mensaje'];
            var filas = arr.map(function (r) {
                var base = [r.tienda, r.ip || '', r.ok ? 'OK' : 'Error', (r.salida || r.mensaje || '').replace(/\s+/g, ' ').trim()];
                if (detalle) { base.push(textoDetalle(r)); }
                return base;
            });
            var ifr = document.getElementById('dlFrame');
            if (!ifr) { ifr = document.createElement('iframe'); ifr.id = 'dlFrame'; ifr.name = 'dlFrame'; ifr.style.display = 'none'; document.body.appendChild(ifr); }
            var form = document.createElement('form');
            form.method = 'POST'; form.action = 'despliegue-informe.php'; form.target = 'dlFrame';
            function campo(n, v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = n; i.value = v; form.appendChild(i); }
            campo('csrf', csrf);
            campo('tipo', fEstado);
            campo('datos', JSON.stringify({ encabezados: encabezados, filas: filas }));
            document.body.appendChild(form);
            form.submit();
            setTimeout(function () { document.body.removeChild(form); }, 2000);
        }

        rPrev.addEventListener('click', function () { if (rPag > 1) { rPag--; renderLista(); } });
        rNext.addEventListener('click', function () { rPag++; renderLista(); });
        fBtns.forEach(function (bt) { bt.addEventListener('click', function () { fEstado = bt.getAttribute('data-f'); rPag = 1; renderLista(); pintar(); }); });
        btnCancelar.addEventListener('click', cancelar);
        autoReanudar.addEventListener('change', function () {
            if (autoReanudar.checked) { autoStall = 0; ultimoPend = Infinity; if (!ejecutando && pendientes().length) programarAuto(); }
            else if (autoTimer) { clearTimeout(autoTimer); autoTimer = null; pintar(); }
        });
        btnCont.addEventListener('click', continuar);
        btnReint.addEventListener('click', reintentar);
        btnExport.addEventListener('click', exportar);
        document.getElementById('btnVolver').addEventListener('click', function () {
            if (jobId) return;
            try { if (navigator.sendBeacon) navigator.sendBeacon(runURL('fin=1')); } catch (e) {}
        });

        if (jobId) {
            hechosPrevios.forEach(function (r) { res[r.i] = r; });
        } else {
            var guardado = null;
            try { guardado = JSON.parse(sessionStorage.getItem(clave)); } catch (e) {}
            if (guardado && guardado.res) { guardado.res.forEach(function (r) { res[r.i] = r; }); }
        }
        renderLista(); pintar();
        var pend = pendientes();
        if (pend.length && jobEstado !== 'cancelado' && jobEstado !== 'hecho' && jobEstado !== 'error') { correr(pend); }
    })();
</script>
<?php else: ?>

<?php if ($error): ?>
    <div class="alert-danger mb-4"><i class="bi bi-exclamation-triangle"></i><span><?= e($error) ?></span></div>
<?php endif; ?>

<?php if (!$psOk): ?>
    <div class="alert-warning mb-4"><i class="bi bi-info-circle"></i><span>Este servidor no tiene PowerShell disponible, así que copiar archivos y correr scripts solo funcionará cuando el portal corra en el servidor Windows con WinRM. Las consultas SQL sí funcionan desde aquí.</span></div>
<?php endif; ?>

<?php if ($panelJobs): ?>
    <a href="despliegue.php?panel=1" class="mb-4 flex items-center justify-between gap-3 rounded-lg border border-vino-200 bg-vino-50 px-4 py-3 transition hover:bg-vino-100">
        <span class="flex items-center gap-2 text-sm text-vino-800">
            <i class="bi bi-grid-1x2-fill text-vino-700"></i>
            <span><strong>Panel de despliegues</strong><?= $panelActivos ? ' · ' . $panelActivos . ' en curso' : '' ?></span>
        </span>
        <span class="btn btn-secondary btn-sm shrink-0">Ver panel <i class="bi bi-arrow-right"></i></span>
    </a>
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
                    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        <label class="acc-opt flex cursor-pointer items-center gap-2 rounded-lg border border-stone-200 px-3 py-2 text-sm"><input type="radio" name="accion" value="pixelpos" class="accent-vino-700" checked> <i class="bi bi-box-seam"></i> Desplegar PixelPOS</label>
                        <label class="acc-opt flex cursor-pointer items-center gap-2 rounded-lg border border-stone-200 px-3 py-2 text-sm"><input type="radio" name="accion" value="servicios" class="accent-vino-700"> <i class="bi bi-arrow-repeat"></i> Reiniciar servicios</label>
                        <label class="acc-opt flex cursor-pointer items-center gap-2 rounded-lg border border-stone-200 px-3 py-2 text-sm"><input type="radio" name="accion" value="copiar" class="accent-vino-700"> <i class="bi bi-files"></i> Copiar archivo</label>
                        <label class="acc-opt flex cursor-pointer items-center gap-2 rounded-lg border border-stone-200 px-3 py-2 text-sm"><input type="radio" name="accion" value="script" class="accent-vino-700"> <i class="bi bi-terminal"></i> Script .ps1/.bat</label>
                        <label class="acc-opt flex cursor-pointer items-center gap-2 rounded-lg border border-stone-200 px-3 py-2 text-sm"><input type="radio" name="accion" value="sql" class="accent-vino-700"> <i class="bi bi-database"></i> Consulta SQL</label>
                        <label class="acc-opt flex cursor-pointer items-center gap-2 rounded-lg border border-stone-200 px-3 py-2 text-sm"><input type="radio" name="accion" value="backup" class="accent-vino-700"> <i class="bi bi-hdd-stack"></i> Backup de tablas</label>
                        <label class="acc-opt flex cursor-pointer items-center gap-2 rounded-lg border border-stone-200 px-3 py-2 text-sm"><input type="radio" name="accion" value="winrm" class="accent-vino-700"> <i class="bi bi-pc-display"></i> Preparar WinRM</label>
                    </div>
                </div>

                <div data-panel="pixelpos" class="space-y-3">
                    <div class="alert-info"><i class="bi bi-info-circle"></i><span>Despliega los componentes de <b>PixelPOS</b> en el server de cada tienda: cierra las apps en orden, <b>suelta el compartido D:\PixelPos</b> (desconecta las cajas), detiene servicios, respalda y reemplaza con <b>robocopy</b> (no borra lo demás), reconecta, <b>reabre las apps por su acceso directo del escritorio</b> (visibles, no en segundo plano) e inicia los servicios. Se adapta a server, módulo y PJ.</span></div>
                    <div>
                        <label for="archivo_pixelpos" class="label">Paquete de componentes (.zip)</label>
                        <input id="archivo_pixelpos" name="archivo_pixelpos" type="file" accept=".zip" class="input">
                        <p class="mt-1 text-xs text-stone-500">Se fusiona dentro de D:\PixelPos (incluye subcarpetas como Imagen_Talones). No borra lo que no venga en el .zip.</p>
                    </div>
                    <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="forzar" value="1" class="mt-0.5 accent-vino-700"> <span>Forzar la liberación del compartido reiniciando el servicio <b>Servidor</b> si algún archivo queda en uso (desconecta todas las cajas de golpe).</span></label>
                </div>

                <div data-panel="servicios" class="hidden space-y-3">
                    <div class="alert-info"><i class="bi bi-info-circle"></i><span>Reinicia los servicios de PixelPOS en el server de cada tienda (<code>spooler, APILocalService, ASSA_Comanda, ASSA_Sovos, ASSA_KioskoNGR, Servicio_PJ</code>). El servicio que no exista en el equipo se omite, no cuenta como error.</span></div>
                </div>

                <div data-panel="copiar" class="hidden space-y-3">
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

                <div data-panel="backup" class="hidden space-y-3">
                    <div class="alert-info"><i class="bi bi-info-circle"></i><span>Respalda las tablas indicadas de la base de datos de cada tienda (mismo acceso global que la consulta SQL). Cada tabla se guarda como un <b>.sql que restaura solo los datos</b> (vacía la tabla y reinserta; no la crea ni la elimina), con el nombre <code>tienda_tabla_fecha-hora.sql</code>. Úsalo para revertir un UPDATE. Luego lo descargas como ZIP en la tarjeta <b>Backups</b>.</span></div>
                    <div>
                        <label for="backup_tablas" class="label">Tablas a respaldar</label>
                        <textarea id="backup_tablas" name="backup_tablas" rows="5" class="textarea font-mono text-xs" placeholder="d_configuracion&#10;d_ngr_agregadores&#10;d_valida&#10;d_magento"></textarea>
                        <p class="mt-1 text-xs text-stone-500">Una por línea o separadas por coma. Nombres con espacios o caracteres raros se omiten y se avisan.</p>
                    </div>
                    <div>
                        <label for="backup_carpeta" class="label">Carpeta donde guardar <span class="font-normal text-stone-400">(opcional)</span></label>
                        <input id="backup_carpeta" name="backup_carpeta" type="text" class="input" placeholder="D:\Respaldos\NGR  o  \\servidor\respaldos">
                        <p class="mt-1 text-xs text-stone-500">Ruta <b>en el servidor del portal</b> (carpeta local o recurso de red al que el portal tenga acceso). Si la dejas vacía, se guarda en el portal y la descargas como ZIP en la tarjeta <b>Backups</b>. En ambos casos el resultado te dirá la ruta exacta.</p>
                    </div>
                </div>

                <div data-panel="winrm" class="hidden space-y-3">
                    <div class="alert-info"><i class="bi bi-info-circle"></i><span>Habilita PowerShell Remoting (WinRM) en las tiendas seleccionadas <b>de forma remota</b>, usando la cuenta administrador de los accesos globales por WMI/DCOM (no requiere que WinRM ya esté activo). Necesario solo una vez por equipo, antes de copiar archivos o correr scripts.</span></div>
                    <div class="alert-warning"><i class="bi bi-exclamation-triangle"></i><span>El servidor debe poder alcanzar el puerto 135 (WMI/DCOM) de cada tienda y tener bien configurada la clave de administrador. Después de prepararlas, recuerda confiar en sus IPs en el servidor (TrustedHosts).</span></div>
                </div>

                <div id="bloqueModo" class="hidden space-y-1">
                    <label class="label">Modo de ejecución</label>
                    <div class="flex flex-col gap-2 sm:flex-row sm:gap-5">
                        <label class="flex items-start gap-2 text-sm"><input type="radio" name="modo" value="winrm" class="mt-0.5 accent-vino-700" checked> <span><b>WinRM directo</b> · más rápido; corre en memoria, sin dejar el script en la tienda.</span></label>
                        <label class="flex items-start gap-2 text-sm"><input type="radio" name="modo" value="tarea" class="mt-0.5 accent-vino-700"> <span><b>Tarea local</b> · el portal deja el paquete y lo corre como tarea local; suele ser más tolerante con el antivirus.</span></label>
                    </div>
                </div>

                <div class="space-y-2 rounded-lg border border-stone-200 p-3">
                    <label class="label">¿Cuándo?</label>
                    <div class="flex flex-col gap-2 sm:flex-row sm:gap-5">
                        <label class="flex items-center gap-2 text-sm"><input type="radio" name="cuando" value="ahora" class="accent-vino-700" checked> Ejecutar ahora</label>
                        <label class="flex items-center gap-2 text-sm"><input type="radio" name="cuando" value="programar" class="accent-vino-700"> Programar para una fecha y hora</label>
                    </div>
                    <div id="bloqueProgramar" class="hidden grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="programado_en" class="label">Fecha y hora</label>
                            <input id="programado_en" name="programado_en" type="datetime-local" class="input">
                            <p class="mt-1 text-xs text-stone-500">Se ejecutará solo, a esa hora, en las tiendas seleccionadas. Ideal para la madrugada.</p>
                        </div>
                        <div>
                            <label for="prog_nombre" class="label">Nombre (opcional)</label>
                            <input id="prog_nombre" name="prog_nombre" type="text" class="input" placeholder="Ej.: Despliegue Bembos madrugada">
                        </div>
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
                <select id="filtroMarca" class="select w-auto py-1.5">
                    <option value="">Todas las marcas</option>
                    <?php foreach ($marcas as $m): ?>
                        <option value="<?= $m['id'] ?>" <?= (string) $filtroMarca === (string) $m['id'] ? 'selected' : '' ?>><?= e($m['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php
            $sistemasMaestro = array_map(static fn ($s) => (string) $s['nombre'], sistemas_todos($db));
            $sistemasPresentes = array_filter(array_map(static fn ($t) => (string) $t['sistema_nombre'], $tiendas));
            $sistemasTiendas = array_values(array_unique(array_merge($sistemasMaestro, $sistemasPresentes)));
            sort($sistemasTiendas);
            ?>
            <div class="space-y-2 border-b border-stone-100 p-2">
                <div class="relative">
                    <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-stone-400"></i>
                    <input type="text" id="buscaTienda" class="input pl-9! py-1.5" placeholder="Buscar tienda o IP…" autocomplete="off">
                </div>
                <div class="flex gap-2">
                    <select id="filtroSistema" class="select py-1.5">
                        <option value="">Todos los sistemas</option>
                        <?php foreach ($sistemasTiendas as $s): ?>
                            <option value="<?= e($s) ?>"><?= e($s) ?></option>
                        <?php endforeach; ?>
                        <option value="__sin__">Sin sistema</option>
                    </select>
                    <label class="flex shrink-0 items-center gap-2 whitespace-nowrap text-sm text-stone-600"><input type="checkbox" id="soloSel" class="h-4 w-4 accent-vino-700"> Solo seleccionadas</label>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2 border-b border-stone-100 px-3 py-2 text-sm">
                <button type="button" id="btnMarcar" class="btn-secondary btn-sm"><i class="bi bi-check2-square"></i> Marcar filtradas</button>
                <button type="button" id="btnQuitar" class="btn-secondary btn-sm"><i class="bi bi-square"></i> Quitar filtradas</button>
                <span class="flex-1"></span>
                <span class="text-stone-500"><span id="conteoSel">0</span> sel. de <span id="conteoVis"><?= count($tiendas) ?></span></span>
            </div>
            <div id="listaTiendas" class="min-h-[10rem] space-y-1 p-3">
                <?php if (!$tiendas): ?>
                    <p class="p-4 text-sm text-stone-500">No hay tiendas.</p>
                <?php endif; ?>
                <?php foreach ($tiendas as $t): ?>
                    <label class="flex items-center gap-2 rounded px-2 py-1.5 text-sm hover:bg-stone-50" data-sistema="<?= e((string) $t['sistema_nombre']) ?>" data-marca="<?= (int) $t['marca_id'] ?>">
                        <input type="checkbox" name="tiendas[]" value="<?= $t['id'] ?>" class="chk-tienda h-4 w-4 accent-vino-700" <?= $t['ip'] ? '' : 'disabled title="Sin IP"' ?>>
                        <span class="font-medium text-stone-800"><?= e($t['nombre']) ?></span>
                        <?php if ($t['sistema_nombre']): ?><span class="badge-gray text-[10px]"><?= e((string) $t['sistema_nombre']) ?></span><?php endif; ?>
                        <span class="ml-auto text-xs tabular-nums text-stone-500"><?= e($t['ip'] ?: 'sin IP') ?></span>
                    </label>
                <?php endforeach; ?>
                <p id="sinResultados" class="hidden p-4 text-sm text-stone-500">Ninguna tienda coincide con la búsqueda.</p>
            </div>
            <?php if ($tiendas): ?>
                <div class="flex items-center justify-between gap-2 border-t border-stone-100 px-3 py-2 text-sm">
                    <button type="button" id="pgPrev" class="btn-secondary btn-sm disabled:opacity-40"><i class="bi bi-chevron-left"></i> Anterior</button>
                    <span class="text-stone-500">Página <span id="pgActual">1</span> de <span id="pgTotal">1</span></span>
                    <button type="button" id="pgNext" class="btn-secondary btn-sm disabled:opacity-40">Siguiente <i class="bi bi-chevron-right"></i></button>
                </div>
            <?php endif; ?>
        </div>
    </div>
</form>

<?php
$accLabel = ['pixelpos' => 'Desplegar PixelPOS', 'servicios' => 'Reiniciar servicios', 'copiar' => 'Copiar archivo', 'script' => 'Script', 'sql' => 'SQL', 'winrm' => 'Preparar WinRM'];
$estBadge = ['pendiente' => 'badge-amber', 'en_proceso' => 'badge-amber', 'hecho' => 'badge-green', 'error' => 'badge-red', 'cancelado' => 'badge-gray'];
$estTxt = ['pendiente' => 'Pendiente', 'en_proceso' => 'En proceso', 'hecho' => 'Hecho', 'error' => 'Con error', 'cancelado' => 'Cancelado'];
?>
<div class="card mt-4">
    <div class="card-header"><h3 class="card-title"><i class="bi bi-calendar-event text-vino-700"></i> Despliegues programados</h3></div>
    <div class="table-wrap">
        <table class="table text-sm">
            <thead><tr><th>Nombre</th><th>Acción</th><th>Tiendas</th><th>Programado</th><th>Estado</th><th></th></tr></thead>
            <tbody>
                <?php if (!$programaciones): ?>
                    <tr><td colspan="6" class="py-6 text-center text-stone-400">No hay despliegues programados.</td></tr>
                <?php else: ?>
                    <?php foreach ($programaciones as $p): ?>
                        <tr>
                            <td><?= e($p['nombre']) ?><?= $p['origen_nombre'] ? '<div class="text-xs text-stone-400">' . e($p['origen_nombre']) . '</div>' : '' ?></td>
                            <td><span class="badge-gray"><?= e($accLabel[$p['accion']] ?? $p['accion']) ?></span> <span class="text-xs text-stone-500"><?= $p['modo'] === 'tarea' ? 'tarea local' : 'WinRM' ?></span></td>
                            <td><?= (int) $p['total'] ?></td>
                            <td><?= e(date('d/m/Y H:i', strtotime((string) $p['programado_en']))) ?></td>
                            <td>
                                <span class="<?= $estBadge[$p['estado']] ?? 'badge-gray' ?>"><?= e($estTxt[$p['estado']] ?? $p['estado']) ?></span>
                                <?php if ($p['resumen']): ?><div class="text-xs text-stone-500"><?= e($p['resumen']) ?></div><?php endif; ?>
                            </td>
                            <td class="text-right">
                                <?php if ($p['estado'] === 'pendiente'): ?>
                                    <form method="post" onsubmit="return confirm('¿Cancelar esta programación?');" class="inline">
                                        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                                        <input type="hidden" name="form" value="cancelar_prog">
                                        <input type="hidden" name="prog_id" value="<?= (int) $p['id'] ?>">
                                        <button type="submit" class="btn-secondary btn-sm"><i class="bi bi-x-circle"></i> Cancelar</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php $bkFmt = static function (int $b): string { if ($b >= 1048576) return round($b / 1048576, 1) . ' MB'; if ($b >= 1024) return round($b / 1024) . ' KB'; return $b . ' B'; }; ?>
<div class="card mt-4">
    <div class="card-header"><h3 class="card-title"><i class="bi bi-hdd-stack text-vino-700"></i> Backups de tablas</h3></div>
    <div class="table-wrap">
        <table class="table text-sm">
            <thead><tr><th>Backup</th><th>Archivos</th><th>Tamaño</th><th>Fecha</th><th></th></tr></thead>
            <tbody>
                <?php if (!$backupRuns): ?>
                    <tr><td colspan="5" class="py-6 text-center text-stone-400">Aún no hay backups generados.</td></tr>
                <?php else: ?>
                    <?php foreach ($backupRuns as $r): ?>
                        <tr>
                            <td class="font-mono text-xs"><?= e($r['token']) ?></td>
                            <td><?= (int) $r['archivos'] ?></td>
                            <td><?= e($bkFmt((int) $r['tam'])) ?></td>
                            <td><?= $r['fecha'] ? e(date('d/m/Y H:i', (int) $r['fecha'])) : '—' ?></td>
                            <td class="text-right"><a class="btn-secondary btn-sm" href="despliegue-backup-zip.php?run=<?= urlencode((string) $r['token']) ?>"><i class="bi bi-download"></i> ZIP</a></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card mt-4">
    <div class="card-header"><h3 class="card-title"><i class="bi bi-clock-history text-vino-700"></i> Historial</h3></div>
    <div class="table-wrap">
        <table class="table text-sm">
            <thead><tr><th>Fecha</th><th>Usuario</th><th>Tienda</th><th>Acción</th><th>Detalle</th><th>Resultado</th></tr></thead>
            <tbody id="histBody">
                <?php if (!$log): ?>
                    <tr><td colspan="6"><div class="empty-state py-6"><i class="bi bi-clock-history text-2xl"></i><p>Sin despliegues todavía.</p></div></td></tr>
                <?php endif; ?>
                <?php foreach ($log as $l): ?>
                    <tr class="hist-fila">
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
    <?php if (count($log) > 10): ?>
        <div class="flex items-center justify-between gap-2 border-t border-stone-100 px-3 py-2 text-sm">
            <button type="button" id="hPrev" class="btn-secondary btn-sm disabled:opacity-40"><i class="bi bi-chevron-left"></i> Anterior</button>
            <span class="text-stone-500">Página <span id="hActual">1</span> de <span id="hTotal">1</span></span>
            <button type="button" id="hNext" class="btn-secondary btn-sm disabled:opacity-40">Siguiente <i class="bi bi-chevron-right"></i></button>
        </div>
    <?php endif; ?>
</div>

<script>
    (function () {
        var hFilas = Array.prototype.slice.call(document.querySelectorAll('#histBody .hist-fila'));
        var hPrev = document.getElementById('hPrev'), hNext = document.getElementById('hNext'), hActual = document.getElementById('hActual'), hTotal = document.getElementById('hTotal');
        if (hFilas.length) {
            var hTam = 10, hPag = 1, hPaginas = Math.max(1, Math.ceil(hFilas.length / hTam));
            function hRender() {
                hFilas.forEach(function (f, idx) { f.style.display = (idx >= (hPag - 1) * hTam && idx < hPag * hTam) ? '' : 'none'; });
                if (hActual) hActual.textContent = hPag;
                if (hTotal) hTotal.textContent = hPaginas;
                if (hPrev) hPrev.disabled = hPag <= 1;
                if (hNext) hNext.disabled = hPag >= hPaginas;
            }
            if (hPrev) hPrev.addEventListener('click', function () { if (hPag > 1) { hPag--; hRender(); } });
            if (hNext) hNext.addEventListener('click', function () { if (hPag < hPaginas) { hPag++; hRender(); } });
            hRender();
        }
    })();

    (function () {
        var registros = Array.prototype.slice.call(document.querySelectorAll('#listaTiendas label')).map(function (lab) {
            return { lab: lab, cb: lab.querySelector('.chk-tienda'), texto: lab.textContent.toLowerCase(), sistema: (lab.getAttribute('data-sistema') || '').toLowerCase(), marca: (lab.getAttribute('data-marca') || '') };
        }).filter(function (r) { return r.cb; });
        var seleccionables = registros.filter(function (r) { return !r.cb.disabled; });
        var btnMarcar = document.getElementById('btnMarcar'), btnQuitar = document.getElementById('btnQuitar');
        var conteo = document.getElementById('conteoSel');
        var visc = document.getElementById('conteoVis');
        var busca = document.getElementById('buscaTienda');
        var filtroSistema = document.getElementById('filtroSistema');
        var filtroMarca = document.getElementById('filtroMarca');
        var soloSel = document.getElementById('soloSel');
        var sinRes = document.getElementById('sinResultados');
        var pgPrev = document.getElementById('pgPrev'), pgNext = document.getElementById('pgNext'), pgActual = document.getElementById('pgActual'), pgTotal = document.getElementById('pgTotal');
        var tam = 20, pagina = 1, q = '', sis = '', mar = filtroMarca ? filtroMarca.value : '';

        function coincideSistema(r) {
            if (sis === '') return true;
            if (sis === '__sin__') return r.sistema === '';
            return r.sistema === sis;
        }
        function coincideMarca(r) { return mar === '' || r.marca === mar; }
        function filtrados() {
            return registros.filter(function (r) {
                return (q === '' || r.texto.indexOf(q) !== -1) && coincideSistema(r) && coincideMarca(r);
            });
        }
        function filtradosSel() { return filtrados().filter(function (r) { return !r.cb.disabled; }); }
        function vista() { return (soloSel && soloSel.checked) ? filtrados().filter(function (r) { return r.cb.checked; }) : filtrados(); }
        function actualizar() { conteo.textContent = seleccionables.filter(function (r) { return r.cb.checked; }).length; }
        function render() {
            var fil = vista();
            var paginas = Math.max(1, Math.ceil(fil.length / tam));
            if (pagina > paginas) pagina = paginas;
            if (pagina < 1) pagina = 1;
            registros.forEach(function (r) { r.lab.style.display = 'none'; });
            var ini = (pagina - 1) * tam;
            fil.slice(ini, ini + tam).forEach(function (r) { r.lab.style.display = ''; });
            if (visc) visc.textContent = fil.length;
            if (sinRes) sinRes.classList.toggle('hidden', fil.length !== 0);
            if (pgActual) pgActual.textContent = pagina;
            if (pgTotal) pgTotal.textContent = paginas;
            if (pgPrev) pgPrev.disabled = pagina <= 1;
            if (pgNext) pgNext.disabled = pagina >= paginas;
        }
        if (btnMarcar) btnMarcar.addEventListener('click', function () { filtradosSel().forEach(function (r) { r.cb.checked = true; }); actualizar(); render(); });
        if (btnQuitar) btnQuitar.addEventListener('click', function () { filtradosSel().forEach(function (r) { r.cb.checked = false; }); actualizar(); render(); });
        seleccionables.forEach(function (r) { r.cb.addEventListener('change', function () { actualizar(); if (soloSel && soloSel.checked) render(); }); });
        if (busca) busca.addEventListener('input', function () { q = busca.value.trim().toLowerCase(); pagina = 1; render(); });
        if (filtroSistema) filtroSistema.addEventListener('change', function () { sis = filtroSistema.value.toLowerCase(); pagina = 1; render(); });
        if (filtroMarca) filtroMarca.addEventListener('change', function () { mar = filtroMarca.value; pagina = 1; render(); });
        if (soloSel) soloSel.addEventListener('change', function () { pagina = 1; render(); });
        if (pgPrev) pgPrev.addEventListener('click', function () { if (pagina > 1) { pagina--; render(); } });
        if (pgNext) pgNext.addEventListener('click', function () { pagina++; render(); });
        actualizar();
        render();

        var paneles = { pixelpos: document.querySelector('[data-panel=pixelpos]'), servicios: document.querySelector('[data-panel=servicios]'), copiar: document.querySelector('[data-panel=copiar]'), script: document.querySelector('[data-panel=script]'), sql: document.querySelector('[data-panel=sql]'), backup: document.querySelector('[data-panel=backup]'), winrm: document.querySelector('[data-panel=winrm]') };
        var bloqueModo = document.getElementById('bloqueModo');
        function pintar() {
            var v = document.querySelector('input[name=accion]:checked').value;
            Object.keys(paneles).forEach(function (k) { paneles[k].classList.toggle('hidden', k !== v); });
            bloqueModo.classList.toggle('hidden', v !== 'pixelpos' && v !== 'servicios');
        }
        document.querySelectorAll('input[name=accion]').forEach(function (r) { r.addEventListener('change', pintar); });
        pintar();

        var bloqueProg = document.getElementById('bloqueProgramar');
        var btnEjec = document.getElementById('btnEjecutar');
        function esProgramar() { return document.querySelector('input[name=cuando]:checked').value === 'programar'; }
        function pintarCuando() {
            var p = esProgramar();
            bloqueProg.classList.toggle('hidden', !p);
            btnEjec.innerHTML = p ? '<i class="bi bi-calendar-check"></i> Programar' : '<i class="bi bi-play-fill"></i> Ejecutar';
        }
        document.querySelectorAll('input[name=cuando]').forEach(function (r) { r.addEventListener('change', pintarCuando); });
        pintarCuando();

        document.getElementById('formDespliegue').addEventListener('submit', function (e) {
            var n = seleccionables.filter(function (r) { return r.cb.checked; }).length;
            if (n === 0) { e.preventDefault(); alert('Selecciona al menos una tienda.'); return; }
            var v = document.querySelector('input[name=accion]:checked').value;
            var nombres = { pixelpos: 'Desplegar PixelPOS', servicios: 'Reiniciar servicios', copiar: 'Copiar archivo', script: 'Script .ps1/.bat', sql: 'Consulta SQL', backup: 'Backup de tablas', winrm: 'Preparar WinRM' };
            if (esProgramar()) {
                var f = document.getElementById('programado_en').value;
                if (!f) { e.preventDefault(); alert('Indica la fecha y hora de la programación.'); return; }
                if (!confirm('Vas a PROGRAMAR "' + (nombres[v] || v) + '" para ' + f.replace('T', ' ') + ' en ' + n + ' tienda(s). ¿Continuar?')) { e.preventDefault(); }
            } else if (!confirm('Vas a ejecutar "' + (nombres[v] || v) + '" ahora en ' + n + ' tienda(s). ¿Continuar?')) {
                e.preventDefault();
            }
        });
    })();
</script>
<?php endif; ?>
<?php
$contenido = ob_get_clean();
require __DIR__ . '/../app/views/layout.php';
