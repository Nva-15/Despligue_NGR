<?php

declare(strict_types=1);

function xlsx_col_idx(string $letras): int
{
    $n = 0;
    $len = strlen($letras);

    for ($i = 0; $i < $len; $i++) {
        $n = $n * 26 + (ord($letras[$i]) - 64);
    }

    return $n - 1;
}

function xlsx_leer(string $ruta, int $maxFilas = 100000): array
{
    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'error' => 'El servidor no tiene activa la extensión ZipArchive (zip), necesaria para leer Excel.', 'filas' => []];
    }

    $zip = new ZipArchive();

    if ($zip->open($ruta) !== true) {
        return ['ok' => false, 'error' => 'No se pudo abrir el archivo Excel.', 'filas' => []];
    }

    $compartidas = [];
    $ss = $zip->getFromName('xl/sharedStrings.xml');

    if ($ss !== false) {
        $dom = new DOMDocument();

        if (@$dom->loadXML($ss)) {
            foreach ($dom->getElementsByTagName('si') as $si) {
                $texto = '';

                foreach ($si->getElementsByTagName('t') as $t) {
                    $texto .= $t->textContent;
                }

                $compartidas[] = $texto;
            }
        }
    }

    $hojaRuta = 'xl/worksheets/sheet1.xml';
    $wb = $zip->getFromName('xl/workbook.xml');
    $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');

    if ($wb !== false && $rels !== false && preg_match('/<sheet[^>]*r:id="([^"]+)"/', $wb, $m1)) {
        $rid = preg_quote($m1[1], '/');

        if (preg_match('/<Relationship[^>]*Id="' . $rid . '"[^>]*Target="([^"]+)"/', $rels, $m2)
            || preg_match('/<Relationship[^>]*Target="([^"]+)"[^>]*Id="' . $rid . '"/', $rels, $m2)) {
            $target = ltrim($m2[1], '/');
            $hojaRuta = strpos($target, 'xl/') === 0 ? $target : 'xl/' . $target;
        }
    }

    $xml = $zip->getFromName($hojaRuta);

    if ($xml === false) {
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
    }

    $zip->close();

    if ($xml === false) {
        return ['ok' => false, 'error' => 'No se encontró la hoja de datos en el Excel.', 'filas' => []];
    }

    $dom = new DOMDocument();

    if (!@$dom->loadXML($xml)) {
        return ['ok' => false, 'error' => 'No se pudo leer la hoja del Excel.', 'filas' => []];
    }

    $filas = [];

    foreach ($dom->getElementsByTagName('row') as $row) {
        $celdas = [];
        $maxCol = -1;

        foreach ($row->getElementsByTagName('c') as $c) {
            $ref = $c->getAttribute('r');
            $col = count($celdas);

            if (preg_match('/^([A-Z]+)/', $ref, $mm)) {
                $col = xlsx_col_idx($mm[1]);
            }

            $tipo = $c->getAttribute('t');
            $valor = '';

            if ($tipo === 'inlineStr') {
                foreach ($c->getElementsByTagName('t') as $tt) {
                    $valor .= $tt->textContent;
                }
            } else {
                $v = $c->getElementsByTagName('v')->item(0);
                $crudo = $v ? $v->textContent : '';
                $valor = $tipo === 's' ? ($compartidas[(int) $crudo] ?? '') : $crudo;
            }

            $celdas[$col] = $valor;

            if ($col > $maxCol) {
                $maxCol = $col;
            }
        }

        $fila = [];

        for ($i = 0; $i <= $maxCol; $i++) {
            $fila[$i] = $celdas[$i] ?? '';
        }

        $filas[] = $fila;

        if (count($filas) >= $maxFilas) {
            break;
        }
    }

    return ['ok' => true, 'error' => null, 'filas' => $filas];
}
