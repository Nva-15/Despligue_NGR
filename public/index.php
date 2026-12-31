<?php

require __DIR__ . '/../app/bootstrap.php';
requerir_login();

$u = auth_usuario();
$titulo = 'Inicio';
$activo = 'inicio';

ob_start();
?>
<div class="max-w-3xl">
    <div class="card">
        <div class="card-body">
            <h2 class="text-lg font-semibold text-stone-900">Bienvenido, <?= e($u['nombre']) ?></h2>
            <p class="mt-1 text-stone-500">La base del sistema está lista. Desde aquí administraremos tiendas, marcas, sistemas, conexiones y mantenimiento.</p>
            <div class="mt-5 flex flex-wrap gap-2">
                <span class="badge-green"><i class="bi bi-check-circle"></i> Conexión a MySQL</span>
                <span class="badge-green"><i class="bi bi-check-circle"></i> Inicio de sesión</span>
                <span class="badge-green"><i class="bi bi-check-circle"></i> Estilo NGR</span>
            </div>
        </div>
    </div>
</div>
<?php
$contenido = ob_get_clean();
require __DIR__ . '/../app/views/layout.php';
