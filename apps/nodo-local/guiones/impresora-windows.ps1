param(
  [ValidateSet('imprimir', 'estado', 'listar')][string]$Accion,
  [string]$Impresora = '',
  [string]$Archivo = ''
)
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8

if ($Accion -eq 'listar') {
  Get-CimInstance Win32_Printer | ForEach-Object { $_.Name }
  exit 0
}

$encontrada = Get-CimInstance Win32_Printer | Where-Object { $_.Name -eq $Impresora } | Select-Object -First 1
if ($null -eq $encontrada) { exit 2 }
if ($encontrada.WorkOffline) { exit 4 }
if ($Accion -eq 'estado') { exit 0 }

Add-Type -TypeDefinition @'
using System;
using System.Runtime.InteropServices;

public static class ColaDeWindows {
  [StructLayout(LayoutKind.Sequential, CharSet = CharSet.Unicode)]
  public class Documento {
    public string Nombre;
    public string Salida;
    public string Tipo;
  }

  [DllImport("winspool.drv", EntryPoint = "OpenPrinterW", CharSet = CharSet.Unicode, SetLastError = true)]
  static extern bool OpenPrinter(string nombre, out IntPtr impresora, IntPtr opciones);
  [DllImport("winspool.drv", SetLastError = true)]
  static extern bool ClosePrinter(IntPtr impresora);
  [DllImport("winspool.drv", EntryPoint = "StartDocPrinterW", CharSet = CharSet.Unicode, SetLastError = true)]
  static extern int StartDocPrinter(IntPtr impresora, int nivel, [In] Documento documento);
  [DllImport("winspool.drv", SetLastError = true)]
  static extern bool EndDocPrinter(IntPtr impresora);
  [DllImport("winspool.drv", SetLastError = true)]
  static extern bool WritePrinter(IntPtr impresora, byte[] bytes, int cantidad, out int escritos);

  public static int Enviar(string nombre, byte[] bytes) {
    IntPtr impresora;
    if (!OpenPrinter(nombre, out impresora, IntPtr.Zero)) return 2;
    try {
      var documento = new Documento { Nombre = "CartaCloud", Tipo = "RAW" };
      if (StartDocPrinter(impresora, 1, documento) == 0) return 2;
      int escritos;
      bool completo = WritePrinter(impresora, bytes, bytes.Length, out escritos) && escritos == bytes.Length;
      return EndDocPrinter(impresora) && completo ? 0 : 3;
    } finally {
      ClosePrinter(impresora);
    }
  }
}
'@
exit [ColaDeWindows]::Enviar($Impresora, [System.IO.File]::ReadAllBytes($Archivo))
