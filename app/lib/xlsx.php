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

function xlsx_zip_manual(string $bytes): ?array
{
    $fin = strrpos($bytes, "PK\x05\x06");

    if ($fin === false) {
        return null;
    }

    $total = unpack('v', substr($bytes, $fin + 10, 2))[1];
    $offset = unpack('V', substr($bytes, $fin + 16, 4))[1];
    $entradas = [];
    $o = $offset;

    for ($i = 0; $i < $total; $i++) {
        if (substr($bytes, $o, 4) !== "PK\x01\x02") {
            break;
        }

        $metodo = unpack('v', substr($bytes, $o + 10, 2))[1];
        $compSize = unpack('V', substr($bytes, $o + 20, 4))[1];
        $nameLen = unpack('v', substr($bytes, $o + 28, 2))[1];
        $extraLen = unpack('v', substr($bytes, $o + 30, 2))[1];
        $commentLen = unpack('v', substr($bytes, $o + 32, 2))[1];
        $localOff = unpack('V', substr($bytes, $o + 42, 4))[1];
        $nombre = substr($bytes, $o + 46, $nameLen);

        $lhNameLen = unpack('v', substr($bytes, $localOff + 26, 2))[1];
        $lhExtraLen = unpack('v', substr($bytes, $localOff + 28, 2))[1];
        $datos = substr($bytes, $localOff + 30 + $lhNameLen + $lhExtraLen, $compSize);
        $contenido = $metodo === 8 ? @gzinflate($datos) : $datos;

        if ($contenido !== false) {
            $entradas[$nombre] = $contenido;
        }

        $o += 46 + $nameLen + $extraLen + $commentLen;
    }

    return $entradas;
}

function xlsx_leer(string $ruta, int $maxFilas = 100000): array
{
    $obtener = null;

    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();

        if ($zip->open($ruta) !== true) {
            return ['ok' => false, 'error' => 'No se pudo abrir el archivo Excel.', 'filas' => []];
        }

        $obtener = fn (string $n) => $zip->getFromName($n);
    } else {
        $bytes = @file_get_contents($ruta);
        $entradas = $bytes !== false ? xlsx_zip_manual($bytes) : null;

        if ($entradas === null) {
            return ['ok' => false, 'error' => 'No se pudo abrir el archivo Excel.', 'filas' => []];
        }

        $obtener = fn (string $n) => $entradas[$n] ?? false;
    }

    $compartidas = [];
    $ss = $obtener('xl/sharedStrings.xml');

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

    $wb = $obtener('xl/workbook.xml');
    $rels = $obtener('xl/_rels/workbook.xml.rels');

    $destinos = [];
    if ($rels !== false && preg_match_all('/<Relationship\b[^>]*>/', $rels, $mr)) {
        foreach ($mr[0] as $rel) {
            if (preg_match('/Id="([^"]+)"/', $rel, $a) && preg_match('/Target="([^"]+)"/', $rel, $b)) {
                $destinos[$a[1]] = ltrim($b[1], '/');
            }
        }
    }

    $hojas = [];
    if ($wb !== false && preg_match_all('/<sheet\b[^>]*>/', $wb, $ms)) {
        foreach ($ms[0] as $sheet) {
            if (preg_match('/r:id="([^"]+)"/', $sheet, $a) && isset($destinos[$a[1]])) {
                $t = $destinos[$a[1]];
                $hojas[] = strpos($t, 'xl/') === 0 ? $t : 'xl/' . $t;
            }
        }
    }

    if (!$hojas) {
        $hojas[] = 'xl/worksheets/sheet1.xml';
    }

    $leerHoja = function (string $xml) use ($compartidas, $maxFilas): array {
        $dom = new DOMDocument();

        if (!@$dom->loadXML($xml)) {
            return [];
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

        return $filas;
    };

    $filas = [];

    foreach ($hojas as $indice => $ruta) {
        $xml = $obtener($ruta);

        if ($xml === false) {
            continue;
        }

        $deHoja = $leerHoja($xml);

        if ($indice > 0 && $deHoja) {
            array_shift($deHoja);
        }

        foreach ($deHoja as $f) {
            $filas[] = $f;
        }
    }

    if (isset($zip)) {
        $zip->close();
    }

    if (!$filas) {
        return ['ok' => false, 'error' => 'No se encontró data en las hojas del Excel.', 'filas' => []];
    }

    return ['ok' => true, 'error' => null, 'filas' => $filas];
}
