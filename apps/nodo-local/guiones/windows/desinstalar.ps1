$ErrorActionPreference = 'Stop'
$servicio = 'CartaCloudNodo'
$datos = Join-Path $env:ProgramData 'CartaCloud\Nodo'

$yo = New-Object Security.Principal.WindowsPrincipal([Security.Principal.WindowsIdentity]::GetCurrent())
if (-not $yo.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    throw 'Abre Windows PowerShell como administrador y vuelve a intentarlo.'
}
if (Get-Service $servicio -ErrorAction SilentlyContinue) {
    Stop-Service $servicio
    sc.exe delete $servicio | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo quitar el servicio.' }
}
if (Get-NetFirewallRule -Name $servicio -ErrorAction SilentlyContinue) { Remove-NetFirewallRule -Name $servicio }
Write-Output "Listo. El programa ya no se enciende solo. Su información sigue en $datos."
Write-Output 'Retíralo también en el panel, en Configuración, Programa del local.'
