<?php

ob_start();
@ini_set('zlib.output_compression', 'Off');

require __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/lib/xlsx.php';
requerir_edicion();

if (!csrf_validar($_POST['csrf'] ?? null)) {
    http_response_code(403);
    exit('Sesión expirada.');
}

$datos = json_decode($_POST['datos'] ?? '[]', true);
$encabezados = $datos['encabezados'] ?? ['Tienda', 'IP', 'Estado', 'Mensaje'];
$filas = $datos['filas'] ?? [];

$tipo = $_POST['tipo'] ?? '';
$sufijo = $tipo === 'ok' ? '_ok' : ($tipo === 'error' ? '_errores' : '');

$xlsx = xlsx_escribir_tabla($encabezados, $filas);

while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="despliegue_informe' . $sufijo . '.xlsx"');
header('Cache-Control: no-store');
echo $xlsx;
