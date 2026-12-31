<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_login();

$filtros = [
    'q' => trim($_GET['q'] ?? ''),
    'marca' => $_GET['marca'] ?? '',
];

$tamanos = ['10', '20', '50', '100', 'todas'];
$pp = in_array($_GET['pp'] ?? '', $tamanos, true) ? $_GET['pp'] : '20';
$porPagina = $pp === 'todas' ? 100000 : (int) $pp;

$pagina = max(1, (int) ($_GET['p'] ?? 1));
$total = tiendas_contar($db, $filtros);
$paginas = max(1, (int) ceil($total / $porPagina));
$pagina = min($pagina, $paginas);
$offset = ($pagina - 1) * $porPagina;

$tiendas = tiendas_listar($db, $filtros, $porPagina, $offset);
$marcas = marcas_todas($db, true);
$verInicial = (int) ($_GET['ver'] ?? 0);

$qs = fn (array $extra) => http_build_query(array_merge($filtros, ['pp' => $pp], $extra));
$desde = $total ? $offset + 1 : 0;
$hasta = min($offset + $porPagina, $total);

$titulo = 'Vista por marcas';
$activo = 'vista';

ob_start();
?>
<div class="page-header">
    <div>
        <h2 class="page-title">Vista por marcas</h2>
        <p class="page-subtitle">Consulta de tiendas · clic en una fila para ver y copiar toda la ficha</p>
    </div>
</div>

<div class="mb-4 flex flex-wrap items-center gap-2">
    <a href="?<?= e($qs(['marca' => '', 'p' => 1])) ?>" class="chip-marca <?= $filtros['marca'] === '' ? 'chip-activo' : '' ?>">Todas</a>
    <?php foreach ($marcas as $m): ?>
        <a href="?<?= e($qs(['marca' => $m['id'], 'p' => 1])) ?>" class="chip-marca <?= (string) $filtros['marca'] === (string) $m['id'] ? 'chip-activo' : '' ?>">
            <?php if (!empty($m['logo'])): ?>
                <img src="<?= e($m['logo']) ?>" alt="" class="size-5 rounded object-contain">
            <?php else: ?>
                <span class="inline-block size-2.5 rounded-full" style="background:<?= e($m['color']) ?>"></span>
            <?php endif; ?>
            <?= e($m['nombre']) ?>
        </a>
    <?php endforeach; ?>
</div>

<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <form method="get" class="max-w-md flex-1">
        <input type="hidden" name="marca" value="<?= e($filtros['marca']) ?>">
        <input type="hidden" name="pp" value="<?= e($pp) ?>">
        <div class="relative">
            <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-stone-400"></i>
            <input type="text" id="vistaQ" name="q" value="<?= e($filtros['q']) ?>" class="input pl-9!" placeholder="Buscar tienda, IP o sucursal" autocomplete="off">
        </div>
    </form>
    <form method="get" class="flex items-center gap-2 text-sm text-stone-500">
        <input type="hidden" name="marca" value="<?= e($filtros['marca']) ?>">
        <input type="hidden" name="q" value="<?= e($filtros['q']) ?>">
        <label for="pp">Mostrar</label>
        <select id="pp" name="pp" class="select w-auto py-1.5" onchange="this.form.submit()">
            <?php foreach (['10', '20', '50', '100'] as $t): ?>
                <option value="<?= $t ?>" <?= $pp === $t ? 'selected' : '' ?>><?= $t ?></option>
            <?php endforeach; ?>
            <option value="todas" <?= $pp === 'todas' ? 'selected' : '' ?>>Todas</option>
        </select>
    </form>
</div>

