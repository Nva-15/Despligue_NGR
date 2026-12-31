<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

$columnas = ['nombre', 'marca', 'sistema', 'ip', 'direccion', 'codigo_sap', 'serie_sunat', 'cod_sunat', 'ho', 'sucursal', 'serie_doc_manuales', 'correo', 'estado'];

$etiquetas = [
    'nombre' => 'Nombre / Tienda', 'marca' => 'Marca', 'sistema' => 'Sistema', 'ip' => 'IP',
    'direccion' => 'Dirección', 'codigo_sap' => 'Código SAP', 'serie_sunat' => 'Serie SUNAT',
    'cod_sunat' => 'Cód. SUNAT', 'ho' => 'HO', 'sucursal' => 'Sucursal',
    'serie_doc_manuales' => 'Serie doc. manuales', 'correo' => 'Correo', 'estado' => 'Estado',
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
    fputcsv($salida, ['Bembos Ejemplo', 'Bembos', 'Pixel', '10.20.30.40', 'Av. Siempre Viva 123', 'SAP001', 'F001', '20', 'HO-12', 'F100', 'M001', 'tienda@ejemplo.com', 'activo']);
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

        $seleccion = (array) ($_POST['fila'] ?? []);
        $marcaFija = (int) ($_POST['marca_fija'] ?? 0) ?: null;
        $sinDuplicar = isset($_POST['sin_duplicar']);
        $marcaCodigo = isset($_POST['marca_codigo']);
        $prefijoMarca = ['BB' => 'Bembos', 'CW' => 'China Wok', 'DB' => 'Don Belisario', 'DD' => 'Dunkin', 'PJ' => "Papa John's", 'PP' => 'Popeyes'];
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
        $existentes = $sinDuplicar ? tiendas_nombres_normalizados($db) : [];

        $importadas = 0;
        $omitidas = 0;
        $avisos = [];

        foreach ($filas as $i => $reg) {
            if ($i === 0 || !isset($seleccion[$i])) {
                continue;
            }

            $valor = fn (string $c) => isset($mapa[$c], $reg[$mapa[$c]]) ? trim((string) $reg[$mapa[$c]]) : '';
            $nombre = $valor('nombre');

            if ($nombre === '') {
                $omitidas++;
                continue;
            }

            if ($sinDuplicar && isset($existentes[mb_strtolower($nombre)])) {
                $omitidas++;
                continue;
            }

            $marcaId = $marcaFija;
            if ($valor('marca') !== '') {
                $k = $norm($valor('marca'));
                if (isset($marcasMapa[$k])) {
                    $marcaId = $marcasMapa[$k];
                } else {
                    $avisos[] = "«$nombre»: la marca \"{$valor('marca')}\" no existe, quedó sin marca.";
                }
            }

            if ($marcaCodigo) {
                $pref = strtoupper(preg_replace('/[^A-Za-z].*$/', '', $nombre));
                if (isset($prefijoMarca[$pref])) {
                    $marcaId = $asegurarMarca($prefijoMarca[$pref]);
                } elseif ($pref !== '') {
                    $avisos[] = "«$nombre»: código \"$pref\" no reconocido, quedó sin marca por código.";
                }
            }

            $sistemaId = null;
            if ($valor('sistema') !== '') {
                $k = $norm($valor('sistema'));
                if (isset($sistemasMapa[$k])) {
                    $sistemaId = $sistemasMapa[$k];
                } else {
                    $avisos[] = "«$nombre»: el sistema \"{$valor('sistema')}\" no existe, quedó sin sistema.";
                }
            }

            $estado = in_array($valor('estado'), ['activo', 'inactivo', 'mantenimiento'], true) ? $valor('estado') : 'activo';

            tienda_guardar($db, [
                'nombre' => $nombre,
                'marca_id' => $marcaId,
                'sistema_id' => $sistemaId,
                'ip' => $valor('ip') ?: null,
                'direccion' => $valor('direccion') ?: null,
                'codigo_sap' => $valor('codigo_sap') ?: null,
                'serie_sunat' => $valor('serie_sunat') ?: null,
                'cod_sunat' => $valor('cod_sunat') ?: null,
                'ho' => $valor('ho') ?: null,
                'sucursal' => $valor('sucursal') ?: null,
                'serie_doc_manuales' => $valor('serie_doc_manuales') ?: null,
                'correo' => $valor('correo') ?: null,
                'estado' => $estado,
                'mantenimiento_hasta' => null,
                'observacion_mantenimiento' => null,
            ]);
            $existentes[mb_strtolower($nombre)] = true;
            $importadas++;
        }

        unset($_SESSION['import_filas'], $_SESSION['import_nombre']);
        $resultado = ['importadas' => $importadas, 'omitidas' => $omitidas, 'avisos' => $avisos];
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
    $paso = 'mapa';
    $datos = ['cabecera' => $cabecera, 'filas' => $filas, 'sugerencia' => $sugerencia, 'nombre' => $_SESSION['import_nombre'] ?? 'archivo', 'marcas' => marcas_todas($db)];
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
    <div class="alert-success mb-4"><i class="bi bi-check-circle"></i><span><b><?= $resultado['importadas'] ?></b> tienda(s) importada(s)<?= $resultado['omitidas'] ? ', ' . $resultado['omitidas'] . ' omitida(s)' : '' ?>.</span></div>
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
                    <label class="flex items-center gap-2 text-sm text-stone-700">
                        <input type="checkbox" name="sin_duplicar" value="1" class="h-4 w-4 accent-vino-700" checked>
                        No duplicar: saltar tiendas cuyo nombre ya existe
                    </label>
                </div>
            </div>
        </div>

        <div class="card overflow-hidden">
            <div class="card-header flex items-center justify-between">
                <h3 class="card-title">Filas del archivo (<?= count($datos['filas']) - 1 ?>)</h3>
                <div class="flex items-center gap-2">
                    <button type="button" id="todas" class="btn-secondary btn-sm">Marcar todas</button>
                    <button type="button" id="ninguna" class="btn-secondary btn-sm">Quitar todas</button>
                </div>
            </div>
            <div class="table-wrap max-h-[28rem] overflow-auto">
                <table class="table">
                    <thead>
                        <tr>
                            <th class="w-12"></th>
                            <?php foreach ($datos['cabecera'] as $h): ?><th><?= e((string) $h) ?></th><?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($datos['filas'] as $i => $reg): ?>
                            <?php if ($i === 0) {
                                continue;
                            } ?>
                            <tr>
                                <td><input type="checkbox" name="fila[<?= $i ?>]" value="1" class="fila-check h-4 w-4 accent-vino-700" checked></td>
                                <?php foreach ($datos['cabecera'] as $col => $h): ?>
                                    <td class="whitespace-nowrap text-stone-700"><?= e((string) ($reg[$col] ?? '')) ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="flex justify-end gap-2 border-t border-stone-200 p-4">
                <a href="importar.php" class="btn-secondary">Cancelar</a>
                <button type="submit" class="btn-primary"><i class="bi bi-upload"></i> Importar seleccionadas</button>
            </div>
        </div>
    </form>
    <script>
        (function () {
            const c = Array.from(document.querySelectorAll('.fila-check'));
            document.getElementById('todas').addEventListener('click', () => c.forEach(x => x.checked = true));
            document.getElementById('ninguna').addEventListener('click', () => c.forEach(x => x.checked = false));
        })();
    </script>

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
