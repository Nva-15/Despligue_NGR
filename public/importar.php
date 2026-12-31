<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

$columnas = ['nombre', 'marca', 'sistema', 'ip', 'direccion', 'codigo_sap', 'serie_sunat', 'cod_sunat', 'ho', 'sucursal', 'serie_doc_manuales', 'licencia_pixel', 'correo', 'estado'];

$prefijoMarca = ['BB' => 'Bembos', 'CW' => 'China Wok', 'DB' => 'Don Belisario', 'DD' => 'Dunkin', 'PJ' => "Papa John's", 'PP' => 'Popeyes'];

$codigoTienda = fn (string $nombre): string => strtoupper(preg_replace('/[^A-Za-z].*$/', '', trim($nombre)));

$etiquetas = [
    'nombre' => 'Nombre / Tienda', 'marca' => 'Marca', 'sistema' => 'Sistema', 'ip' => 'IP',
    'direccion' => 'Dirección', 'codigo_sap' => 'Código SAP', 'serie_sunat' => 'Serie SUNAT',
    'cod_sunat' => 'Cód. SUNAT', 'ho' => 'HO', 'sucursal' => 'Sucursal',
    'serie_doc_manuales' => 'Serie doc. manuales', 'licencia_pixel' => 'Licencia Pixel', 'correo' => 'Correo', 'estado' => 'Estado',
];

$alias = [
    'nombre' => 'nombre', 'tienda' => 'nombre', 'nombretienda' => 'nombre', 'local' => 'nombre', 'nombredetienda' => 'nombre', 'nombredelocal' => 'nombre',
    'marca' => 'marca',
    'sistema' => 'sistema', 'pos' => 'sistema', 'sistemapos' => 'sistema',
    'ip' => 'ip', 'direccionip' => 'ip', 'ippublica' => 'ip', 'ipprivada' => 'ip',
    'direccion' => 'direccion', 'domicilio' => 'direccion', 'ubicacion' => 'direccion',
    'codigosap' => 'codigo_sap', 'sap' => 'codigo_sap', 'codsap' => 'codigo_sap',
    'seriesunat' => 'serie_sunat', 'serie' => 'serie_sunat',
    'codsunat' => 'cod_sunat', 'codigosunat' => 'cod_sunat',
    'ho' => 'ho',
    'sucursal' => 'sucursal',
    'seriedocmanuales' => 'serie_doc_manuales', 'seriemanual' => 'serie_doc_manuales', 'seriemanuales' => 'serie_doc_manuales',
    'licenciapixel' => 'licencia_pixel', 'licencia' => 'licencia_pixel', 'licpixel' => 'licencia_pixel', 'licenciapos' => 'licencia_pixel',
    'correo' => 'correo', 'email' => 'correo', 'correoelectronico' => 'correo', 'mail' => 'correo',
    'estado' => 'estado', 'situacion' => 'estado',
];