<div class="card overflow-hidden">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Marca</th>
                    <th>Tienda</th>
                    <th>IP</th>
                    <th>Dirección</th>
                    <th>Sistema</th>
                    <th>Estado</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$tiendas): ?>
                    <tr><td colspan="7"><div class="empty-state"><i class="bi bi-shop text-3xl"></i><p>No hay tiendas que coincidan.</p></div></td></tr>
                <?php else: ?>
                    <?php foreach ($tiendas as $t): ?>
                        <?php $ei = estado_info($t['estado']); ?>
                        <tr class="fila-tienda cursor-pointer transition-colors hover:bg-stone-50" data-id="<?= $t['id'] ?>">
                            <td>
                                <span class="inline-flex items-center gap-2 text-stone-600">
                                    <?php if (!empty($t['marca_logo'])): ?>
                                        <img src="<?= e($t['marca_logo']) ?>" alt="" class="size-5 rounded object-contain">
                                    <?php else: ?>
                                        <span class="inline-block size-2.5 rounded-full" style="background:<?= e($t['marca_color'] ?? '#a8a29e') ?>"></span>
                                    <?php endif; ?>
                                    <?= e($t['marca_nombre'] ?? '—') ?>
                                </span>
                            </td>
                            <td class="font-medium text-stone-900"><?= e($t['nombre']) ?></td>
                            <td class="tabular-nums text-stone-600"><?= e($t['ip'] ?: '—') ?></td>
                            <td class="text-stone-600"><?= e($t['direccion'] ?: '—') ?></td>
                            <td class="text-stone-600"><?= e($t['sistema_nombre'] ?: '—') ?></td>
                            <td><span class="<?= $ei['clase'] ?>"><?= $ei['etiqueta'] ?></span></td>
                            <td class="text-right text-stone-300"><i class="bi bi-chevron-right"></i></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-stone-200 px-4 py-3 text-sm text-stone-500">
        <span>Mostrando <?= $desde ?>–<?= $hasta ?> de <?= $total ?> tienda(s)</span>
        <?php if ($paginas > 1): ?>
            <div class="flex items-center gap-1">
                <a href="?<?= e($qs(['p' => $pagina - 1])) ?>" class="btn-secondary btn-sm <?= $pagina <= 1 ? 'pointer-events-none opacity-40' : '' ?>" title="Anterior"><i class="bi bi-chevron-left"></i></a>
                <?php
                $nums = [];
                for ($i = 1; $i <= $paginas; $i++) {
                    if ($i === 1 || $i === $paginas || abs($i - $pagina) <= 1) {
                        $nums[] = $i;
                    } elseif (empty($nums) || end($nums) !== '…') {
                        $nums[] = '…';
                    }
                }
                foreach ($nums as $n):
                    if ($n === '…'): ?>
                        <span class="px-1 text-stone-400">…</span>
                    <?php else: ?>
                        <a href="?<?= e($qs(['p' => $n])) ?>" class="btn-sm <?= $n === $pagina ? 'btn-primary' : 'btn-secondary' ?>"><?= $n ?></a>
                    <?php endif;
                endforeach; ?>
                <a href="?<?= e($qs(['p' => $pagina + 1])) ?>" class="btn-secondary btn-sm <?= $pagina >= $paginas ? 'pointer-events-none opacity-40' : '' ?>" title="Siguiente"><i class="bi bi-chevron-right"></i></a>
            </div>
        <?php endif; ?>
    </div>
</div>

<div id="drawerBg" class="fixed inset-0 z-40 hidden bg-black/40"></div>
<aside id="drawer" class="fixed inset-y-0 right-0 z-50 flex w-full max-w-md translate-x-full flex-col bg-superficie shadow-2xl transition-transform duration-200">
    <div class="border-b border-stone-200 p-4">
        <div class="flex items-center justify-between gap-3">
            <h3 id="drawerTitulo" class="text-base font-semibold text-stone-900">Detalles</h3>
            <button type="button" id="drawerCerrar" class="btn-icon"><i class="bi bi-x-lg text-lg"></i></button>
        </div>
        <div class="mt-3 flex items-center gap-3">
            <div class="relative flex-1">
                <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-stone-400"></i>
                <input id="drawerFiltro" type="text" class="input py-1.5! pl-9!" placeholder="Filtrar campos">
            </div>
            <label class="flex shrink-0 items-center gap-2 text-sm text-stone-600">
                <input id="drawerOcultar" type="checkbox" class="size-4 rounded border-stone-300"> Ocultar vacíos
            </label>
        </div>
    </div>
    <div id="drawerCuerpo" class="flex-1 overflow-y-auto p-4"></div>
    <div class="border-t border-stone-200 p-4">
        <button type="button" id="copiarFicha" class="btn-primary w-full"><i class="bi bi-clipboard-check"></i> Copiar ficha</button>
    </div>
</aside>

