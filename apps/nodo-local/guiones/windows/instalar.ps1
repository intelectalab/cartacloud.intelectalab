param(
    [string]$Codigo,
    [string]$Nube = 'https://api.cartacloud.com',
    [string]$Node = (Join-Path $env:ProgramFiles 'nodejs\node.exe'),
    [switch]$SoloRevisar
)

$ErrorActionPreference = 'Stop'
$servicio = 'CartaCloudNodo'
$puerto = 9180
$origen = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$destino = Join-Path $env:ProgramFiles 'CartaCloud\Nodo'
$datos = Join-Path $env:ProgramData 'CartaCloud\Nodo'

function Test-Requisitos {
    if ($PSVersionTable.PSEdition -ne 'Desktop') { throw 'Abre este guion con Windows PowerShell, no con PowerShell 7.' }
    if (-not (Test-Path $Node)) { throw "No se encontró Node en $Node. Instala Node 24 o indica dónde está con -Node." }
    $version = & $Node '--version'
    if ([int]($version.TrimStart('v').Split('.')[0]) -lt 24) { throw "Se necesita Node 24 o más nuevo. Tienes $version." }
    $yo = New-Object Security.Principal.WindowsPrincipal([Security.Principal.WindowsIdentity]::GetCurrent())
    if (-not $SoloRevisar -and -not $yo.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
        throw 'Abre Windows PowerShell como administrador y vuelve a intentarlo.'
    }
}

function New-Servicio([string]$Archivo) {
    $codigoFuente = Get-Content -Raw -Encoding UTF8 (Join-Path $PSScriptRoot 'Servicio.cs')
    Add-Type -TypeDefinition $codigoFuente -ReferencedAssemblies 'System.ServiceProcess' -OutputAssembly $Archivo -OutputType WindowsApplication
}

function Invoke-Comando([string]$Programa, [string[]]$Argumentos, [string]$SiFalla) {
    & $Programa @Argumentos
    if ($LASTEXITCODE -ne 0) { throw $SiFalla }
}

Test-Requisitos

if ($SoloRevisar) {
    $prueba = Join-Path ([IO.Path]::GetTempPath()) ("nodo-{0}.exe" -f [guid]::NewGuid())
    try { New-Servicio $prueba } finally { if (Test-Path $prueba) { Remove-Item $prueba } }
    Write-Output "Todo listo para instalar. El programa iría en $destino y su información en $datos. No se cambió nada."
    return
}

$existente = Get-Service $servicio -ErrorAction SilentlyContinue
if ($existente) {
    Stop-Service $servicio
    $existente.WaitForStatus('Stopped', '00:00:40')
}

New-Item -ItemType Directory -Force $destino, $datos | Out-Null
foreach ($carpeta in 'src', 'guiones') {
    Copy-Item (Join-Path $origen $carpeta) $destino -Recurse -Force
}
Copy-Item (Join-Path $origen 'package.json') $destino -Force
Copy-Item $Node (Join-Path $destino 'node.exe') -Force
$ejecutable = Join-Path $destino 'CartaCloudNodo.exe'
if (Test-Path $ejecutable) { Remove-Item $ejecutable }
New-Servicio $ejecutable

Invoke-Comando 'icacls.exe' @($datos, '/inheritance:r', '/grant:r', '*S-1-5-18:(OI)(CI)F', '*S-1-5-32-544:(OI)(CI)F', '*S-1-5-19:(OI)(CI)M', '/Q') 'No se pudo proteger la carpeta de datos.'

if ($Codigo) {
    Invoke-Comando (Join-Path $destino 'node.exe') @((Join-Path $destino 'src\principal.ts'), 'registrar', $Codigo, '--nube', $Nube, '--datos', $datos) 'El local no quedó activado. Crea otro código en el panel y vuelve a intentarlo.'
}

if (-not $existente) {
    $ruta = '"{0}" "{1}"' -f $ejecutable, $datos
    $cuenta = New-Object Management.Automation.PSCredential('NT AUTHORITY\LocalService', (New-Object Security.SecureString))
    New-Service -Name $servicio -BinaryPathName $ruta -DisplayName 'CartaCloud, programa del local' -Description 'Imprime comandas y une a los mozos con la caja.' -StartupType Automatic -Credential $cuenta | Out-Null
    Invoke-Comando 'sc.exe' @('failure', $servicio, 'reset=', '86400', 'actions=', 'restart/5000/restart/5000/restart/60000') 'No se pudo configurar el reinicio automático.'
}
if (-not (Get-NetFirewallRule -Name $servicio -ErrorAction SilentlyContinue)) {
    New-NetFirewallRule -Name $servicio -DisplayName 'CartaCloud, programa del local' -Direction Inbound -Action Allow -Protocol TCP -LocalPort $puerto -Profile Private -RemoteAddress LocalSubnet | Out-Null
}
Start-Service $servicio
Write-Output 'Listo. El programa del local está encendido y se abrirá solo al prender la computadora.'
