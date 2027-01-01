# ==========================================================
#  Reinicio de servicios PixelPOS (para el portal Despliegues NGR)
#  Corre en el SERVER de la tienda. Detiene e inicia los servicios;
#  el que no exista en ese equipo se OMITE (no es error).
#  Codigos de salida: 0 = todos en ejecucion | 1 = alguno con error | 2 = ninguno existe
# ==========================================================

$Servicios  = @('spooler', 'APILocalService', 'ASSA_Comanda', 'ASSA_Sovos', 'ASSA_KioskoNGR', 'Servicio_PJ')
$TimeoutSeg = 60

$ErrorActionPreference = 'Continue'
Add-Type -AssemblyName System.ServiceProcess
$Espera  = New-TimeSpan -Seconds $TimeoutSeg
$Errores = 0

$LogDir = Join-Path $env:ProgramData 'DespliegueNGR'
try { if (-not (Test-Path $LogDir)) { New-Item -ItemType Directory -Path $LogDir -Force -ErrorAction Stop | Out-Null } } catch { $LogDir = $env:TEMP }
$LogFile = Join-Path $LogDir ('Reinicio_{0}.log' -f (Get-Date -Format 'yyyyMMdd_HHmmss'))

function Log([string]$m) {
    $l = '[{0}] {1}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $m
    [Console]::Out.WriteLine($l)
    try { Add-Content -Path $LogFile -Value $l -ErrorAction Stop } catch {}
}
function Msg($err) { $e = $err.Exception; while ($e.InnerException) { $e = $e.InnerException }; return $e.Message }
function Pid-Servicio([string]$n) { $w = Get-WmiObject Win32_Service -Filter ("Name='{0}'" -f $n) -ErrorAction SilentlyContinue; if ($w) { [int]$w.ProcessId } else { 0 } }

function Detener([string]$n) {
    $svc = New-Object System.ServiceProcess.ServiceController($n)
    Log "[$n] estado: $($svc.Status)"
    if ($svc.Status -eq 'Stopped') { Log "[$n] ya estaba detenido."; return $true }
    Log "[$n] deteniendo..."
    try { if ($svc.Status -ne 'StopPending') { $svc.Stop() } } catch { Log "[$n] aviso: $(Msg $_)" }
    try { $svc.WaitForStatus('Stopped', $Espera); Log "[$n] detenido."; return $true }
    catch {
        $svc.Refresh(); $p = Pid-Servicio $n
        if ($p -gt 0) {
            Log "[$n] no se detuvo en $TimeoutSeg s. Forzando PID $p..."
            try { Stop-Process -Id $p -Force -ErrorAction Stop; Start-Sleep 3; Log "[$n] proceso finalizado."; return $true }
            catch { Log "[$n] ERROR al forzar: $(Msg $_)"; return $false }
        }
        Log "[$n] ERROR: no se detuvo."; return $false
    }
}
function Iniciar([string]$n) {
    $svc = New-Object System.ServiceProcess.ServiceController($n)
    if ($svc.Status -eq 'Running') { Log "[$n] ya estaba en ejecucion."; return $true }
    $w = Get-WmiObject Win32_Service -Filter ("Name='{0}'" -f $n) -ErrorAction SilentlyContinue
    if ($w -and $w.StartMode -eq 'Disabled') { Log "[$n] ERROR: esta deshabilitado."; return $false }
    Log "[$n] iniciando..."
    try { if ($svc.Status -ne 'StartPending') { $svc.Start() } } catch { Log "[$n] ERROR al iniciar: $(Msg $_)"; return $false }
    try { $svc.WaitForStatus('Running', $Espera); Log "[$n] iniciado."; return $true }
    catch { $svc.Refresh(); Log "[$n] ERROR: no inicio en $TimeoutSeg s. Estado: $($svc.Status)"; return $false }
}

Log '==================== INICIO ===================='
Log ("Equipo: {0} | Cuenta: {1}" -f $env:COMPUTERNAME, [Security.Principal.WindowsIdentity]::GetCurrent().Name)

$Presentes = @()
$Omitidos = @()
foreach ($n in $Servicios) {
    if (Get-Service -Name $n -ErrorAction SilentlyContinue) { $Presentes += $n } else { $Omitidos += $n; Log "[$n] no existe (se omite)." }
}
if ($Presentes.Count -eq 0) { Log 'RESULTADO: ninguno de los servicios existe en este equipo.'; exit 2 }

Log '---------- Deteniendo ----------'
foreach ($n in $Presentes) { if (-not (Detener $n)) { $Errores++ } }
Start-Sleep -Seconds 3
Log '---------- Iniciando ----------'
foreach ($n in $Presentes) { if (-not (Iniciar $n)) { $Errores++ } }

Start-Sleep -Seconds 4
Log '---------- Verificacion ----------'
$Reiniciados = @()
$Fallaron = @()
foreach ($n in $Presentes) {
    $svc = New-Object System.ServiceProcess.ServiceController($n)
    if ($svc.Status -eq 'Running') { $Reiniciados += $n; Log "[$n] OK - en ejecucion" } else { $Fallaron += $n; Log "[$n] FALLO - $($svc.Status)" }
}

$txtRe = if ($Reiniciados.Count) { $Reiniciados -join ', ' } else { '(ninguno)' }
$txtOm = if ($Omitidos.Count) { $Omitidos -join ', ' } else { '(ninguno)' }
$txtFa = if ($Fallaron.Count) { $Fallaron -join ', ' } else { '(ninguno)' }
Log ''
Log ("RESUMEN | Reiniciados ({0}): {1}" -f $Reiniciados.Count, $txtRe)
Log ("        | Omitidos, no instalados ({0}): {1}" -f $Omitidos.Count, $txtOm)
Log ("        | Con falla ({0}): {1}" -f $Fallaron.Count, $txtFa)
Log "Log: $LogFile"

if ($Fallaron.Count -gt 0) { Log ("RESULTADO: {0} servicio(s) no quedaron en ejecucion: {1}." -f $Fallaron.Count, $txtFa); exit 1 }
if ($Errores -gt 0) { Log ("RESULTADO: servicios reiniciados con {0} aviso(s): {1}." -f $Errores, $txtRe); exit 0 }
Log ("RESULTADO: servicios reiniciados correctamente: {0}." -f $txtRe); exit 0
