<?php $anio = date('Y'); ?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Iniciar sesión · Despliegues NGR</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#9B1437">
    <link rel="icon" type="image/svg+xml" href="assets/favicon.svg">
    <link rel="stylesheet" href="assets/bootstrap-icons/bootstrap-icons.css">
    <link rel="stylesheet" href="assets/app.css">
    <script src="assets/tema.js"></script>
</head>
<body>
<div class="grid min-h-screen lg:grid-cols-2">
    <aside class="tema-fijo relative hidden overflow-hidden bg-stone-950 p-12 lg:flex lg:flex-col lg:justify-between">
        <div class="absolute -right-32 -top-32 size-[28rem] rounded-full bg-vino-700/30 blur-3xl"></div>
        <div class="absolute -bottom-40 -left-24 size-[26rem] rounded-full bg-oro-500/20 blur-3xl"></div>
        <div class="relative flex items-center gap-3">
            <img src="assets/logo-ngr.svg" alt="NGR" class="size-11">
            <div class="leading-tight">
                <p class="text-lg font-semibold tracking-tight text-white">Despliegues NGR</p>
                <p class="text-xs text-stone-400">Tiendas y despliegues</p>
            </div>
        </div>
        <div class="relative max-w-md">
            <h1 class="text-4xl font-semibold leading-tight text-white">Administración de tiendas</h1>
            <p class="mt-4 text-base text-stone-400">Tiendas, IP, sistemas, conexiones y estado de mantenimiento en un solo lugar.</p>
            <div class="mt-10 grid grid-cols-3 gap-4 text-stone-300">
                <div class="rounded-xl border border-white/10 bg-white/5 p-4">
                    <i class="bi bi-shop text-2xl text-oro-300"></i>
                    <p class="mt-2 text-xs">Tiendas</p>
                </div>
                <div class="rounded-xl border border-white/10 bg-white/5 p-4">
                    <i class="bi bi-hdd-network text-2xl text-oro-300"></i>
                    <p class="mt-2 text-xs">Conexiones</p>
                </div>
                <div class="rounded-xl border border-white/10 bg-white/5 p-4">
                    <i class="bi bi-wrench-adjustable text-2xl text-oro-300"></i>
                    <p class="mt-2 text-xs">Mantenimiento</p>
                </div>
            </div>
        </div>
        <p class="relative text-xs text-stone-500">© <?= $anio ?> Despliegues NGR</p>
    </aside>

    <main class="relative flex items-center justify-center p-6 sm:p-12">
        <button type="button" id="btnTema" class="btn-icon absolute right-4 top-4" title="Cambiar tema"><i class="bi bi-moon-stars text-lg"></i></button>
        <div class="w-full max-w-sm">
            <div class="mb-10 flex items-center gap-3 lg:hidden">
                <img src="assets/logo-ngr.svg" alt="NGR" class="size-10">
                <p class="text-lg font-semibold tracking-tight">Despliegues NGR</p>
            </div>

            <h2 class="text-2xl font-semibold">Iniciar sesión</h2>
            <p class="mt-1 text-stone-500">Ingrese con su usuario y contraseña.</p>

            <form method="post" action="login.php" class="mt-8 space-y-5" autocomplete="on">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <div>
                    <label for="usuario" class="label">Usuario</label>
                    <div class="relative">
                        <i class="bi bi-person absolute left-3 top-1/2 -translate-y-1/2 text-stone-400"></i>
                        <input id="usuario" name="usuario" type="text" class="input pl-9!" autocomplete="username" required autofocus value="<?= e($_POST['usuario'] ?? '') ?>">
                    </div>
                </div>
                <div>
                    <label for="clave" class="label">Contraseña</label>
                    <div class="relative">
                        <i class="bi bi-lock absolute left-3 top-1/2 -translate-y-1/2 text-stone-400"></i>
                        <input id="clave" name="clave" type="password" class="input px-9!" autocomplete="current-password" required placeholder="••••••••">
                        <button type="button" id="verClave" class="btn-icon absolute right-2 top-1/2 size-7! -translate-y-1/2" aria-label="Mostrar u ocultar"><i class="bi bi-eye"></i></button>
                    </div>
                </div>

                <?php if (!empty($error)): ?>
                    <div class="alert-danger"><i class="bi bi-exclamation-triangle"></i><span><?= e($error) ?></span></div>
                <?php endif; ?>

                <button type="submit" class="btn-primary btn-lg w-full"><i class="bi bi-box-arrow-in-right"></i> Ingresar</button>
            </form>
        </div>
    </main>
</div>
<script>
    (function () {
        var btn = document.getElementById('btnTema');
        function pintar() {
            var oscuro = document.documentElement.classList.contains('dark');
            btn.querySelector('i').className = oscuro ? 'bi bi-sun text-lg' : 'bi bi-moon-stars text-lg';
        }
        btn.addEventListener('click', function () {
            var oscuro = document.documentElement.classList.toggle('dark');
            try { localStorage.setItem('tema', oscuro ? 'oscuro' : 'claro'); } catch (e) {}
            pintar();
        });
        pintar();

        var ver = document.getElementById('verClave');
        var clave = document.getElementById('clave');
        ver.addEventListener('click', function () {
            var visible = clave.type === 'text';
            clave.type = visible ? 'password' : 'text';
            ver.querySelector('i').className = visible ? 'bi bi-eye' : 'bi bi-eye-slash';
        });
    })();
</script>
</body>
</html>
