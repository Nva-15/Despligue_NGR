<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_edicion();

$token = backup_token_seguro((string) ($_GET['run'] ?? ''));
$zip = backup_run_zip($token);

if ($zip === null) {
    http_response_code(404);
    exit('Backup no encontrado.');
}

while (ob_get_level() > 0) {
    ob_end_clean();
}

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="backup_' . $token . '.zip"');
header('Content-Length: ' . strlen($zip));
header('Cache-Control: no-store');
echo $zip;
