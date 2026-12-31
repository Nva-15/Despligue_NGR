<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

$columnas = ['nombre', 'marca', 'sistema', 'ip', 'direccion', 'codigo_sap', 'serie_sunat', 'cod_sunat', 'ho', 'sucursal', 'serie_doc_manuales', 'correo', 'estado'];

if (($_GET['plantilla'] ?? '') === '1') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="plantilla-tiendas.csv"');
    $salida = fopen('php://output', 'w');
    fwrite($salida, "\xEF\xBB\xBF");
    fputcsv($salida, $columnas);
    fputcsv($salida, ['Bembos Ejemplo', 'Bembos', 'Pixel', '10.20.30.40', 'Av. Siempre Viva 123', 'SAP001', 'F001', '20', 'HO-12', 'F100', 'M001', 'tienda@ejemplo.com', 'activo']);
    exit;
}

$norm = fn (string $s) => preg_replace('/[^a-z0-9]/', '', strtr(mb_strtolower(trim($s)), 'áéíóúñ', 'aeioun'));

$resultado = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validar($_POST['csrf'] ?? null)) {
        flash('La sesión expiró, intente nuevamente.', 'warning');
        redirigir('importar.php');
    }

    $archivo = $_FILES['csv'] ?? null;

    if (!$archivo || $archivo['error'] !== UPLOAD_ERR_OK) {
        flash('Seleccione un archivo CSV válido.', 'warning');
        redirigir('importar.php');
    }

    $manejador = fopen($archivo['tmp_name'], 'r');
    $primera = fgets($manejador);
    $primera = preg_replace('/^\xEF\xBB\xBF/', '', $primera);
    $delimitador = substr_count($primera, ';') > substr_count($primera, ',') ? ';' : ',';
    rewind($manejador);

    $cabecera = fgetcsv($manejador, 0, $delimitador);
    $mapa = [];
    foreach ($cabecera as $i => $nombreCol) {
        $clave = $norm($nombreCol);
        if ($clave === 'tienda') {
            $clave = 'nombre';
        }
        if (in_array($clave, $columnas, true)) {
            $mapa[$clave] = $i;
        }
    }

    $marcasMapa = [];
    foreach (marcas_todas($db) as $m) {
        $marcasMapa[$norm($m['nombre'])] = (int) $m['id'];
    }
    $sistemasMapa = [];
    foreach (sistemas_todos($db) as $s) {
        $sistemasMapa[$norm($s['nombre'])] = (int) $s['id'];
    }

    $importadas = 0;
    $omitidas = 0;
    $avisos = [];
    $fila = 1;

    if (!isset($mapa['nombre'])) {
        flash('El CSV no tiene una columna "nombre" (o "tienda").', 'danger');
        redirigir('importar.php');
    }

    while (($reg = fgetcsv($manejador, 0, $delimitador)) !== false) {
        $fila++;
        $valor = fn (string $c) => isset($mapa[$c], $reg[$mapa[$c]]) ? trim((string) $reg[$mapa[$c]]) : '';

        if (implode('', array_map('trim', $reg)) === '') {
            continue;
        }

        $nombre = $valor('nombre');
        if ($nombre === '') {
            $omitidas++;
            $avisos[] = "Fila $fila: sin nombre, se omitió.";
            continue;
        }

        $marcaId = null;
        if ($valor('marca') !== '') {
            $k = $norm($valor('marca'));
            if (isset($marcasMapa[$k])) {
                $marcaId = $marcasMapa[$k];
            } else {
                $avisos[] = "Fila $fila ($nombre): marca \"{$valor('marca')}\" no existe, quedó sin marca.";
            }
        }

        $sistemaId = null;
        if ($valor('sistema') !== '') {
            $k = $norm($valor('sistema'));
            if (isset($sistemasMapa[$k])) {
                $sistemaId = $sistemasMapa[$k];
            } else {
                $avisos[] = "Fila $fila ($nombre): sistema \"{$valor('sistema')}\" no existe, quedó sin sistema.";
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
        $importadas++;
    }

    fclose($manejador);
    $resultado = ['importadas' => $importadas, 'omitidas' => $omitidas, 'avisos' => $avisos];
}

$titulo = 'Importar tiendas';
$activo = 'importar';

ob_start();
?>
<div class="page-header">
    <div>
        <h2 class="page-title">Importar tiendas</h2>
        <p class="page-subtitle">Carga masiva desde un archivo CSV</p>
    </div>
    <a href="importar.php?plantilla=1" class="btn-secondary"><i class="bi bi-download"></i> Descargar plantilla</a>
</div>

<?php if ($resultado): ?>
    <div class="alert-success mb-4"><i class="bi bi-check-circle"></i><span><b><?= $resultado['importadas'] ?></b> tienda(s) importada(s)<?= $resultado['omitidas'] ? ', ' . $resultado['omitidas'] . ' omitida(s)' : '' ?>.</span></div>
    <?php if ($resultado['avisos']): ?>
        <div class="card mb-4">
            <div class="card-header"><h3 class="card-title"><i class="bi bi-exclamation-triangle text-amber-600"></i> Avisos</h3></div>
            <div class="card-body">
                <ul class="list-disc space-y-1 pl-5 text-sm text-stone-600">
                    <?php foreach ($resultado['avisos'] as $a): ?><li><?= e($a) ?></li><?php endforeach; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>
    <a href="tiendas.php" class="btn-primary"><i class="bi bi-shop"></i> Ver tiendas</a>
<?php else: ?>
    <div class="max-w-xl space-y-4">
        <div class="card">
            <div class="card-body">
                <form method="post" enctype="multipart/form-data" class="space-y-4">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <div>
                        <label for="csv" class="label">Archivo CSV</label>
                        <input id="csv" name="csv" type="file" accept=".csv,text/csv" required class="input">
                        <p class="field-help">La marca y el sistema se asocian por nombre. Si no existen, la tienda se crea sin ese dato.</p>
                    </div>
                    <div class="flex justify-end">
                        <button type="submit" class="btn-primary"><i class="bi bi-upload"></i> Importar</button>
                    </div>
                </form>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3 class="card-title">Columnas reconocidas</h3></div>
            <div class="card-body">
                <div class="flex flex-wrap gap-1.5">
                    <?php foreach ($columnas as $c): ?><span class="badge-gray"><?= e($c) ?></span><?php endforeach; ?>
                </div>
                <p class="field-help mt-3">El orden no importa. “tienda” se acepta como “nombre”. Separador coma o punto y coma.</p>
            </div>
        </div>
    </div>
<?php endif; ?>
<?php
$contenido = ob_get_clean();
require __DIR__ . '/../app/views/layout.php';