$norm = fn (string $s) => preg_replace('/[^a-z0-9]/', '', strtr(mb_strtolower(trim($s)), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n']));

if (($_GET['plantilla'] ?? '') === '1') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="plantilla-tiendas.csv"');
    $salida = fopen('php://output', 'w');
    fwrite($salida, "\xEF\xBB\xBF");
    fputcsv($salida, $columnas);
    fputcsv($salida, ['Bembos Ejemplo', 'Bembos', 'Pixel', '10.20.30.40', 'Av. Siempre Viva 123', 'SAP001', 'F001', '20', 'HO-12', 'F100', 'M001', 'LIC-PIXEL-001', 'tienda@ejemplo.com', 'activo']);
    exit;
}

$leerArchivo = function (array $archivo) {
    $ext = strtolower(pathinfo($archivo['name'], PATHINFO_EXTENSION));

    if ($ext === 'xlsx') {
        $x = xlsx_leer($archivo['tmp_name']);

        return $x['ok'] ? ['ok' => true, 'filas' => $x['filas']] : ['ok' => false, 'error' => $x['error']];
    }

    if ($ext === 'csv' || $ext === 'txt') {
        $filas = [];
        $m = fopen($archivo['tmp_name'], 'r');
        $primera = (string) fgets($m);
        $delim = substr_count($primera, ';') > substr_count($primera, ',') ? ';' : ',';
        rewind($m);

        while (($reg = fgetcsv($m, 0, $delim)) !== false) {
            $filas[] = $reg;
        }

        fclose($m);

        if (isset($filas[0][0])) {
            $filas[0][0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $filas[0][0]);
        }

        return ['ok' => true, 'filas' => $filas];
    }

    return ['ok' => false, 'error' => 'Formato no soportado. Sube un archivo .xlsx o .csv.'];
};

$resultado = null;
$paso = 'subir';
$datos = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validar($_POST['csrf'] ?? null)) {
        flash('La sesión expiró, intente nuevamente.', 'warning');
        redirigir('importar.php');
    }

    $accion = $_POST['accion'] ?? '';

    if ($accion === 'cargar') {
        $archivo = $_FILES['archivo'] ?? null;

        if (!$archivo || $archivo['error'] !== UPLOAD_ERR_OK) {
            flash('Seleccione un archivo .xlsx o .csv válido.', 'warning');
            redirigir('importar.php');
        }

        $lectura = $leerArchivo($archivo);

        if (!$lectura['ok']) {
            flash($lectura['error'], 'danger');
            redirigir('importar.php');
        }

        $filas = array_values(array_filter($lectura['filas'], fn ($f) => implode('', array_map('trim', array_map('strval', $f))) !== ''));

        if (count($filas) < 2) {
            flash('El archivo no tiene filas de datos.', 'warning');
            redirigir('importar.php');
        }

        $_SESSION['import_filas'] = $filas;
        $_SESSION['import_nombre'] = $archivo['name'];
        redirigir('importar.php?paso=mapa');
    }

    if ($accion === 'importar') {
        $filas = $_SESSION['import_filas'] ?? null;

        if (!$filas) {
            flash('No hay un archivo cargado. Súbelo de nuevo.', 'warning');
            redirigir('importar.php');
        }

        $mapa = [];
        foreach ((array) ($_POST['map'] ?? []) as $campo => $col) {
            if ($col !== '' && in_array($campo, $columnas, true)) {
                $mapa[$campo] = (int) $col;
            }
        }

        if (!isset($mapa['nombre'])) {
            flash('Debes indicar qué columna es el Nombre / Tienda.', 'danger');
            redirigir('importar.php?paso=mapa');
        }

        $marcaFija = (int) ($_POST['marca_fija'] ?? 0) ?: null;
        $marcaCodigo = isset($_POST['marca_codigo']);
        $colorMarca = ['Bembos' => '#D52B1E', 'China Wok' => '#C8102E', 'Don Belisario' => '#8B5E3C', 'Dunkin' => '#FF6E1B', "Papa John's" => '#2E7D32', 'Popeyes' => '#F58220'];

        $marcasMapa = [];
        foreach (marcas_todas($db) as $m) {
            $marcasMapa[$norm($m['nombre'])] = (int) $m['id'];
        }
        $asegurarMarca = function (string $nombre) use ($db, &$marcasMapa, $norm, $colorMarca): int {
            $k = $norm($nombre);
            if (!isset($marcasMapa[$k])) {
                $marcasMapa[$k] = marca_guardar($db, ['nombre' => $nombre, 'color' => $colorMarca[$nombre] ?? '#9B1437', 'logo' => '', 'activo' => 1]);
            }

            return $marcasMapa[$k];
        };
        $sistemasMapa = [];
        foreach (sistemas_todos($db) as $s) {
            $sistemasMapa[$norm($s['nombre'])] = (int) $s['id'];
        }
        $asegurarSistema = function (string $nombre) use ($db, &$sistemasMapa, $norm): int {
            $k = $norm($nombre);
            if (!isset($sistemasMapa[$k])) {
                $sistemasMapa[$k] = sistema_guardar($db, ['nombre' => $nombre, 'activo' => 1]);
            }

            return $sistemasMapa[$k];
        };
        $sisDetectar = isset($_POST['sis_detectar']);
        $obsCol = ($_POST['obs_col'] ?? '') !== '' ? (int) $_POST['obs_col'] : null;
        $modoExistente = ($_POST['existente'] ?? 'actualizar') === 'saltar' ? 'saltar' : 'actualizar';

        $camposTienda = ['marca_id', 'sistema_id', 'ip', 'direccion', 'codigo_sap', 'serie_sunat', 'cod_sunat', 'ho', 'sucursal', 'serie_doc_manuales', 'correo', 'estado', 'mantenimiento_hasta', 'observacion_mantenimiento'];
        $tiendasDB = [];
        foreach ($db->query('SELECT id, nombre, ' . implode(', ', $camposTienda) . ' FROM tiendas')->fetchAll() as $t) {
            $tiendasDB[mb_strtolower(trim((string) $t['nombre']))] = $t;
        }

        $importadas = 0;
        $actualizadas = 0;
        $omitidas = 0;
        $avisos = [];
        $vistosArchivo = [];

        foreach ($filas as $i => $reg) {
            if ($i === 0) {
                continue;
            }

            $valor = fn (string $c) => isset($mapa[$c], $reg[$mapa[$c]]) ? trim((string) $reg[$mapa[$c]]) : '';
            $nombre = $valor('nombre');

            if ($nombre === '') {
                continue;
            }

            $clave = mb_strtolower($nombre);

            if (isset($vistosArchivo[$clave])) {
                $omitidas++;
                continue;
            }

            $marcaId = $marcaFija;
            if ($valor('marca') !== '') {
                $k = $norm($valor('marca'));
                if (isset($marcasMapa[$k])) {
                    $marcaId = $marcasMapa[$k];
                }
            }

            if ($marcaCodigo) {
                $pref = $codigoTienda($nombre);
                if (isset($prefijoMarca[$pref])) {
                    $marcaId = $asegurarMarca($prefijoMarca[$pref]);
                } else {
                    $omitidas++;
                    continue;
                }
            }

            $sistemaId = null;
            if ($valor('sistema') !== '') {
                $k = $norm($valor('sistema'));
                if (isset($sistemasMapa[$k])) {
                    $sistemaId = $sistemasMapa[$k];
                }
            }

            if ($sisDetectar && $obsCol !== null) {
                $obs = strtolower((string) ($reg[$obsCol] ?? ''));
                $sistemaId = $asegurarSistema(str_contains($obs, 'simphony') || str_contains($obs, 'symphony') ? 'Simphony' : 'Pixel');
            }

            $nuevos = [
                'ip' => $valor('ip') ?: null,
                'direccion' => $valor('direccion') ?: null,
                'codigo_sap' => $valor('codigo_sap') ?: null,
                'serie_sunat' => $valor('serie_sunat') ?: null,
                'cod_sunat' => $valor('cod_sunat') ?: null,
                'ho' => $valor('ho') ?: null,
                'sucursal' => $valor('sucursal') ?: null,
                'serie_doc_manuales' => $valor('serie_doc_manuales') ?: null,
                'licencia_pixel' => $valor('licencia_pixel') ?: null,
                'correo' => $valor('correo') ?: null,
            ];
            $estadoFile = in_array($valor('estado'), ['activo', 'inactivo', 'mantenimiento'], true) ? $valor('estado') : null;
            $vistosArchivo[$clave] = true;
            $actual = $tiendasDB[$clave] ?? null;

            if ($actual) {
                if ($modoExistente === 'saltar') {
                    $omitidas++;
                    continue;
                }

                $datos = ['id' => $actual['id'], 'nombre' => $nombre, 'marca_id' => $marcaId ?? ($actual['marca_id'] !== null ? (int) $actual['marca_id'] : null), 'sistema_id' => $sistemaId ?? ($actual['sistema_id'] !== null ? (int) $actual['sistema_id'] : null), 'estado' => $estadoFile ?? $actual['estado'], 'mantenimiento_hasta' => $actual['mantenimiento_hasta'], 'observacion_mantenimiento' => $actual['observacion_mantenimiento']];
                foreach ($nuevos as $c => $v) {
                    $datos[$c] = $v ?? ($actual[$c] ?? null);
                }
                tienda_guardar($db, $datos);
                $actualizadas++;
                continue;
            }

            tienda_guardar($db, ['nombre' => $nombre, 'marca_id' => $marcaId, 'sistema_id' => $sistemaId, 'estado' => $estadoFile ?? 'activo', 'mantenimiento_hasta' => null, 'observacion_mantenimiento' => null] + $nuevos);
            $importadas++;
        }

        unset($_SESSION['import_filas'], $_SESSION['import_nombre']);
        $resultado = ['importadas' => $importadas, 'actualizadas' => $actualizadas, 'omitidas' => $omitidas, 'avisos' => $avisos];
    }
}

