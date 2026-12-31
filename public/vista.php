<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_login();

$filtros = [
    'q' => trim($_GET['q'] ?? ''),
    'marca' => $_GET['marca'] ?? '',
];

$porPagina = 24;
$pagina = max(1, (int) ($_GET['p'] ?? 1));
$total = tiendas_contar($db, $filtros);
$paginas = max(1, (int) ceil($total / $porPagina));
$pagina = min($pagina, $paginas);
$offset = ($pagina - 1) * $porPagina;

$tiendas = tiendas_listar($db, $filtros, $porPagina, $offset);
$marcas = marcas_todas($db, true);
$verInicial = (int) ($_GET['ver'] ?? 0);

$qs = fn (array $extra) => http_build_query(array_merge($filtros, $extra));

$titulo = 'Vista por marcas';
$activo = 'vista';

ob_start();
?>
<div class="page-header">
    <div>
        <h2 class="page-title">Vista por marcas</h2>
        <p class="page-subtitle">Consulta de tiendas · toca “Más detalles” para ver y copiar todo</p>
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

<form method="get" class="mb-4 max-w-md">
    <input type="hidden" name="marca" value="<?= e($filtros['marca']) ?>">
    <div class="relative">
        <i class="bi bi-search absolute left-3 top-1/2 -translate-y-1/2 text-stone-400"></i>
        <input type="text" name="q" value="<?= e($filtros['q']) ?>" class="input pl-9!" placeholder="Buscar tienda, IP o sucursal">
    </div>
</form>

<?php if (!$tiendas): ?>
    <div class="card"><div class="card-body"><div class="empty-state"><i class="bi bi-shop text-3xl"></i><p>No hay tiendas que coincidan.</p></div></div></div>
<?php else: ?>
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <?php foreach ($tiendas as $t): ?>
            <?php $ei = estado_info($t['estado']); ?>
            <div class="card">
                <div class="card-body">
                    <div class="flex items-center justify-between gap-2">
                        <span class="inline-flex items-center gap-2 text-sm text-stone-600">
                            <?php if (!empty($t['marca_logo'])): ?>
                                <img src="<?= e($t['marca_logo']) ?>" alt="" class="size-6 rounded object-contain">
                            <?php else: ?>
                                <span class="inline-block size-3 rounded-full" style="background:<?= e($t['marca_color'] ?? '#a8a29e') ?>"></span>
                            <?php endif; ?>
                            <?= e($t['marca_nombre'] ?? '—') ?>
                        </span>
                        <span class="<?= $ei['clase'] ?>"><?= $ei['etiqueta'] ?></span>
                    </div>
                    <h3 class="mt-3 text-base font-semibold text-stone-900"><?= e($t['nombre']) ?></h3>
                    <dl class="mt-2 space-y-1 text-sm">
                        <div class="flex gap-2"><dt class="w-16 shrink-0 text-stone-400">IP</dt><dd class="tabular-nums text-stone-700"><?= e($t['ip'] ?: '—') ?></dd></div>
                        <div class="flex gap-2"><dt class="w-16 shrink-0 text-stone-400">Dirección</dt><dd class="text-stone-700"><?= e($t['direccion'] ?: '—') ?></dd></div>
                    </dl>
                    <button type="button" class="btn-secondary btn-sm mt-4 w-full ver-mas" data-id="<?= $t['id'] ?>"><i class="bi bi-list-ul"></i> Más detalles</button>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if ($paginas > 1): ?>
        <div class="mt-5 flex items-center justify-center gap-2 text-sm">
            <a href="?<?= e($qs(['p' => $pagina - 1])) ?>" class="btn-secondary btn-sm <?= $pagina <= 1 ? 'pointer-events-none opacity-40' : '' ?>"><i class="bi bi-chevron-left"></i></a>
            <span class="text-stone-500">Página <?= $pagina ?> de <?= $paginas ?></span>
            <a href="?<?= e($qs(['p' => $pagina + 1])) ?>" class="btn-secondary btn-sm <?= $pagina >= $paginas ? 'pointer-events-none opacity-40' : '' ?>"><i class="bi bi-chevron-right"></i></a>
        </div>
    <?php endif; ?>
<?php endif; ?>

<div id="drawerBg" class="fixed inset-0 z-40 hidden bg-black/40"></div>
<aside id="drawer" class="fixed inset-y-0 right-0 z-50 flex w-full max-w-md translate-x-full flex-col bg-superficie shadow-2xl transition-transform duration-200">
    <div class="flex items-center justify-between gap-3 border-b border-stone-200 p-4">
        <h3 id="drawerTitulo" class="text-base font-semibold text-stone-900">Detalles</h3>
        <button type="button" id="drawerCerrar" class="btn-icon"><i class="bi bi-x-lg text-lg"></i></button>
    </div>
    <div id="drawerCuerpo" class="flex-1 overflow-y-auto p-4"></div>
    <div class="border-t border-stone-200 p-4">
        <button type="button" id="copiarTodo" class="btn-primary w-full"><i class="bi bi-clipboard-check"></i> Copiar todo</button>
    </div>
