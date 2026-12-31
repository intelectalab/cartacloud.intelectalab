using System;
using System.Diagnostics;
using System.IO;
using System.ServiceProcess;
using System.Text;
using System.Threading;

public class ProgramaDelLocal : ServiceBase
{
    const int EsperaAlReiniciarMs = 5000;
    const int EsperaAlDetenerMs = 15000;
    const long TamanoDelRegistro = 1048576;

    readonly string carpeta;
    readonly string datos;
    readonly object turno = new object();
    readonly ManualResetEvent detenido = new ManualResetEvent(false);
    Process programa;
    Thread vigilante;

    public ProgramaDelLocal(string carpeta, string datos)
    {
        this.carpeta = carpeta;
        this.datos = datos;
        ServiceName = "CartaCloudNodo";
        CanShutdown = true;
    }

    public static void Main(string[] argumentos)
    {
        Run(new ProgramaDelLocal(AppDomain.CurrentDomain.BaseDirectory, argumentos[0]));
    }

    protected override void OnStart(string[] argumentos) { Encender(); }
    protected override void OnStop() { Apagar(); }
    protected override void OnShutdown() { Apagar(); }

    public void Encender()
    {
        detenido.Reset();
        vigilante = new Thread(Vigilar);
        vigilante.IsBackground = true;
        vigilante.Start();
    }

    public void Apagar()
    {
        Process actual;
        lock (turno)
        {
            detenido.Set();
            actual = programa;
        }
        if (actual != null)
        {
            try
            {
                actual.StandardInput.Close();
                if (!actual.WaitForExit(EsperaAlDetenerMs)) actual.Kill();
            }
            catch (InvalidOperationException) { }
            catch (IOException) { }
        }
        if (vigilante != null) vigilante.Join(EsperaAlDetenerMs);
    }

    void Vigilar()
    {
        while (!detenido.WaitOne(0))
        {
            try
            {
                Process actual;
                lock (turno)
                {
                    if (detenido.WaitOne(0)) return;
                    actual = programa = Abrir();
                }
                actual.BeginOutputReadLine();
                actual.BeginErrorReadLine();
                actual.WaitForExit();
                if (!detenido.WaitOne(0)) Anotar("El programa se cerró. Se vuelve a encender.");
            }
            catch (Exception motivo)
            {
                Anotar(motivo.Message);
            }
            detenido.WaitOne(EsperaAlReiniciarMs);
        }
    }

    Process Abrir()
    {
        var inicio = new ProcessStartInfo(
            Path.Combine(carpeta, "node.exe"),
            "\"" + Path.Combine(carpeta, "src", "principal.ts") + "\" iniciar --con-servicio --datos \"" + datos + "\"");
        inicio.WorkingDirectory = carpeta;
        inicio.UseShellExecute = false;
        inicio.CreateNoWindow = true;
        inicio.RedirectStandardInput = true;
        inicio.RedirectStandardOutput = true;
        inicio.RedirectStandardError = true;
        inicio.StandardOutputEncoding = Encoding.UTF8;
        inicio.StandardErrorEncoding = Encoding.UTF8;
        var nuevo = new Process();
        nuevo.StartInfo = inicio;
        nuevo.OutputDataReceived += delegate(object quien, DataReceivedEventArgs linea) { Anotar(linea.Data); };
        nuevo.ErrorDataReceived += delegate(object quien, DataReceivedEventArgs linea) { Anotar(linea.Data); };
        nuevo.Start();
        return nuevo;
    }

    void Anotar(string linea)
    {
        if (string.IsNullOrEmpty(linea)) return;
        lock (detenido)
        {
            try
            {
                var registro = Path.Combine(datos, "registro.txt");
                if (File.Exists(registro) && new FileInfo(registro).Length > TamanoDelRegistro)
                {
                    File.Copy(registro, Path.Combine(datos, "registro-anterior.txt"), true);
                    File.WriteAllText(registro, "");
                }
                File.AppendAllText(registro, DateTime.UtcNow.ToString("o") + " " + linea + Environment.NewLine, Encoding.UTF8);
            }
            catch (IOException) { }
        }
    }
}