if ($resultado === null && ($_GET['paso'] ?? '') === 'mapa' && !empty($_SESSION['import_filas'])) {
    $filas = $_SESSION['import_filas'];
    $cabecera = $filas[0];
    $sugerencia = [];
    foreach ($cabecera as $i => $h) {
        $c = $alias[$norm((string) $h)] ?? null;
        if ($c && !isset($sugerencia[$c])) {
            $sugerencia[$c] = $i;
        }
    }
    $obsSug = '';
    foreach ($cabecera as $i => $h) {
        if (in_array($norm((string) $h), ['observaciones', 'observacion', 'obs'], true)) {
            $obsSug = $i;
            break;
        }
    }

    $nombreCol = $sugerencia['nombre'] ?? null;
    $unicas = [];
    $conCodigo = [];
    $vistasPrev = [];
    foreach (array_slice($filas, 1) as $reg) {
        if ($nombreCol === null) {
            $unicas[] = $reg;
            continue;
        }
        $nom = trim((string) ($reg[$nombreCol] ?? ''));
        if ($nom === '') {
            continue;
        }
        $k = mb_strtolower($nom);
        if (isset($vistasPrev[$k])) {
            continue;
        }
        $vistasPrev[$k] = true;
        $unicas[] = $reg;
        if (isset($prefijoMarca[$codigoTienda($nom)])) {
            $conCodigo[] = $reg;
        }
    }
    if ($conCodigo) {
        $unicas = $conCodigo;
    }

    $paso = 'mapa';
    $datos = ['cabecera' => $cabecera, 'unicas' => $unicas, 'sugerencia' => $sugerencia, 'obs_sug' => $obsSug, 'nombre' => $_SESSION['import_nombre'] ?? 'archivo', 'marcas' => marcas_todas($db)];
}

