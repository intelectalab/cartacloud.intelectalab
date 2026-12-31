<?php

namespace Pos\Api\Comprobantes;

use Core\Api\CodigoDeError;
use Core\Api\Orden;
use Core\Api\Pagina;
use Core\Api\Problema;
use Core\Sunat\Documentos\Ruc;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Pos\Api\Rangos;
use Pos\Application\Comprobantes\AtenderComprobante;
use Pos\Application\Comprobantes\EmitirEnLinea;
use Pos\Application\Comprobantes\FichaDeComprobante;
use Pos\Application\Comprobantes\NuevaNota;
use Pos\Domain\Comprobantes\EstadoDelComprobante;
use Pos\Domain\Comprobantes\MotivoDeNota;
use Pos\Infrastructure\Comprobantes\Archivo;
use Pos\Infrastructure\Comprobantes\Comprobante;
use Pos\Infrastructure\Comprobantes\PorAtender;
use Pos\Infrastructure\Dispositivos\Serie;

final readonly class ComprobantesController
{
    public function __construct(private EmitirEnLinea $emision, private AtenderComprobante $atencion) {}

    public function listar(Request $peticion): JsonResponse
    {
        return Pagina::de($peticion, self::filtrados($peticion), new Orden('comprobantes', ['emitido_en' => 'desc']), FichaDeComprobante::de(...));
    }

    public function cifras(Request $peticion): JsonResponse
    {
        $porEstado = self::filtrados($peticion)->toBase()->groupBy('estado')->selectRaw('estado, count(*) as cuantos')->pluck('cuantos', 'estado');
        $cuentas = [];
        foreach (EstadoDelComprobante::cases() as $estado) {
            $cuentas[$estado->value] = (int) $porEstado->get($estado->value, 0);
        }

        return new JsonResponse(['total' => array_sum($cuentas), 'por_estado' => $cuentas]);
    }

    public function porAtender(Request $peticion): JsonResponse
    {
        $peticion->validate(['desde' => ['nullable', 'date_format:Y-m-d'], 'hasta' => ['nullable', 'date_format:Y-m-d']]);
        $consulta = PorAtender::deLocal($peticion->filled('local_id') ? $peticion->integer('local_id') : null, $peticion->string('desde')->value(), $peticion->string('hasta')->value());

        return Pagina::de($peticion, $consulta, new Orden('comprobantes-por-atender', ['emitido_en' => 'desc']), FichaDeComprobante::porAtender(...));
    }

    public function ver(string $comprobante): JsonResponse
    {
        return new JsonResponse(FichaDeComprobante::completa(Comprobante::query()->findOrFail($comprobante)));
    }

    public function xml(string $comprobante): JsonResponse
    {
        $encontrado = Comprobante::query()->findOrFail($comprobante);

        return self::archivo(Archivo::vigente(['comprobante_id' => $encontrado->id], Archivo::XML));
    }

    public function constancia(string $comprobante): JsonResponse
    {
        return self::archivo(FichaDeComprobante::constanciaDe(Comprobante::query()->findOrFail($comprobante)));
    }

    public function emitir(Request $peticion): JsonResponse
    {
        $datos = $peticion->validate([
            'local_id' => ['required', 'integer:strict'],
            'venta_id' => ['required', 'uuid'],
            'tipo' => ['required', 'string', 'in:01,03'],
            'cliente' => ['nullable', 'required_if:tipo,01', 'array'],
            'cliente.tipo_doc' => ['required_with:cliente', 'string', 'in:1,4,6,7'],
            'cliente.num_doc' => ['required_with:cliente', 'string', 'max:15', 'regex:/\A[A-Za-z0-9]+\z/'],
            'cliente.nombre' => ['required_with:cliente', 'string', 'max:200'],
            'cliente.direccion' => ['nullable', 'string', 'max:300'],
        ]);
        $cliente = $datos['cliente'] ?? null;
        if ($datos['tipo'] === Comprobante::FACTURA && ($cliente['tipo_doc'] ?? null) !== '6') {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['cliente.tipo_doc' => 'Una factura necesita el RUC del cliente.']);
        }
        if (($cliente['tipo_doc'] ?? null) === '6') {
            self::exigirRuc($cliente['num_doc'], 'cliente.num_doc');
        }

        return new JsonResponse(FichaDeComprobante::completa($this->emision->deVenta($datos['local_id'], $datos['venta_id'], $datos['tipo'], $cliente)), 201);
    }

    public function nota(Request $peticion, string $comprobante): JsonResponse
    {
        $datos = $peticion->validate([
            'motivo_codigo' => ['required', 'string', Rule::enum(MotivoDeNota::class)],
            'motivo' => ['required', 'string', 'max:100'],
            'lineas' => ['nullable', 'list', 'max:300'],
            'lineas.*.orden' => ['required', 'integer:strict', 'min:1', 'distinct'],
            'lineas.*.cantidad_mil' => ['required', 'integer:strict', 'min:1'],
        ]);
        $cantidades = array_column($datos['lineas'] ?? [], 'cantidad_mil', 'orden');
        if (MotivoDeNota::from($datos['motivo_codigo'])->esParcial() !== ($cantidades !== [])) {
            throw Problema::de(CodigoDeError::DatosInvalidos, ['lineas' => 'Elige qué platos se devuelven solo cuando la devolución es por plato.']);
        }

        return new JsonResponse(FichaDeComprobante::completa($this->emision->nota($comprobante, new NuevaNota($datos['motivo_codigo'], $datos['motivo'], $cantidades))), 201);
    }

    public function cambiarAFactura(Request $peticion, string $venta): JsonResponse
    {
        $datos = $peticion->validate([
            'comprobante_id' => ['nullable', 'uuid'],
            'ruc' => ['required', 'string', 'max:11'],
            'razon_social' => ['required', 'string', 'max:200'],
            'direccion' => ['nullable', 'string', 'max:300'],
        ]);
        self::exigirRuc($datos['ruc'], 'ruc');
        [$nota, $factura] = $this->emision->cambiarAFactura($venta, $datos['comprobante_id'] ?? null, [
            'ruc' => $datos['ruc'], 'razon_social' => $datos['razon_social'], 'direccion' => $datos['direccion'] ?? null,
        ]);

        return new JsonResponse(['nota_credito' => FichaDeComprobante::completa($nota), 'factura' => FichaDeComprobante::completa($factura)], 201);
    }

    public function darDeBaja(Request $peticion, string $comprobante): JsonResponse
    {
        $datos = $peticion->validate(['motivo' => ['required', 'string', 'min:3', 'max:100']]);

        return new JsonResponse(FichaDeComprobante::completa($this->atencion->pedirBaja($comprobante, $datos['motivo'])), 201);
    }

    public function reintentar(string $comprobante): JsonResponse
    {
        return new JsonResponse(FichaDeComprobante::completa($this->atencion->reintentar($comprobante)));
    }

    private static function archivo(?Archivo $archivo): JsonResponse
    {
        return $archivo === null
            ? throw Problema::de(CodigoDeError::NoEncontrado)
            : new JsonResponse(['nombre' => "$archivo->nombre.xml", 'contenido' => $archivo->contenido]);
    }

    private static function exigirRuc(string $ruc, string $campo): void
    {
        if (! Ruc::esValido($ruc)) {
            throw Problema::de(CodigoDeError::DatosInvalidos, [$campo => 'El RUC no es correcto. Revisa sus 11 cifras.']);
        }
    }

    /** @param  Builder<Comprobante>  $consulta */
    private static function buscar(Builder $consulta, string $texto): void
    {
        if ($texto === '') {
            return;
        }
        if (preg_match('/\A([A-Z][A-Z0-9]{3})(?:-0*(\d{1,8}))?\z/i', $texto, $partes) === 1) {
            $consulta->where('serie', strtoupper($partes[1]))->when(isset($partes[2]), fn (Builder $filas) => $filas->where('correlativo', (int) ($partes[2] ?? 0)));

            return;
        }
        $parecido = '%'.addcslashes($texto, '\\%_').'%';
        $consulta->where(fn (Builder $filas) => $filas->where('cliente_num_doc', $texto)->orWhere('cliente_nombre', 'ilike', $parecido));
    }

    /** @return Builder<Comprobante> */
    private static function filtrados(Request $peticion): Builder
    {
        $peticion->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'estado' => ['nullable', Rule::enum(EstadoDelComprobante::class)],
            'tipo' => ['nullable', 'in:01,03,07'],
            'caja_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'],
            'importe_desde' => ['nullable', 'regex:/^[0-9]{1,15}$/'],
            'importe_hasta' => ['nullable', 'regex:/^[0-9]{1,15}$/'],
            'q' => ['nullable', 'string', 'max:60'],
        ]);
        $consulta = Comprobante::emitidosEntre($peticion->string('desde')->value(), $peticion->string('hasta')->value())
            ->when($peticion->filled('caja_id'), fn (Builder $filas) => $filas->whereIn('serie_id', Serie::query()->select('id')->where('caja_id', $peticion->integer('caja_id'))));
        Rangos::iguales($peticion, $consulta, ['local_id', 'estado', 'tipo']);
        Rangos::deImporte($peticion, $consulta, 'importe_total_cent');
        self::buscar($consulta, trim($peticion->string('q')->value()));

        return $consulta;
    }
}
