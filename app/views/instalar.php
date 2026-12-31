<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Configuración inicial · Despliegues NGR</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#9B1437">
    <link rel="icon" type="image/svg+xml" href="assets/favicon.svg">
    <link rel="stylesheet" href="assets/bootstrap-icons/bootstrap-icons.css">
    <link rel="stylesheet" href="assets/app.css">
    <script src="assets/tema.js"></script>
</head>
<body class="bg-stone-50">
<div class="flex min-h-screen items-center justify-center p-6">
    <div class="w-full max-w-md">
        <div class="mb-8 flex items-center justify-center gap-3">
            <img src="assets/logo-ngr.svg" alt="NGR" class="size-11">
            <div class="leading-tight">
                <p class="text-lg font-semibold tracking-tight">Despliegues NGR</p>
                <p class="text-xs text-stone-500">Configuración inicial</p>
            </div>
        </div>
        <div class="card">
            <div class="card-body">
                <h2 class="text-xl font-semibold">Crear administrador</h2>
                <p class="mt-1 text-sm text-stone-500">Es el primer acceso del sistema. Luego podrá cambiarlo.</p>

                <form method="post" action="instalar.php" class="mt-6 space-y-4">
                    <div>
                        <label for="nombre" class="label">Nombre completo</label>
                        <input id="nombre" name="nombre" type="text" class="input" required value="<?= e($_POST['nombre'] ?? '') ?>">
                    </div>
                    <div>
                        <label for="usuario" class="label">Usuario</label>
                        <input id="usuario" name="usuario" type="text" class="input" required value="<?= e($_POST['usuario'] ?? '') ?>">
                    </div>
                    <div>
                        <label for="clave" class="label">Contraseña</label>
                        <input id="clave" name="clave" type="password" class="input" required minlength="6">
                        <p class="field-help">Mínimo 6 caracteres.</p>
                    </div>

                    <?php if (!empty($error)): ?>
                        <div class="alert-danger"><i class="bi bi-exclamation-triangle"></i><span><?= e($error) ?></span></div>
                    <?php endif; ?>

                    <button type="submit" class="btn-primary w-full"><i class="bi bi-person-plus"></i> Crear y continuar</button>
                </form>
            </div>
        </div>
    </div>
</div>
</body>
</html>