$titulo = 'Importar tiendas';
$activo = 'importar';

ob_start();
?>
<div class="page-header">
    <div>
        <h2 class="page-title">Importar tiendas</h2>
        <p class="page-subtitle">Sube tu Excel (.xlsx) o CSV y elige qué columnas y filas cargar</p>
    </div>
    <a href="importar.php?plantilla=1" class="btn-secondary"><i class="bi bi-download"></i> Plantilla CSV</a>
</div>

<?php if ($resultado): ?>
    <div class="alert-success mb-4"><i class="bi bi-check-circle"></i><span><b><?= $resultado['importadas'] ?></b> nueva(s)<?= $resultado['actualizadas'] ? ', <b>' . $resultado['actualizadas'] . '</b> actualizada(s)' : '' ?><?= $resultado['omitidas'] ? ', ' . $resultado['omitidas'] . ' omitida(s)' : '' ?>.</span></div>
    <?php if ($resultado['avisos']): ?>
        <div class="card mb-4">
            <div class="card-header"><h3 class="card-title"><i class="bi bi-exclamation-triangle text-amber-600"></i> Avisos</h3></div>
            <div class="card-body">
                <ul class="list-disc space-y-1 pl-5 text-sm text-stone-600">
                    <?php foreach (array_slice($resultado['avisos'], 0, 50) as $a): ?><li><?= e($a) ?></li><?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>
    <div class="flex gap-2">
        <a href="tiendas.php" class="btn-primary"><i class="bi bi-shop"></i> Ver tiendas</a>
        <a href="importar.php" class="btn-secondary">Importar otro archivo</a>
    </div>