<script>
    (function () {
        var drawer = document.getElementById('drawer');
        var fondo = document.getElementById('drawerBg');
        var cuerpo = document.getElementById('drawerCuerpo');
        var titulo = document.getElementById('drawerTitulo');
        var filtro = document.getElementById('drawerFiltro');
        var ocultar = document.getElementById('drawerOcultar');
        var datosActuales = null;
        var vacios = ['', '—', '-', 'PEND', 'N/A', 'NA'];

        var etiquetas = {
            marca: 'Marca', sistema: 'Sistema', ip: 'IP', direccion: 'Dirección', correo: 'Correo',
            ho: 'N° HO (Pixel)', codigo_sap: 'Código SAP', serie_sunat: 'Serie SUNAT',
            cod_sunat: 'Cód. SUNAT', serie_doc_manuales: 'Serie doc. manuales', licencia_pixel: 'Licencia Pixel', sucursal: 'Sucursal'
        };

        function esVacio(v) { return !v || vacios.indexOf(String(v).trim().toUpperCase()) !== -1; }

        function fila(label, valor, seccion) {
            var vacio = esVacio(valor);
            var div = document.createElement('div');
            div.className = 'campo-ficha flex items-start justify-between gap-3 border-b border-stone-100 py-2';
            div.dataset.texto = (label + ' ' + (valor || '')).toLowerCase();
            div.dataset.vacio = vacio ? '1' : '0';
            div.dataset.seccion = seccion || '';
            div.innerHTML = '<div class="min-w-0"><p class="text-xs text-stone-500">' + label + '</p>'
                + '<p class="break-all text-sm font-medium ' + (vacio ? 'text-stone-400' : 'text-stone-900') + '">' + (valor || '—') + '</p></div>';
            if (!vacio) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn-icon shrink-0';
                btn.title = 'Copiar';
                btn.innerHTML = '<i class="bi bi-clipboard"></i>';
                btn.addEventListener('click', function (e) { e.stopPropagation(); copiar(valor, btn); });
                div.appendChild(btn);
            }
            return div;
        }

        function encabezado(texto) {
            var p = document.createElement('p');
            p.className = 'sec-ficha mt-4 mb-1 text-xs font-semibold uppercase tracking-wide text-stone-400';
            p.textContent = texto;
            return p;
        }

        function copiar(texto, btn) {
            navigator.clipboard.writeText(texto).then(function () {
                if (!btn) return;
                var i = btn.querySelector('i');
                var antes = i.className;
                i.className = 'bi bi-check-lg text-emerald-600';
                setTimeout(function () { i.className = antes; }, 1200);
            });
        }

        function aplicarFiltros() {
            var q = filtro.value.trim().toLowerCase();
            var oc = ocultar.checked;
            cuerpo.querySelectorAll('.campo-ficha').forEach(function (f) {
                var ok = (!q || f.dataset.texto.indexOf(q) !== -1) && (!oc || f.dataset.vacio === '0');
                f.classList.toggle('hidden', !ok);
            });
            cuerpo.querySelectorAll('.sec-ficha').forEach(function (s) {
                var sig = s.nextElementSibling, visibles = false;
                while (sig && !sig.classList.contains('sec-ficha')) {
                    if (sig.classList.contains('campo-ficha') && !sig.classList.contains('hidden')) visibles = true;
                    sig = sig.nextElementSibling;
                }
                s.classList.toggle('hidden', !visibles);
            });
        }

        function abrir(id) {
            fetch('vista-detalle.php?id=' + id).then(function (r) { return r.json(); }).then(function (d) {
                if (!d.ok) return;
                datosActuales = d;
                var t = d.tienda;
                titulo.textContent = t.nombre;
                cuerpo.innerHTML = '';
                Object.keys(etiquetas).forEach(function (k) { cuerpo.appendChild(fila(etiquetas[k], t[k], 'General')); });
                var est = t.estado === 'mantenimiento'
                    ? 'En mantenimiento' + (t.mantenimiento_hasta ? ' hasta ' + t.mantenimiento_hasta : '')
                    : (t.estado === 'inactivo' ? 'Inactivo' : 'Activo');
                cuerpo.appendChild(fila('Estado', est, 'General'));
                cuerpo.appendChild(fila('Observación', t.observacion, 'General'));

                cuerpo.appendChild(encabezado('Conexiones'));
                if (d.conexiones.length) {
                    d.conexiones.forEach(function (c) {
                        var etq = (c.proveedor || '—') + ' · ' + (c.tipo || '—') + (c.usa_chip ? ' (chip)' : '');
                        cuerpo.appendChild(fila(etq, c.dato, 'Conexiones'));
                    });
                } else {
                    cuerpo.appendChild(fila('Conexiones', '', 'Conexiones'));
                }
                aplicarFiltros();
                fondo.classList.remove('hidden');
                drawer.classList.remove('translate-x-full');
            });
        }

        function cerrar() {
            drawer.classList.add('translate-x-full');
            fondo.classList.add('hidden');
        }

        function textoFicha() {
            if (!datosActuales) return '';
            var t = datosActuales.tienda;
            var lineas = ['Tienda: ' + t.nombre];
            Object.keys(etiquetas).forEach(function (k) { if (!esVacio(t[k])) lineas.push(etiquetas[k] + ': ' + t[k]); });
            datosActuales.conexiones.forEach(function (c) {
                if (!esVacio(c.dato)) lineas.push((c.proveedor || '') + ' · ' + (c.tipo || '') + ': ' + c.dato);
            });
            return lineas.join('\n');
        }

        document.querySelectorAll('.fila-tienda').forEach(function (f) {
            f.addEventListener('click', function () { abrir(this.dataset.id); });
        });
        document.getElementById('drawerCerrar').addEventListener('click', cerrar);
        fondo.addEventListener('click', cerrar);
        filtro.addEventListener('input', aplicarFiltros);
        ocultar.addEventListener('change', aplicarFiltros);
        document.getElementById('copiarFicha').addEventListener('click', function () {
            copiar(textoFicha(), null);
            var b = this; b.innerHTML = '<i class="bi bi-check-lg"></i> Copiado';
            setTimeout(function () { b.innerHTML = '<i class="bi bi-clipboard-check"></i> Copiar ficha'; }, 1200);
        });

        <?php if ($verInicial): ?>abrir(<?= $verInicial ?>);<?php endif; ?>
    })();

    (function () {
        var q = document.getElementById('vistaQ');
        if (!q) return;
        var t;
        q.addEventListener('input', function () {
            clearTimeout(t);
            t = setTimeout(function () { q.form.submit(); }, 500);
        });
    })();
</script>
<?php
$contenido = ob_get_clean();
require __DIR__ . '/../app/views/layout.php';
