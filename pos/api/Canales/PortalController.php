<?php

namespace Pos\Api\Canales;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pos\Application\Canales\ErrorDeCanales;
use Pos\Application\Canales\Fila;
use Pos\Application\Canales\RecibirPedido;
use Pos\Application\Canales\Reservar;
use Pos\Domain\Canales\CanalPropio;
use Pos\Domain\Canales\EstadoDePedido;
use Pos\Domain\Reportes\CanalDeVenta;
use Pos\Infrastructure\Canales\CartaPublicada;
use Pos\Infrastructure\Canales\EnlacePublico;
use Pos\Infrastructure\Canales\PedidoEnLinea;
use Pos\Infrastructure\Canales\ZonaDeReparto;
use Pos\Infrastructure\Configuracion\Empresa;
use Pos\Infrastructure\Configuracion\Mesa;
use Pos\Infrastructure\Configuracion\Personalizacion;
use Pos\Infrastructure\Configuracion\TasasDeLaEmpresa;
use Pos\Infrastructure\Costeo\Calendario;
use Pos\Infrastructure\Permisos\Local;

final readonly class PortalController
{
    private const string TELEFONO = '/^\+?[0-9]{9,15}$/';

    public function __construct(private CartaPublicada $carta, private RecibirPedido $recibir) {}

    public function ver(Request $peticion): JsonResponse
    {
        $enlace = AbrirDireccion::enlace($peticion);
        $local = Local::query()->findOrFail($enlace->local_id);
        $empresa = Empresa::actual();
        $canales = self::canales($enlace, $local);

        return new JsonResponse([
            'tipo' => $enlace->tipo,
            'empresa' => $empresa->nombre_comercial ?? $empresa->razon_social,
            'marca' => (object) Personalizacion::de('marca', 'colores', 'vocabulario'),
            'portal' => (object) Personalizacion::de('portal'),
            'legales' => (object) Personalizacion::de('legales'),
            'local' => $local->only(['nombre', 'direccion']),
            'mesa' => $enlace->mesa_id === null ? null : Mesa::query()->findOrFail($enlace->mesa_id)->getAttribute('numero'),
            'canales' => array_column($canales, 'value'),
            'recibe_pedidos' => $canales !== [] && RecibirPedido::estaAbierto($local->id),
            'confirma_mozo' => (bool) $local->getAttribute('confirma_mozo'),
            'recargo_consumo_bp' => $local->recargo_consumo_bp,
            'recargo_texto' => $local->recargo_texto,
            'bolsa_cent' => TasasDeLaEmpresa::en(Calendario::hoy())['icbper_monto_cent'],
            'reservas' => $enlace->tipo === 'local' && $local->getAttribute('recibe_reservas') === true,
            'reserva_dias' => (int) $local->getAttribute('reserva_dias'),
            'fila' => $enlace->tipo === 'local' && $local->getAttribute('usa_fila') === true,
            'delivery_minimo_cent' => (int) $local->getAttribute('delivery_minimo_cent'),
            'zonas' => in_array(CanalPropio::Delivery, $canales, true)
                ? ZonaDeReparto::query()->where('local_id', $local->id)->where('activa', true)->orderBy('nombre')->get(['id', 'nombre', 'costo_cent']) : [],
        ]);
    }

    public function carta(Request $peticion): JsonResponse
    {
        $peticion->validate(['canal' => ['nullable', 'in:para_llevar,delivery']]);
        $enlace = AbrirDireccion::enlace($peticion);
        $canales = match (true) {
            $enlace->tipo === 'mesa' => CanalPropio::QrDeMesa->preciosQueUsa(),
            $enlace->tipo === 'autopedido' => CanalPropio::Kiosco->preciosQueUsa(),
            $peticion->filled('canal') => CanalPropio::from($peticion->string('canal')->value())->preciosQueUsa(),
            default => [CanalDeVenta::Salon->value],
        };
        $platos = $this->carta->platos($enlace->local_id, $canales);
        $alergenos = $this->carta->alergenos();
        $usadas = array_flip(array_column($platos, 'categoria_id'));

        return new JsonResponse([
            'categorias' => array_values(array_filter($this->carta->categorias(), fn (array $una): bool => isset($usadas[$una['id']]))),
            'platos' => array_values(array_map(fn (array $plato): array => [
                'id' => $plato['id'], 'categoria_id' => $plato['categoria_id'], 'variante_de_id' => $plato['variante_de_id'], 'nombre' => $plato['nombre'],
                'descripcion' => $plato['descripcion'], 'foto_url' => $plato['foto_url'], 'precio_cent' => $plato['precio_cent'],
                'alergenos' => $alergenos[$plato['id']] ?? null, 'grupos' => $plato['grupos'],
            ], $platos)),
        ]);
    }

    public function pedir(Request $peticion): JsonResponse
    {
        $enlace = AbrirDireccion::enlace($peticion);
        $datos = $peticion->validate([
            'canal' => ['required', 'in:qr_mesa,para_llevar,delivery,kiosco'],
            'lineas' => ['required', 'list', 'min:1', 'max:40'],
            'lineas.*.producto_id' => ['required', 'integer:strict', 'min:1'],
            'lineas.*.cantidad' => ['required', 'integer:strict', 'min:1', 'max:50'],
            'lineas.*.opciones' => ['sometimes', 'list', 'max:30'],
            'lineas.*.opciones.*' => ['integer:strict', 'min:1'],
            'lineas.*.nota' => ['nullable', 'string', 'max:140'],
            'nombre' => ['nullable', 'required_if:canal,para_llevar,delivery,kiosco', 'string', 'max:80'],
            'telefono' => ['nullable', 'required_if:canal,para_llevar,delivery', 'string', 'regex:'.self::TELEFONO],
            'zona_id' => ['nullable', 'required_if:canal,delivery', 'integer:strict'],
            'direccion' => ['nullable', 'required_if:canal,delivery', 'string', 'max:200'],
            'referencia' => ['nullable', 'string', 'max:200'],
            'nota' => ['nullable', 'string', 'max:200'],
            'para_llevar' => ['sometimes', 'boolean'],
            'bolsas' => ['sometimes', 'integer:strict', 'min:0', 'max:20'],
            'total_cent' => ['required', 'integer:strict', 'min:0'],
        ]);
        $canal = CanalPropio::from($datos['canal']);
        if (! in_array($canal, self::canalesDe($enlace), true)) {
            throw ErrorDeCanales::CanalApagado->problema();
        }
        $pedido = $this->recibir->recibir($enlace, $canal, $datos);

        return new JsonResponse(['codigo' => $pedido->codigo(), 'seguimiento' => $pedido->seguimiento, 'estado' => $pedido->estado->value], 201);
    }

    public function horarios(Request $peticion): JsonResponse
    {
        $local = self::local($peticion, 'recibe_reservas');
        $datos = $peticion->validate(['fecha' => ['required', 'date_format:Y-m-d'], 'personas' => ['required', 'regex:/^[1-9][0-9]?$/']]);

        return new JsonResponse(['ambientes' => Reservar::horarios($local, $datos['fecha'], (int) $datos['personas'])]);
    }

    public function reservar(Request $peticion): JsonResponse
    {
        $local = self::local($peticion, 'recibe_reservas');
        $reserva = Reservar::desdeLaWeb($local, $peticion->validate([
            'ambiente_id' => ['required', 'integer:strict'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'hora' => ['required', 'date_format:H:i'],
            'personas' => ['required', 'integer:strict', 'min:1', 'max:100'],
            'nombre' => ['required', 'string', 'max:80'],
            'telefono' => ['required', 'string', 'regex:'.self::TELEFONO],
            'nota' => ['nullable', 'string', 'max:200'],
        ]));

        return new JsonResponse(['seguimiento' => $reserva->getAttribute('seguimiento'), 'estado' => $reserva->estado], 201);
    }

    public function fila(Request $peticion): JsonResponse
    {
        $local = self::local($peticion, 'usa_fila');
        $peticion->validate(['personas' => ['required', 'regex:/^[1-9][0-9]?$/']]);

        return new JsonResponse(Fila::resumen($local->id, $peticion->integer('personas')));
    }

    public function unirse(Request $peticion): JsonResponse
    {
        $local = self::local($peticion, 'usa_fila');
        $grupo = Fila::unirse($local, $peticion->validate([
            'nombre' => ['required', 'string', 'max:80'],
            'telefono' => ['nullable', 'string', 'regex:'.self::TELEFONO],
            'personas' => ['required', 'integer:strict', 'min:1', 'max:100'],
        ]));

        return new JsonResponse(['seguimiento' => $grupo->seguimiento], 201);
    }

    public function listos(Request $peticion): JsonResponse
    {
        $enlace = AbrirDireccion::enlace($peticion);
        abort_unless($enlace->tipo === 'listos', 404);
        $codigos = fn (EstadoDePedido ...$estados): array => array_values(PedidoEnLinea::query()->where('local_id', $enlace->local_id)
            ->where('dia_operativo', Calendario::diaOperativo($enlace->local_id))->whereIn('canal', [CanalPropio::Kiosco, CanalPropio::ParaLlevar])
            ->whereIn('estado', $estados)->orderBy('estado_desde')->get()->map(fn (PedidoEnLinea $pedido): string => $pedido->codigo())->all());

        return new JsonResponse([
            'preparando' => $codigos(EstadoDePedido::Recibido, EstadoDePedido::EnCocina),
            'listos' => $codigos(EstadoDePedido::Listo),
        ]);
    }

    private static function local(Request $peticion, string $ajuste): Local
    {
        $enlace = AbrirDireccion::enlace($peticion);
        abort_unless($enlace->tipo === 'local', 404);
        $local = Local::query()->findOrFail($enlace->local_id);

        return $local->getAttribute($ajuste) === true ? $local : throw ErrorDeCanales::CanalApagado->problema();
    }

    /** @return list<CanalPropio> */
    private static function canalesDe(EnlacePublico $enlace): array
    {
        return match ($enlace->tipo) {
            'mesa' => [CanalPropio::QrDeMesa],
            'autopedido' => [CanalPropio::Kiosco],
            'local' => [CanalPropio::ParaLlevar, CanalPropio::Delivery],
            default => [],
        };
    }

    /** @return list<CanalPropio> */
    private static function canales(EnlacePublico $enlace, Local $local): array
    {
        return array_values(array_filter(self::canalesDe($enlace), fn (CanalPropio $canal): bool => $local->getAttribute($canal->ajuste()) === true));
    }
}
