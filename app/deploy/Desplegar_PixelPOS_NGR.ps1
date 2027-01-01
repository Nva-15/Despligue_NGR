# ==========================================================
#  Despliegue PixelPOS NGR  (nativo, para el portal Despliegues NGR)
#  Corre en el SERVER de la tienda. Dos formas de ejecutarlo:
#   - WinRM directo  : Invoke-Command -FilePath este.ps1
#   - Tarea local    : el portal lo deja en la tienda y lo corre como tarea programada
#
#  Secuencia:
#   1. Cerrar apps del server (en orden).
#   2. Soltar el compartido D:\PixelPos (cerrar archivos/sesiones SMB; o reiniciar LanmanServer).
#   3. Detener servicios (salta el que no exista).
#   4. Respaldo de lo que se reemplaza + robocopy del paquete (no borra lo demas).
#   5. Reconectar compartido.
#   6. Reabrir apps por su ACCESO DIRECTO del escritorio, en orden, visibles.
#   7. Iniciar servicios.
#
#  -Rollback 1 regresa al ultimo respaldo. -Forzar 1 reinicia LanmanServer para soltar el compartido.
#  Codigos de salida: 0 = OK | 1 = con avisos/errores | 2 = sin .zip / sin respaldo
# ==========================================================
param(
    [string]$Zip = '',
    [int]$Rollback = 0,
    [int]$Forzar = 0
)

# ---------------- CONFIGURACION ----------------
$Destino     = 'D:\PixelPos'
$ZipDir      = 'D:\Despliegues'
$BackupRoot  = 'D:\Despliegues\_backup'
$EsperaSeg   = 60

# Servicios a reiniciar (lista unica; el que no exista se omite, no es error)
$Servicios = @('spooler', 'APILocalService', 'ASSA_Comanda', 'ASSA_Sovos', 'ASSA_KioskoNGR', 'Servicio_PJ')

# Apps a CERRAR, en orden (nombres de proceso, sin .exe). Se omite el que no este corriendo.
$CerrarOrden = @('dbsrv10', 'LicenseManager', 'PixelRemote', 'PixelBackUpServer', 'SYSTEMSET', 'ASSA_ImpresionEtiqueta', 'PixelPointPOS', 'impPixel')

# Apps a REABRIR, en orden, por el .exe destino de su acceso directo del escritorio.
# Solo se reabre el acceso directo que EXISTA en ese escritorio (asi se adapta a server/modulo/PJ).
# SYSTEMSET NO se reabre a proposito.
$ReabrirOrden = @('dbsrv10.exe', 'LicenseManager.exe', 'PixelRemote.exe', 'PixelBackUpServer.exe', 'ASSA_ImpresionEtiqueta.exe', 'PixelPointPOS.exe', 'impPixel.exe')
# -----------------------------------------------

$ErrorActionPreference = 'Continue'
Add-Type -AssemblyName System.ServiceProcess
$Espera  = New-TimeSpan -Seconds $EsperaSeg
$Errores = 0

$LogDir = Join-Path $env:ProgramData 'DespliegueNGR'
try { if (-not (Test-Path $LogDir)) { New-Item -ItemType Directory -Path $LogDir -Force -ErrorAction Stop | Out-Null } } catch { $LogDir = $env:TEMP }
$LogFile = Join-Path $LogDir ('Despliegue_{0}.log' -f (Get-Date -Format 'yyyyMMdd_HHmmss'))

function Log([string]$m) {
    $l = '[{0}] {1}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $m
    [Console]::Out.WriteLine($l)
    try { Add-Content -Path $LogFile -Value $l -ErrorAction Stop } catch {}
}
function Msg($err) { $e = $err.Exception; while ($e.InnerException) { $e = $e.InnerException }; return $e.Message }
function Existe-Servicio([string]$n) { return [bool](Get-Service -Name $n -ErrorAction SilentlyContinue) }
function Pid-Servicio([string]$n) { $w = Get-WmiObject Win32_Service -Filter ("Name='{0}'" -f $n) -ErrorAction SilentlyContinue; if ($w) { [int]$w.ProcessId } else { 0 } }