</aside>

<script>
    (function () {
        var drawer = document.getElementById('drawer');
        var fondo = document.getElementById('drawerBg');
        var cuerpo = document.getElementById('drawerCuerpo');
        var titulo = document.getElementById('drawerTitulo');
        var datosActuales = null;

        var etiquetas = {
            marca: 'Marca', sistema: 'Sistema', ip: 'IP', direccion: 'Dirección', correo: 'Correo',
            ho: 'N° HO (Pixel)', codigo_sap: 'Código SAP', serie_sunat: 'Serie SUNAT',
            cod_sunat: 'Cód. SUNAT', serie_doc_manuales: 'Serie doc. manuales', sucursal: 'Sucursal'
        };

        function fila(label, valor) {
            var div = document.createElement('div');
            div.className = 'flex items-start justify-between gap-3 border-b border-stone-100 py-2';
            div.innerHTML = '<div class="min-w-0"><p class="text-xs text-stone-500">' + label + '</p>'
                + '<p class="break-all text-sm font-medium text-stone-900">' + (valor || '—') + '</p></div>';
            if (valor) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn-icon shrink-0';
                btn.title = 'Copiar';
                btn.innerHTML = '<i class="bi bi-clipboard"></i>';
                btn.addEventListener('click', function () { copiar(valor, btn); });
                div.appendChild(btn);
            }
            return div;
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

        function abrir(id) {
            fetch('vista-detalle.php?id=' + id).then(function (r) { return r.json(); }).then(function (d) {
                if (!d.ok) return;
                datosActuales = d;
                var t = d.tienda;
                titulo.textContent = t.nombre;
                cuerpo.innerHTML = '';
                Object.keys(etiquetas).forEach(function (k) {
                    if (t[k]) cuerpo.appendChild(fila(etiquetas[k], t[k]));
                });
                var est = t.estado === 'mantenimiento'
                    ? 'En mantenimiento' + (t.mantenimiento_hasta ? ' hasta ' + t.mantenimiento_hasta : '')
                    : (t.estado === 'inactivo' ? 'Inactivo' : 'Activo');
                cuerpo.appendChild(fila('Estado', est));
                if (t.observacion) cuerpo.appendChild(fila('Observación', t.observacion));

                if (d.conexiones.length) {
                    var h = document.createElement('p');
                    h.className = 'mt-4 mb-1 text-xs font-semibold uppercase tracking-wide text-stone-400';
                    h.textContent = 'Conexiones';
                    cuerpo.appendChild(h);
                    d.conexiones.forEach(function (c) {
                        var etq = (c.proveedor || '—') + ' · ' + (c.tipo || '—') + (c.usa_chip ? ' (chip)' : '');
                        cuerpo.appendChild(fila(etq, c.dato));
                    });
                }
                fondo.classList.remove('hidden');
                drawer.classList.remove('translate-x-full');
            });
        }

        function cerrar() {
            drawer.classList.add('translate-x-full');
            fondo.classList.add('hidden');
        }

        function textoTodo() {
            if (!datosActuales) return '';
            var t = datosActuales.tienda;
            var lineas = ['Tienda: ' + t.nombre];
            Object.keys(etiquetas).forEach(function (k) { if (t[k]) lineas.push(etiquetas[k] + ': ' + t[k]); });
            datosActuales.conexiones.forEach(function (c) {
                lineas.push((c.proveedor || '') + ' · ' + (c.tipo || '') + ': ' + (c.dato || ''));
            });
            return lineas.join('\n');
        }

        document.querySelectorAll('.ver-mas').forEach(function (b) {
            b.addEventListener('click', function () { abrir(this.dataset.id); });
        });
        document.getElementById('drawerCerrar').addEventListener('click', cerrar);
        fondo.addEventListener('click', cerrar);
        document.getElementById('copiarTodo').addEventListener('click', function () { copiar(textoTodo(), null); this.innerHTML = '<i class="bi bi-check-lg"></i> Copiado'; var b = this; setTimeout(function () { b.innerHTML = '<i class="bi bi-clipboard-check"></i> Copiar todo'; }, 1200); });

        <?php if ($verInicial): ?>abrir(<?= $verInicial ?>);<?php endif; ?>
    })();
</script>
<?php
$contenido = ob_get_clean();
require __DIR__ . '/../app/views/layout.php';