<?php elseif ($paso === 'mapa' && $datos): ?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="accion" value="importar">

        <div class="card mb-4">
            <div class="card-header"><h3 class="card-title"><i class="bi bi-diagram-3 text-vino-700"></i> ¿Qué columna es cada dato?</h3></div>
            <p class="field-help px-4 pt-3">Archivo: <b><?= e($datos['nombre']) ?></b>. Deja en «— no importar —» lo que no quieras traer. Solo se guarda lo que elijas.</p>
            <div class="card-body grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <?php foreach ($columnas as $campo): ?>
                    <div>
                        <label class="label"><?= e($etiquetas[$campo]) ?><?= $campo === 'nombre' ? ' <span class="text-vino-700">*</span>' : '' ?></label>
                        <select name="map[<?= $campo ?>]" class="input w-full">
                            <option value="">— no importar —</option>
                            <?php foreach ($datos['cabecera'] as $i => $h): ?>
                                <option value="<?= $i ?>" <?= ($datos['sugerencia'][$campo] ?? -1) === $i ? 'selected' : '' ?>><?= e((string) $h !== '' ? (string) $h : 'Columna ' . ($i + 1)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><h3 class="card-title"><i class="bi bi-sliders text-vino-700"></i> Opciones</h3></div>
            <div class="card-body grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label">Marca para todas (si el archivo no tiene columna de marca)</label>
                    <select name="marca_fija" class="input w-full">
                        <option value="">— usar la columna / sin marca —</option>
                        <?php foreach ($datos['marcas'] as $m): ?>
                            <option value="<?= $m['id'] ?>"><?= e($m['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="field-help">Se aplica a las filas que no tengan marca en una columna.</p>
                </div>
                <div class="space-y-2">
                    <label class="flex items-center gap-2 text-sm text-stone-700">
                        <input type="checkbox" name="marca_codigo" value="1" class="h-4 w-4 accent-vino-700" checked>
                        Detectar la marca por el código de la tienda
                    </label>
                    <p class="field-help pl-6">BB→Bembos · CW→China Wok · DB→Don Belisario · DD→Dunkin · PJ→Papa John's · PP→Popeyes. Crea la marca si no existe.</p>
                    <label class="label">Si la tienda ya existe</label>
                    <select name="existente" class="input w-full">
                        <option value="actualizar">Actualizar y completar sus datos</option>
                        <option value="saltar">Saltarla (no tocar)</option>
                    </select>
                    <p class="field-help">«Actualizar» llena los datos nuevos (IP, dirección, SUNAT, sucursal…) sin borrar lo que ya tenía.</p>
                </div>
                <div class="sm:col-span-2 border-t border-stone-200 pt-4">
                    <label class="flex items-center gap-2 text-sm text-stone-700">
                        <input type="checkbox" name="sis_detectar" value="1" class="h-4 w-4 accent-vino-700" checked>
                        Detectar el sistema: si Observaciones dice <b>Simphony</b> → Simphony, el resto → <b>Pixel</b>
                    </label>
                    <div class="mt-2 max-w-sm">
                        <label class="label">Columna de Observaciones</label>
                        <select name="obs_col" class="input w-full">
                            <option value="">— ninguna —</option>
                            <?php foreach ($datos['cabecera'] as $i => $h): ?>
                                <option value="<?= $i ?>" <?= ($datos['obs_sug'] !== '' && (int) $datos['obs_sug'] === $i) ? 'selected' : '' ?>><?= e((string) $h !== '' ? (string) $h : 'Columna ' . ($i + 1)) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="field-help">Crea los sistemas Simphony/Pixel si no existen.</p>
                    </div>
                </div>
            </div>
        </div>

        <?php $totalFilas = count($datos['unicas']); ?>
        <div class="card overflow-hidden">
            <div class="card-header">
                <h3 class="card-title">Vista previa · <?= $totalFilas ?> tienda(s) en total</h3>
            </div>
            <div class="alert-info m-4"><i class="bi bi-info-circle"></i><span><b><?= $totalFilas ?></b> tiendas (solo filas con nombre, sin repetir)<?= $totalFilas > 20 ? '; abajo se muestran las primeras 20' : '' ?>. Las que ya existan se completan o se saltan según la opción de arriba.</span></div>
            <div class="table-wrap max-h-[28rem] overflow-auto">
                <table class="table">
                    <thead>
                        <tr><?php foreach ($datos['cabecera'] as $h): ?><th><?= e((string) $h) ?></th><?php endforeach; ?></tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_slice($datos['unicas'], 0, 20) as $reg): ?>
                            <tr>
                                <?php foreach ($datos['cabecera'] as $col => $h): ?>
                                    <td class="whitespace-nowrap text-stone-700"><?= e((string) ($reg[$col] ?? '')) ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="flex items-center justify-between gap-2 border-t border-stone-200 p-4">
                <span class="text-sm text-stone-500"><?= $totalFilas > 20 ? 'y ' . ($totalFilas - 20) . ' más…' : '' ?></span>
                <div class="flex gap-2">
                    <a href="importar.php" class="btn-secondary">Cancelar</a>
                    <button type="submit" class="btn-primary"><i class="bi bi-upload"></i> Importar <?= $totalFilas ?> tiendas</button>
                </div>
            </div>
        </div>
    </form>

<?php else: ?>
    <div class="max-w-xl space-y-4">
        <div class="card">
            <div class="card-body">
                <form method="post" enctype="multipart/form-data" class="space-y-4">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="accion" value="cargar">
                    <div>
                        <label for="archivo" class="label">Archivo Excel (.xlsx) o CSV</label>
                        <input id="archivo" name="archivo" type="file" accept=".xlsx,.csv,text/csv" required class="input">
                        <p class="field-help">Luego eliges qué columnas y filas importar. Se guarda solo lo que esté en el archivo.</p>
                    </div>
                    <div class="flex justify-end">
                        <button type="submit" class="btn-primary"><i class="bi bi-upload"></i> Subir y continuar</button>
                    </div>
                </form>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3 class="card-title">Campos del portal</h3></div>
            <div class="card-body">
                <div class="flex flex-wrap gap-1.5">
                    <?php foreach ($etiquetas as $et): ?><span class="badge-gray"><?= e($et) ?></span><?php endforeach; ?>
                </div>
                <p class="field-help mt-3">Reconoce tus encabezados automáticamente (tienda, marca, IP, correo, SAP, dirección…). Lo que no reconozca, lo mapeas a mano en el siguiente paso.</p>
            </div>
        </div>
    </div>
<?php endif; ?>
<?php
$contenido = ob_get_clean();
require __DIR__ . '/../app/views/layout.php';