function Detener-Servicio([string]$n) {
    if (-not (Existe-Servicio $n)) { Log "[svc $n] no existe (se omite)."; return $true }
    $svc = New-Object System.ServiceProcess.ServiceController($n)
    try { $svc.Refresh() } catch {}
    if ($svc.Status -eq 'Stopped') { Log "[svc $n] ya estaba detenido."; return $true }
    Log "[svc $n] deteniendo..."
    try { if ($svc.Status -ne 'StopPending') { $svc.Stop() } } catch { Log "[svc $n] aviso: $(Msg $_)" }
    try { $svc.WaitForStatus('Stopped', $Espera); Log "[svc $n] detenido."; return $true }
    catch {
        $p = Pid-Servicio $n
        if ($p -gt 0) {
            Log "[svc $n] no se detuvo en $EsperaSeg s. Forzando PID $p..."
            try { Stop-Process -Id $p -Force -ErrorAction Stop; Start-Sleep 3; Log "[svc $n] proceso finalizado."; return $true }
            catch { Log "[svc $n] ERROR al forzar: $(Msg $_)"; return $false }
        }
        Log "[svc $n] ERROR: no se detuvo."; return $false
    }
}
function Iniciar-Servicio([string]$n) {
    if (-not (Existe-Servicio $n)) { return }
    $svc = New-Object System.ServiceProcess.ServiceController($n)
    try { $svc.Refresh() } catch {}
    if ($svc.Status -eq 'Running') { Log "[svc $n] ya estaba en ejecucion."; return }
    Log "[svc $n] iniciando..."
    try { if ($svc.Status -ne 'StartPending') { $svc.Start() }; $svc.WaitForStatus('Running', $Espera); Log "[svc $n] iniciado." }
    catch { Log "[svc $n] ERROR al iniciar: $(Msg $_)"; $script:Errores++ }
}

function Cerrar-Apps {
    Log '---------- Cerrando aplicaciones del server ----------'
    foreach ($p in $CerrarOrden) {
        $procs = @(Get-Process -Name $p -ErrorAction SilentlyContinue)
        if ($procs.Count -eq 0) { Log "[app $p] no estaba abierta."; continue }
        try { Stop-Process -Name $p -Force -ErrorAction Stop; Log "[app $p] cerrada ($($procs.Count))." }
        catch { Log "[app $p] ERROR al cerrar: $(Msg $_)"; $script:Errores++ }
    }
    Start-Sleep -Seconds 3
}

function Soltar-Compartido {
    Log '---------- Soltando el compartido D:\PixelPos ----------'
    # 1) Intento con cmdlets SMB (Windows 8 / Server 2012+)
    $hechoSmb = $false
    try {
        if (Get-Command Get-SmbOpenFile -ErrorAction SilentlyContinue) {
            $abiertos = @(Get-SmbOpenFile -ErrorAction SilentlyContinue | Where-Object { $_.Path -like ($Destino + '*') })
            foreach ($a in $abiertos) { try { Close-SmbFile -FileId $a.FileId -Force -ErrorAction Stop } catch {} }
            Log ("[smb] archivos abiertos cerrados: {0}" -f $abiertos.Count)
            $sesiones = @(Get-SmbSession -ErrorAction SilentlyContinue)
            foreach ($s in $sesiones) { try { Close-SmbSession -SessionId $s.SessionId -Force -ErrorAction Stop } catch {} }
            Log ("[smb] sesiones cerradas: {0}" -f $sesiones.Count)
            $hechoSmb = $true
        }
    } catch { Log "[smb] aviso: $(Msg $_)" }

    # 2) Respaldo sin cmdlets SMB: cerrar todas las sesiones entrantes (independiente del idioma)
    if (-not $hechoSmb) {
        try { & net.exe session /delete /y 2>&1 | Out-Null; Log '[smb] sesiones cerradas con net session /delete.' }
        catch { Log "[smb] aviso net session: $(Msg $_)" }
    }

    # 3) Garantia total (opcional): reiniciar el servicio Servidor -> desconecta todo
    if ($Forzar -ne 0) {
        Log '[smb] Forzar: reiniciando servicio Servidor (LanmanServer)...'
        try { & net.exe stop server /y 2>&1 | Out-Null; Start-Sleep 2 } catch { Log "[smb] aviso al detener LanmanServer: $(Msg $_)" }
    }
    Start-Sleep -Seconds 2
}

function Reconectar-Compartido {
    # Si se detuvo el servicio Servidor, se vuelve a iniciar para que las cajas reconecten.
    $srv = Get-Service -Name 'LanmanServer' -ErrorAction SilentlyContinue
    if ($srv -and $srv.Status -ne 'Running') {
        Log '[smb] reiniciando servicio Servidor (LanmanServer) para reconectar cajas...'
        try { & net.exe start server 2>&1 | Out-Null } catch { Log "[smb] aviso al iniciar LanmanServer: $(Msg $_)" }
    }
}

function Usuario-Consola {
    # Usuario con sesion interactiva iniciada (DOMINIO\usuario) o $null.
    try {
        $u = (Get-WmiObject -Class Win32_ComputerSystem -ErrorAction SilentlyContinue).UserName
        if ($u -and $u.Trim() -ne '') { return $u.Trim() }
    } catch {}
    return $null
}

function Resolver-Lnk([string]$ruta) {
    try {
        $sh = New-Object -ComObject WScript.Shell
        $l = $sh.CreateShortcut($ruta)
        return $l.TargetPath
    } catch { return '' }
}

function Reabrir-Apps {
    Log '---------- Reabriendo aplicaciones (accesos directos del escritorio) ----------'
    $usuario = Usuario-Consola
    if (-not $usuario) {
        Log 'ATENCION: no hay usuario con sesion iniciada; no se pueden abrir apps visibles ahora. Se abriran cuando alguien inicie sesion.'
        return
    }
    Log ("Sesion interactiva: {0}" -f $usuario)

    # Reunir accesos directos del escritorio publico y del usuario
    $escritorios = @()
    if ($env:PUBLIC) { $escritorios += (Join-Path $env:PUBLIC 'Desktop') }
    $corto = $usuario.Split('\')[-1]
    foreach ($base in @("C:\Users\$corto\Desktop", "C:\Users\$usuario\Desktop")) { if (Test-Path $base) { $escritorios += $base } }
    $escritorios = @($escritorios | Select-Object -Unique | Where-Object { Test-Path $_ })

    $lnks = @()
    foreach ($d in $escritorios) { $lnks += @(Get-ChildItem -LiteralPath $d -Filter *.lnk -ErrorAction SilentlyContinue) }

    foreach ($exe in $ReabrirOrden) {
        $match = $null
        foreach ($lnk in $lnks) {
            $target = Resolver-Lnk $lnk.FullName
            if ($target -and ([IO.Path]::GetFileName($target)).ToLower() -eq $exe.ToLower()) { $match = $lnk; break }
        }
        if (-not $match) { Log "[reabrir $exe] no hay acceso directo en el escritorio (se omite)."; continue }

        # Abrir el acceso directo EN LA SESION DEL USUARIO (visible) via tarea programada /IT
        $tn = 'NGR_Reabrir_' + [IO.Path]::GetFileNameWithoutExtension($exe)
        $tr = 'explorer.exe "' + $match.FullName + '"'
        try {
            & schtasks.exe /Create /TN $tn /TR $tr /SC ONCE /ST 00:00 /RU $usuario /IT /F 2>&1 | Out-Null
            & schtasks.exe /Run /TN $tn 2>&1 | Out-Null
            Start-Sleep -Seconds 3
            & schtasks.exe /Delete /TN $tn /F 2>&1 | Out-Null
            Log "[reabrir $exe] lanzado desde: $($match.Name)"
        } catch {
            Log "[reabrir $exe] ERROR: $(Msg $_)"; $script:Errores++
        }
    }
}

# ==========================================================
#  ROLLBACK
# ==========================================================
if ($Rollback -ne 0) {
    Log '==================== INICIO ROLLBACK ===================='
    Log ("Equipo: {0} | Destino: {1}" -f $env:COMPUTERNAME, $Destino)
    $punt = Join-Path $BackupRoot '_ultimo.txt'
    if (-not (Test-Path $punt)) { Log "No hay respaldo para revertir (falta $punt)."; exit 2 }
    $id = (Get-Content -LiteralPath $punt -Raw -ErrorAction SilentlyContinue); if ($id) { $id = $id.Trim() }
    $bdir = Join-Path $BackupRoot $id
    if (-not $id -or -not (Test-Path $bdir)) { Log "El respaldo indicado no existe: $bdir"; exit 2 }
    Log ("Respaldo a restaurar: {0}" -f $bdir)

    Cerrar-Apps
    Soltar-Compartido
    foreach ($n in $Servicios) { if (-not (Detener-Servicio $n)) { $Errores++ } }

    $rep = Join-Path $bdir 'reemplazados'
    if (Test-Path $rep) {
        Log '---------- Restaurando archivos reemplazados ----------'
        $rcLog = Join-Path $LogDir ('rollback_{0}.log' -f (Get-Date -Format 'yyyyMMdd_HHmmss'))
        & robocopy.exe $rep $Destino /E /IS /R:2 /W:3 /NP /NDL /NFL /LOG:$rcLog | Out-Null
        if ($LASTEXITCODE -ge 8) { $Errores++ }
        Log ("robocopy (restaurar) codigo {0}." -f $LASTEXITCODE)
    } else { Log 'El respaldo no tenia archivos reemplazados.' }

    $addList = Join-Path $bdir 'agregados.txt'
    if (Test-Path $addList) {
        Log '---------- Quitando archivos agregados por el despliegue ----------'
        foreach ($rel in @(Get-Content -LiteralPath $addList -ErrorAction SilentlyContinue)) {
            if (-not $rel -or -not $rel.Trim()) { continue }
            $f = Join-Path $Destino $rel.Trim()
            if (Test-Path -LiteralPath $f) { try { Remove-Item -LiteralPath $f -Force -ErrorAction Stop } catch { Log ("No se pudo borrar {0}: {1}" -f $f, (Msg $_)) } }
        }
    }

    Reconectar-Compartido
    Reabrir-Apps
    foreach ($n in $Servicios) { Iniciar-Servicio $n }
    try { Move-Item -LiteralPath $punt -Destination (Join-Path $BackupRoot ('_revertido_{0}.txt' -f $id)) -Force -ErrorAction Stop } catch {}

    Log "Log: $LogFile"
    if ($Errores -gt 0) { Log "RESULTADO: ROLLBACK con $Errores aviso(s)."; exit 1 }
    Log 'RESULTADO: ROLLBACK COMPLETADO.'; exit 0
}

# ==========================================================
#  DESPLIEGUE
# ==========================================================
Log '==================== INICIO DESPLIEGUE ===================='
Log ("Equipo: {0} | Destino: {1}" -f $env:COMPUTERNAME, $Destino)

# ---------- 1. localizar el .zip ----------
if ($Zip) {
    if (-not (Test-Path -LiteralPath $Zip)) { Log "No existe el .zip indicado: $Zip"; exit 2 }
    $zipItem = Get-Item -LiteralPath $Zip
} else {
    if (-not (Test-Path $ZipDir)) { Log "No existe $ZipDir. Primero copie el .zip."; exit 2 }
    $zipItem = Get-ChildItem -Path $ZipDir -Recurse -Filter *.zip -ErrorAction SilentlyContinue | Where-Object { $_.FullName -notmatch '\\_extract\\' -and $_.FullName -notmatch '\\_backup\\' } | Sort-Object LastWriteTime -Descending | Select-Object -First 1
}
if (-not $zipItem) { Log "No se encontro ningun .zip en $ZipDir."; exit 2 }
Log ("ZIP: {0} ({1:N1} MB)" -f $zipItem.FullName, ($zipItem.Length / 1MB))

# ---------- 2. descomprimir ----------
$Extract = Join-Path $ZipDir ('_extract\' + (Get-Date -Format 'yyyyMMdd_HHmmss'))
try {
    New-Item -ItemType Directory -Path $Extract -Force | Out-Null
    try { Add-Type -AssemblyName System.IO.Compression.FileSystem -ErrorAction Stop; [System.IO.Compression.ZipFile]::ExtractToDirectory($zipItem.FullName, $Extract) }
    catch { $sh = New-Object -ComObject Shell.Application; $sh.NameSpace($Extract).CopyHere($sh.NameSpace($zipItem.FullName).Items(), 0x14); Start-Sleep 2 }
    Log "Descomprimido en: $Extract"
} catch { Log "ERROR al descomprimir: $(Msg $_)"; exit 1 }

$hijos = @(Get-ChildItem -LiteralPath $Extract -Force)
if ($hijos.Count -eq 1 -and $hijos[0].PSIsContainer) { $Origen = $hijos[0].FullName } else { $Origen = $Extract }
# Si el paquete envuelve todo en una carpeta con el nombre del destino, subir su contenido un nivel
$leaf = Split-Path $Destino -Leaf
$wrap = @(Get-ChildItem -LiteralPath $Origen -Force | Where-Object { $_.PSIsContainer -and $_.Name -ieq $leaf }) | Select-Object -First 1
if ($wrap) {
    foreach ($item in @(Get-ChildItem -LiteralPath $wrap.FullName -Force)) {
        $t = Join-Path $Origen $item.Name
        if (Test-Path -LiteralPath $t) { if ($item.PSIsContainer) { & robocopy.exe $item.FullName $t /E /MOVE /NFL /NDL /NP /R:2 /W:3 | Out-Null } else { Move-Item -LiteralPath $item.FullName -Destination $t -Force } }
        else { Move-Item -LiteralPath $item.FullName -Destination $Origen -Force }
    }
    Remove-Item -LiteralPath $wrap.FullName -Recurse -Force -ErrorAction SilentlyContinue
}
Log "Origen a copiar: $Origen"

# ---------- 3. cerrar apps + soltar compartido + detener servicios ----------
Cerrar-Apps
Soltar-Compartido
Log '---------- Deteniendo servicios ----------'
foreach ($n in $Servicios) { if (-not (Detener-Servicio $n)) { $Errores++ } }
Start-Sleep -Seconds 2

# ---------- 4. respaldo ----------
if (-not (Test-Path $Destino)) { New-Item -ItemType Directory -Path $Destino -Force | Out-Null }
$BkId = Get-Date -Format 'yyyyMMdd_HHmmss'
$Bdir = Join-Path $BackupRoot $BkId
$BkRep = Join-Path $Bdir 'reemplazados'
$reemplazados = 0; $agregados = 0
try {
    New-Item -ItemType Directory -Path $Bdir -Force | Out-Null
    Log "---------- Respaldo previo en $Bdir ----------"
    $origLen = $Origen.TrimEnd('\').Length
    $nuevosRel = New-Object System.Collections.ArrayList
    foreach ($f in @(Get-ChildItem -LiteralPath $Origen -Recurse -Force -ErrorAction SilentlyContinue)) {
        if ($f.PSIsContainer) { continue }
        $rel = $f.FullName.Substring($origLen).TrimStart('\')
        $dest = Join-Path $Destino $rel
        if (Test-Path -LiteralPath $dest) {
            $bt = Join-Path $BkRep $rel; $btDir = Split-Path $bt -Parent
            if (-not (Test-Path -LiteralPath $btDir)) { New-Item -ItemType Directory -Path $btDir -Force | Out-Null }
            try { Copy-Item -LiteralPath $dest -Destination $bt -Force -ErrorAction Stop; $reemplazados++ } catch { Log ("Aviso: no se pudo respaldar {0}: {1}" -f $dest, (Msg $_)) }
        } else { [void]$nuevosRel.Add($rel); $agregados++ }
    }
    Set-Content -LiteralPath (Join-Path $Bdir 'agregados.txt') -Value @($nuevosRel) -Encoding UTF8
    if (-not (Test-Path $BackupRoot)) { New-Item -ItemType Directory -Path $BackupRoot -Force | Out-Null }
    Set-Content -LiteralPath (Join-Path $BackupRoot '_ultimo.txt') -Value $BkId -Encoding UTF8
    Log ("Respaldo listo: {0} reemplazados, {1} nuevos." -f $reemplazados, $agregados)
} catch {
    Log "ERROR al respaldar: $(Msg $_). Se cancela para no dejar la tienda sin respaldo."
    Reconectar-Compartido; foreach ($n in $Servicios) { Iniciar-Servicio $n }; exit 1
}

# ---------- 5. fusionar (robocopy, sin borrar). Reintenta tras forzar LanmanServer si hay archivos en uso ----------
function Copiar-Componentes {
    $rcLog = Join-Path $LogDir ('robocopy_{0}.log' -f (Get-Date -Format 'yyyyMMdd_HHmmss'))
    & robocopy.exe $Origen $Destino /E /IS /R:3 /W:5 /NP /NDL /NFL /LOG:$rcLog | Out-Null
    $rc = $LASTEXITCODE
    Log ("robocopy codigo {0} ({1})." -f $rc, $(if ($rc -lt 8) { 'OK' } else { 'con archivos en uso' }))
    return @{ rc = $rc; log = $rcLog }
}
Log "---------- Copiando componentes a $Destino (reemplaza y agrega, no borra) ----------"
$r1 = Copiar-Componentes
$NoCopiados = 0
if ($r1.rc -ge 8) {
    Log 'Algunos archivos estaban en uso. Forzando liberacion del compartido (LanmanServer) y reintentando...'
    try { & net.exe stop server /y 2>&1 | Out-Null; Start-Sleep 2 } catch {}
    $r2 = Copiar-Componentes
    try { & net.exe start server 2>&1 | Out-Null } catch {}
    if ($r2.rc -ge 8) {
        $Errores++
        $fallidos = @()
        foreach ($ln in @(Get-Content -LiteralPath $r2.log -ErrorAction SilentlyContinue)) {
            if ($ln -match 'ERROR\s+\d+\s+\(0x[0-9A-Fa-f]+\)\s+Copying File\s+(.+?)\s*$') { $fallidos += $Matches[1].Trim() }
        }
        $fallidos = @($fallidos | Select-Object -Unique); $NoCopiados = $fallidos.Count
        if ($NoCopiados -gt 0) { Set-Content -LiteralPath (Join-Path $Bdir 'no_copiados.txt') -Value $fallidos -Encoding UTF8; Log ("ATENCION: {0} archivo(s) NO se copiaron (en uso)." -f $NoCopiados) }
    }
}

# ---------- 6. reconectar + reabrir apps + iniciar servicios ----------
Reconectar-Compartido
Reabrir-Apps
Log '---------- Iniciando servicios ----------'
foreach ($n in $Servicios) { Iniciar-Servicio $n }

try { Remove-Item -LiteralPath $Extract -Recurse -Force -ErrorAction SilentlyContinue } catch {}

$camb = "{0} reemplazados, {1} agregados" -f $reemplazados, $agregados
Log '========================================'
Log ("CAMBIOS: reemplazados={0} agregados={1} nocopiados={2}" -f $reemplazados, $agregados, $NoCopiados)
Log ("Respaldo para revertir: {0}" -f $Bdir)
Log "Log: $LogFile"
if ($NoCopiados -gt 0) { Log ("RESULTADO: {0} archivo(s) NO se copiaron (en uso); el resto si ({1})." -f $NoCopiados, $camb); exit 1 }
if ($Errores -gt 0)    { Log ("RESULTADO: despliegue con {0} aviso(s) ({1})." -f $Errores, $camb); exit 1 }
Log ("RESULTADO: COMPONENTES DESPLEGADOS ({0})." -f $camb); exit 0
