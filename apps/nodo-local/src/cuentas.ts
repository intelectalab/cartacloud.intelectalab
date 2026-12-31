import { randomUUID } from 'node:crypto';
import { huellaDe, type Almacen } from './almacen.ts';
import { ErrorDelNodo, invalido, type Codigo } from './errores.ts';
import type { Trabajos } from './trabajos.ts';
import type {
  Area,
  Comanda,
  Cuenta,
  EstadoDeComanda,
  Impresora,
  ItemDeComanda,
  Linea,
  Quien,
  Trabajo,
} from './tipos.ts';
import { Lector } from './validar.ts';

const PASOS: EstadoDeComanda[] = ['recibido', 'en_preparacion', 'listo', 'entregado'];
const CAUSAS = ['error_comanda', 'cliente_cambio', 'demora', 'calidad', 'otro'] as const;
const EQUIPOS_DE_COBRO = ['caja', 'mostrador'];
const MAXIMO_DE_LINEA = 1_000_000_000;
const MAXIMO_POR_COMBO = 1_000_000;
const COMPONENTES_POR_LINEA = 50;
const PERMISOS = {
  abrir_cuenta: 'mesa.abrir',
  agregar_linea: 'pedido.tomar',
  cambiar_linea: 'pedido.tomar',
  quitar_linea: 'pedido.tomar',
  descontar: 'pedido.tomar',
  enviar_tanda: 'comanda.enviar',
  anular_linea: 'pedido.tomar',
  unir_mesas: 'cuenta.unir',
  dividir: 'cuenta.dividir',
  transferir: 'cuenta.transferir',
  pedir_precuenta: 'pedido.tomar',
  tomar_para_cobro: 'venta.cobrar',
  soltar_cobro: 'venta.cobrar',
  cerrar_por_cobro: 'venta.cobrar',
  cerrar_sin_venta: 'pedido.tomar',
} as const;
type Tipo = keyof typeof PERMISOS;
const TIPOS = Object.keys(PERMISOS) as Tipo[];

interface Contexto {
  datos: Lector;
  ventaId: string;
  ocurridoEn: string;
  quien: Quien;
}
interface Hecho {
  cuenta: Cuenta;
  nueva?: Cuenta;
  comandas?: string[];
  trabajos?: string[];
}
export interface Resultado {
  cuenta: Cuenta;
  nueva?: Cuenta;
  comandas?: (Comanda & { trabajo: Trabajo | null })[];
}
interface Guardado {
  venta_id: string;
  nueva_venta_id?: string;
  comandas?: string[];
}

const conCuenta = (codigo: Codigo, cuenta: Cuenta) => new ErrorDelNodo(codigo, { cuenta });
const vigente = ({ cantidad_mil, cantidad_anulada_mil }: Linea): number =>
  cantidad_mil - cantidad_anulada_mil;

type ParteDeLinea = Omit<ItemDeComanda, 'id'>;

const conCantidadPosible = (linea: Linea): Linea => {
  const mayor = Math.max(1000, ...linea.componentes.map(({ cantidad_mil }) => cantidad_mil));
  if ((linea.cantidad_mil * mayor) / 1000 > MAXIMO_DE_LINEA) throw invalido('cantidad_mil');
  return linea;
};

function repartir(linea: Linea, cantidad: number): Map<number | null, ParteDeLinea[]> {
  const comunes = [
    ...linea.modificadores.map(({ nombre }) => nombre),
    ...(linea.nota.trim() === '' ? [] : [linea.nota]),
  ];
  const partes =
    linea.componentes.length === 0
      ? [{ texto: linea.nombre, cantidad_mil: 1000, area_preparacion_id: null, modificadores: [] }]
      : linea.componentes;
  return new Map(
    [
      ...Map.groupBy(
        partes,
        ({ area_preparacion_id }) => area_preparacion_id ?? linea.area_preparacion_id,
      ),
    ].map(([areaId, suyas]) => [
      areaId,
      suyas.map(({ texto, cantidad_mil, modificadores }) => ({
        linea_id: linea.id,
        cantidad_mil: Math.max(1, Math.round((cantidad * cantidad_mil) / 1000)),
        texto,
        modificadores: [...modificadores, ...comunes],
      })),
    ]),
  );
}

export class Cuentas {
  #almacen: Almacen;
  #trabajos: Trabajos;
  #acciones: Record<Tipo, (contexto: Contexto) => Hecho>;

  constructor(almacen: Almacen, trabajos: Trabajos) {
    this.#almacen = almacen;
    this.#trabajos = trabajos;
    this.#acciones = {
      abrir_cuenta: (contexto) => this.#abrir(contexto),
      agregar_linea: (contexto) => this.#agregar(contexto),
      cambiar_linea: (contexto) => this.#cambiar(contexto),
      quitar_linea: (contexto) => this.#quitar(contexto),
      descontar: (contexto) => this.#descontar(contexto),
      enviar_tanda: (contexto) => this.#enviar(contexto),
      anular_linea: (contexto) => this.#anular(contexto),
      unir_mesas: (contexto) => this.#unir(contexto),
      dividir: (contexto) => this.#dividir(contexto),
      transferir: (contexto) => this.#transferir(contexto),
      pedir_precuenta: (contexto) =>
        this.#guardar({ ...this.#abierta(contexto), por_cobrar_desde: contexto.ocurridoEn }),
      tomar_para_cobro: (contexto) => this.#tomar(contexto),
      soltar_cobro: (contexto) =>
        this.#guardar({ ...this.#enMiCaja(contexto), estado: 'abierta', en_cobro: null }),
      cerrar_por_cobro: (contexto) =>
        this.#guardar({
          ...this.#enMiCaja(contexto),
          estado: 'cobrada',
          en_cobro: null,
          cobrada_en: contexto.datos.hora('cobrada_en'),
        }),
      cerrar_sin_venta: (contexto) => this.#cerrarSinVenta(contexto),
    };
  }

  async operar(cuerpo: unknown, quien: Quien): Promise<Resultado> {
    const { guardado, trabajos } = this.aplicar(cuerpo, quien);
    await Promise.all(trabajos.map((id) => this.#trabajos.imprimir(id)));
    return this.#estadoActual(guardado);
  }

  aplicar(cuerpo: unknown, quien: Quien): { guardado: Guardado; trabajos: string[] } {
    const lector = new Lector(cuerpo);
    const uuid = lector.uuid('operacion_uuid');
    const tipo = lector.uno('tipo', TIPOS);
    const ventaId = lector.uuid('venta_id');
    const contexto: Contexto = {
      datos: lector.dentro('datos'),
      ventaId,
      ocurridoEn: lector.hora('ocurrido_en'),
      quien,
    };
    const huella = huellaDe(tipo, ventaId, lector.objeto('datos'), quien.usuario.id);
    return this.#almacen.enTransaccion(() => {
      const anterior = this.#almacen.operacion(uuid);
      if (anterior !== null) {
        if (anterior.huella !== huella) throw new ErrorDelNodo('operacion_reutilizada');
        const guardado = anterior.resultado as unknown as Guardado;
        const enCurso = (guardado.comandas ?? []).flatMap((id) => {
          const comanda = this.#almacen.comanda(id);
          const trabajo = comanda === null ? null : this.#almacen.conTrabajo(comanda).trabajo;
          return trabajo !== null &&
            (trabajo.estado === 'en_cola' || trabajo.estado === 'imprimiendo')
            ? [trabajo.trabajo_id]
            : [];
        });
        return { guardado, trabajos: enCurso };
      }
      if (!quien.usuario.capacidades.includes(PERMISOS[tipo]))
        throw new ErrorDelNodo('sin_capacidad');
      const { cuenta, nueva, comandas, trabajos = [] } = this.#acciones[tipo](contexto);
      const guardado: Guardado = {
        venta_id: cuenta.venta_id,
        ...(nueva ? { nueva_venta_id: nueva.venta_id } : {}),
        ...(comandas ? { comandas } : {}),
      };
      this.#almacen.guardarOperacion(uuid, huella, { ...guardado });
      return { guardado, trabajos };
    });
  }

  avanzarComanda(comandaId: string, cuerpo: unknown): Comanda & { trabajo: Trabajo | null } {
    const lector = new Lector(cuerpo);
    const estado = lector.uno('estado', ['en_preparacion', 'listo', 'entregado']);
    const hora = lector.hora('ocurrido_en');
    return this.#almacen.enTransaccion(() => {
      const comanda = this.#almacen.comanda(comandaId);
      if (comanda === null) throw new ErrorDelNodo('no_encontrado');
      if (comanda.estado === estado) return this.#almacen.conTrabajo(comanda);
      if (PASOS.indexOf(estado) < PASOS.indexOf(comanda.estado))
        throw new ErrorDelNodo('estado_anterior', { comanda });
      const avanzada: Comanda = { ...comanda, estado, [`${estado}_en`]: hora };
      this.#almacen.guardarComanda(avanzada);
      const completa = this.#almacen.conTrabajo(avanzada);
      if (estado === 'listo' && !comanda.es_anulacion)
        this.#almacen.avisar({ tipo: 'comanda_lista', comanda: completa });
      return completa;
    });
  }

  enCocina(areaId: number | null): (Comanda & { trabajo: Trabajo | null })[] {
    const conPantalla = new Set(
      this.#almacen
        .configuracion()
        .areas.filter(({ usa_pantalla }) => usa_pantalla)
        .map(({ id }) => id),
    );
    return this.#almacen
      .comandasEnCocina()
      .filter(({ area_preparacion_id }) =>
        areaId === null ? conPantalla.has(area_preparacion_id) : area_preparacion_id === areaId,
      )
      .map((comanda) => this.#almacen.conTrabajo(comanda));
  }

  #estadoActual({ venta_id, nueva_venta_id, comandas }: Guardado): Resultado {
    const leer = (id: string): Cuenta => {
      const cuenta = this.#almacen.cuenta(id);
      if (cuenta === null) throw new ErrorDelNodo('no_encontrado');
      return cuenta;
    };
    return {
      cuenta: leer(venta_id),
      ...(nueva_venta_id === undefined ? {} : { nueva: leer(nueva_venta_id) }),
      ...(comandas === undefined
        ? {}
        : {
            comandas: comandas.flatMap((id) => {
              const comanda = this.#almacen.comanda(id);
              return comanda === null ? [] : [this.#almacen.conTrabajo(comanda)];
            }),
          }),
    };
  }

  #guardar(cuenta: Cuenta): Hecho {
    return { cuenta: this.#almacen.guardarCuenta(cuenta) };
  }

  #existente(ventaId: string): Cuenta {
    const cuenta = this.#almacen.cuenta(ventaId);
    if (cuenta === null)
      throw new ErrorDelNodo(
        'no_encontrado',
        {},
        'Esa cuenta no está en el local. Actualiza la pantalla.',
      );
    if (cuenta.estado !== 'abierta' && cuenta.estado !== 'en_cobro')
      throw conCuenta('cuenta_cerrada', cuenta);
    return cuenta;
  }

  #abierta({ ventaId }: { ventaId: string }, version: number | null = null): Cuenta {
    const cuenta = this.#existente(ventaId);
    if (cuenta.estado === 'en_cobro') throw conCuenta('cuenta_en_cobro', cuenta);
    if (version !== null && version !== cuenta.version) throw conCuenta('cuenta_cambio', cuenta);
    return cuenta;
  }

  #enMiCaja({ ventaId, quien }: Contexto): Cuenta {
    const cuenta = this.#existente(ventaId);
    if (cuenta.en_cobro?.dispositivo_id !== quien.dispositivo.id)
      throw conCuenta(cuenta.en_cobro === null ? 'cuenta_cambio' : 'cuenta_en_cobro', cuenta);
    return cuenta;
  }

  #enMesa(mesaId: number): Cuenta | null {
    return (
      this.#almacen
        .cuentas()
        .find(({ mesa_id, mesas_unidas }) => mesa_id === mesaId || mesas_unidas.includes(mesaId)) ??
      null
    );
  }

  #mesa(datos: Lector): number {
    const id = datos.entero('mesa_id', 1);
    if (!this.#almacen.configuracion().mesas.some((mesa) => mesa.id === id))
      throw invalido('mesa_id');
    return id;
  }

  #textoDe({ mesa_id, numero_pedido }: Cuenta): string {
    const mesa = this.#almacen.configuracion().mesas.find(({ id }) => id === mesa_id);
    return mesa_id === null
      ? `Pedido ${String(numero_pedido)}`
      : `Mesa ${String(mesa?.numero ?? '')}`.trim();
  }

  #leerLineas({ datos, ocurridoEn, quien }: Contexto, minimo: number): Linea[] {
    return datos.lista(
      'lineas',
      (una): Linea =>
        conCantidadPosible({
          id: una.uuid('id'),
          producto_id: una.opcional('producto_id', (campo) => una.entero(campo, 1)),
          nombre: una.texto('nombre', 300),
          cantidad_mil: una.entero('cantidad_mil', 1, MAXIMO_DE_LINEA),
          precio_cent: una.entero('precio_cent'),
          modificadores: una.lista('modificadores', (otro) => ({
            modificador_id: otro.opcional('modificador_id', (campo) => otro.entero(campo, 1)),
            nombre: otro.texto('nombre'),
            precio_cent: otro.entero('precio_cent'),
          })),
          nota: una.opcional('nota', (campo) => una.texto(campo, 200, 0)) ?? '',
          afectacion_igv: una.texto('afectacion_igv', 2),
          aplica_icbper: una.si('aplica_icbper'),
          area_preparacion_id: una.opcional('area_preparacion_id', (campo) => una.entero(campo, 1)),
          componentes: una.lista(
            'componentes',
            (otro) => ({
              texto: otro.texto('texto'),
              cantidad_mil: otro.entero('cantidad_mil', 1, MAXIMO_POR_COMBO),
              area_preparacion_id: otro.opcional('area_preparacion_id', (campo) =>
                otro.entero(campo, 1),
              ),
              modificadores: otro.textos('modificadores', 50, 200),
            }),
            0,
            COMPONENTES_POR_LINEA,
          ),
          descuento: una.objeto('descuento'),
          datos: una.objeto('datos'),
          agregado_por: quien.usuario.id,
          agregado_en: ocurridoEn,
          tanda: null,
          envio: 'sin_enviar',
          enviado_cocina_en: null,
          cantidad_anulada_mil: 0,
        }),
      minimo,
    );
  }

  #sumarLineas(cuenta: Cuenta, nuevas: Linea[]): Hecho {
    const ids = new Set([...cuenta.lineas, ...nuevas].map(({ id }) => id));
    if (ids.size !== cuenta.lineas.length + nuevas.length) throw invalido('lineas.id');
    return this.#guardar({
      ...cuenta,
      lineas: [...cuenta.lineas, ...nuevas],
      por_cobrar_desde: null,
    });
  }

  #abrir(contexto: Contexto): Hecho {
    const { datos, ventaId, ocurridoEn, quien } = contexto;
    const canal = datos.uno('canal', ['salon', 'mostrador', 'para_llevar']);
    const dia = datos.dia('dia_operativo');
    const comensales = datos.opcional('comensales', (campo) => datos.entero(campo, 1, 1000));
    const mesaId = canal === 'salon' ? this.#mesa(datos) : null;
    const lineas = this.#leerLineas(contexto, 0);
    const ocupante = mesaId === null ? null : this.#enMesa(mesaId);
    if (ocupante !== null) {
      const cuenta = this.#abierta({ ventaId: ocupante.venta_id });
      return lineas.length === 0 ? { cuenta } : this.#sumarLineas(cuenta, lineas);
    }
    if (this.#almacen.cuenta(ventaId) !== null) throw invalido('venta_id');
    return this.#sumarLineas(
      {
        venta_id: ventaId,
        version: 0,
        estado: 'abierta',
        canal,
        mesa_id: mesaId,
        mesas_unidas: [],
        numero_pedido: mesaId === null ? this.#almacen.siguientePedido(dia) : null,
        dia_operativo: dia,
        comensales,
        abierta_en: ocurridoEn,
        mozo_id: quien.usuario.id,
        por_cobrar_desde: null,
        descuento: null,
        en_cobro: null,
        unida_a: null,
        cobrada_en: null,
        motivo_de_cierre: null,
        lineas: [],
        anulaciones: [],
      },
      lineas,
    );
  }

  #agregar(contexto: Contexto): Hecho {
    return this.#sumarLineas(this.#abierta(contexto), this.#leerLineas(contexto, 1));
  }

  #linea(cuenta: Cuenta, id: string): Linea {
    const linea = cuenta.lineas.find((una) => una.id === id);
    if (!linea) throw conCuenta('cuenta_cambio', cuenta);
    return linea;
  }

  #sinEnviar(cuenta: Cuenta, id: string): Linea {
    const linea = this.#linea(cuenta, id);
    if (linea.envio !== 'sin_enviar')
      throw conCuenta(linea.envio === 'enviada' ? 'linea_enviada' : 'linea_en_envio', cuenta);
    return linea;
  }

  #cambiar(contexto: Contexto): Hecho {
    const { datos } = contexto;
    const cuenta = this.#abierta(contexto, datos.entero('version', 1));
    const linea = this.#sinEnviar(cuenta, datos.uuid('linea_id'));
    const cambiada = conCantidadPosible({
      ...linea,
      cantidad_mil:
        datos.opcional('cantidad_mil', (campo) => datos.entero(campo, 1, MAXIMO_DE_LINEA)) ??
        linea.cantidad_mil,
      nota: datos.opcional('nota', (campo) => datos.texto(campo, 200, 0)) ?? linea.nota,
    });
    return this.#guardar({
      ...cuenta,
      lineas: cuenta.lineas.map((una) => (una.id === linea.id ? cambiada : una)),
      por_cobrar_desde: null,
    });
  }

  #quitar(contexto: Contexto): Hecho {
    const cuenta = this.#abierta(contexto);
    const linea = this.#sinEnviar(cuenta, contexto.datos.uuid('linea_id'));
    const lineas = cuenta.lineas.filter(({ id }) => id !== linea.id);
    return this.#guardar({
      ...cuenta,
      lineas,
      estado: lineas.length === 0 ? 'sin_venta' : 'abierta',
      por_cobrar_desde: null,
    });
  }

  #descontar(contexto: Contexto): Hecho {
    const { datos } = contexto;
    const cuenta = this.#abierta(contexto, datos.entero('version', 1));
    const descuento = datos.objeto('descuento');
    const lineaId = datos.opcional('linea_id', (campo) => datos.uuid(campo));
    if (lineaId === null) return this.#guardar({ ...cuenta, descuento, por_cobrar_desde: null });
    this.#linea(cuenta, lineaId);
    return this.#guardar({
      ...cuenta,
      lineas: cuenta.lineas.map((una) => (una.id === lineaId ? { ...una, descuento } : una)),
      por_cobrar_desde: null,
    });
  }

  #salidaDe(areaId: number): { area: Area | undefined; impresora: Impresora | undefined } {
    const { areas, impresoras } = this.#almacen.configuracion();
    const deComandas = impresoras.filter(({ uso }) => uso !== 'comprobante');
    return {
      area: areas.find(({ id }) => id === areaId),
      impresora:
        deComandas.find(({ area_preparacion_id }) => area_preparacion_id === areaId) ??
        deComandas.find(({ area_preparacion_id }) => area_preparacion_id === null),
    };
  }

  #crearComanda(
    cuenta: Cuenta,
    areaId: number,
    cambios: Pick<Comanda, 'tanda' | 'es_anadido' | 'es_anulacion' | 'enviada_en'>,
    partes: ParteDeLinea[],
  ): { comanda: Comanda; trabajo: string | null } {
    const { area, impresora } = this.#salidaDe(areaId);
    const enPantalla = area?.usa_pantalla === true;
    const { usuarios } = this.#almacen.configuracion();
    const comanda: Comanda = {
      comanda_id: randomUUID(),
      venta_id: cuenta.venta_id,
      area_preparacion_id: areaId,
      ...cambios,
      mesa_texto: this.#textoDe(cuenta),
      mozo_id: cuenta.mozo_id,
      mozo: usuarios.find(({ id }) => id === cuenta.mozo_id)?.nombre ?? 'Sin nombre',
      recibida_en: enPantalla ? cambios.enviada_en : null,
      estado: 'recibido',
      en_preparacion_en: null,
      listo_en: null,
      entregado_en: null,
      items: partes.map((parte) => ({ id: randomUUID(), ...parte })),
    };
    let trabajo: string | null = null;
    if (impresora) {
      const titulo = `${comanda.mesa_texto}, ${area?.nombre ?? 'Cocina'}`;
      trabajo = this.#trabajos.crear(randomUUID(), 'comanda', impresora, {}, comanda.comanda_id, {
        titulo,
        comanda_id: comanda.comanda_id,
        venta_id: cuenta.venta_id,
      }).trabajo_id;
    }
    this.#almacen.guardarComanda(comanda);
    return { comanda, trabajo };
  }

  #enviar(contexto: Contexto): Hecho {
    const cuenta = this.#abierta(contexto);
    const elegidas = contexto.datos.uuids('linea_ids').map((id) => this.#sinEnviar(cuenta, id));
    const porArea = new Map<number, ParteDeLinea[]>();
    for (const linea of elegidas) {
      for (const [areaId, partes] of repartir(linea, linea.cantidad_mil)) {
        if (areaId !== null) porArea.set(areaId, [...(porArea.get(areaId) ?? []), ...partes]);
      }
    }
    for (const areaId of porArea.keys()) {
      const { area, impresora } = this.#salidaDe(areaId);
      if (!impresora && area?.usa_pantalla !== true) {
        throw new ErrorDelNodo(
          'area_sin_salida',
          { cuenta, area_preparacion_id: areaId },
          `${area?.nombre ?? 'Un área'} no tiene impresora ni pantalla. Asígnale una en el panel.`,
        );
      }
    }
    const previas = this.#almacen
      .comandasDe(cuenta.venta_id)
      .filter(({ es_anulacion }) => !es_anulacion);
    const tanda = Math.max(0, ...cuenta.lineas.map((linea) => linea.tanda ?? 0)) + 1;
    const faltan = new Set<string>();
    const comandas: string[] = [];
    const trabajos: string[] = [];
    for (const [areaId, partes] of porArea) {
      const cabecera = {
        tanda,
        es_anadido: previas.length > 0,
        es_anulacion: false,
        enviada_en: contexto.ocurridoEn,
      };
      const { comanda, trabajo } = this.#crearComanda(cuenta, areaId, cabecera, partes);
      comandas.push(comanda.comanda_id);
      if (trabajo !== null) trabajos.push(trabajo);
      if (comanda.recibida_en === null) for (const { linea_id } of partes) faltan.add(linea_id);
    }
    const enviadas = new Set(elegidas.map(({ id }) => id));
    const hecho = this.#guardar({
      ...cuenta,
      lineas: cuenta.lineas.map((linea) => {
        if (!enviadas.has(linea.id)) return linea;
        return faltan.has(linea.id)
          ? { ...linea, tanda, envio: 'en_envio' }
          : { ...linea, tanda, envio: 'enviada', enviado_cocina_en: contexto.ocurridoEn };
      }),
    });
    return { ...hecho, comandas, trabajos };
  }

  #anular(contexto: Contexto): Hecho {
    const { datos, ocurridoEn, quien } = contexto;
    const cuenta = this.#abierta(contexto);
    const linea = this.#linea(cuenta, datos.uuid('linea_id'));
    if (linea.envio !== 'enviada')
      throw conCuenta(linea.envio === 'en_envio' ? 'linea_en_envio' : 'linea_sin_enviar', cuenta);
    const cantidad = datos.entero('cantidad_mil', 1, vigente(linea));
    const causa = datos.uno('causa', CAUSAS);
    const anulacion = {
      anulacion_id: datos.uuid('anulacion_id'),
      linea_id: linea.id,
      cantidad_mil: cantidad,
      causa,
      causa_texto:
        causa === 'otro'
          ? datos.texto('causa_texto')
          : datos.opcional('causa_texto', (campo) => datos.texto(campo)),
      ya_preparado: datos.si('ya_preparado'),
      autorizacion_id: datos.uuid('autorizacion_id'),
      autorizacion: datos.objeto('autorizacion'),
      usuario_id: quien.usuario.id,
      ocurrido_en: ocurridoEn,
    };
    if (cuenta.anulaciones.some(({ anulacion_id }) => anulacion_id === anulacion.anulacion_id))
      throw invalido('anulacion_id');
    const cambiada = this.#guardar({
      ...cuenta,
      lineas: cuenta.lineas.map((una) =>
        una.id === linea.id
          ? { ...una, cantidad_anulada_mil: una.cantidad_anulada_mil + cantidad }
          : una,
      ),
      anulaciones: [...cuenta.anulaciones, anulacion],
      por_cobrar_desde: null,
    });
    const cabecera = {
      tanda: linea.tanda ?? 1,
      es_anadido: false,
      es_anulacion: true,
      enviada_en: ocurridoEn,
    };
    const creadas = [...repartir(linea, cantidad)].flatMap(([areaId, partes]) =>
      areaId === null ? [] : [this.#crearComanda(cuenta, areaId, cabecera, partes)],
    );
    return {
      ...cambiada,
      comandas: creadas.map(({ comanda }) => comanda.comanda_id),
      trabajos: creadas.flatMap(({ trabajo }) => (trabajo === null ? [] : [trabajo])),
    };
  }

  #unir(contexto: Contexto): Hecho {
    const { datos, ventaId } = contexto;
    const principal = this.#abierta(contexto, datos.entero('version', 1));
    const otras = datos.lista(
      'cuentas',
      (una) => this.#abierta({ ventaId: una.uuid('venta_id') }, una.entero('version', 1)),
      1,
      50,
    );
    const ids = new Set([ventaId, ...otras.map(({ venta_id }) => venta_id)]);
    if (ids.size !== otras.length + 1 || otras.some(({ canal }) => canal !== principal.canal))
      throw conCuenta('union_invalida', principal);
    if ([principal, ...otras].some(({ descuento }) => descuento !== null))
      throw conCuenta('quitar_descuento', principal);
    const mesas = new Set(
      [principal, ...otras].flatMap(({ mesa_id, mesas_unidas }) =>
        mesa_id === null ? mesas_unidas : [mesa_id, ...mesas_unidas],
      ),
    );
    if (principal.mesa_id !== null) mesas.delete(principal.mesa_id);
    for (const otra of otras) {
      this.#guardar({ ...otra, estado: 'unida', unida_a: ventaId, lineas: [], anulaciones: [] });
      for (const comanda of this.#almacen.comandasDe(otra.venta_id))
        this.#almacen.guardarComanda({ ...comanda, venta_id: ventaId });
    }
    const suma = [principal, ...otras]
      .map(({ comensales }) => comensales ?? 0)
      .reduce((a, b) => a + b, 0);
    return this.#guardar({
      ...principal,
      comensales: suma === 0 ? null : suma,
      mesas_unidas: [...mesas],
      lineas: [principal, ...otras].flatMap(({ lineas }) => lineas),
      anulaciones: [principal, ...otras].flatMap(({ anulaciones }) => anulaciones),
      por_cobrar_desde: null,
    });
  }

  #dividir(contexto: Contexto): Hecho {
    const { datos } = contexto;
    const cuenta = this.#abierta(contexto, datos.entero('version', 1));
    const nuevaId = datos.uuid('nueva_venta_id');
    if (this.#almacen.cuenta(nuevaId) !== null) throw invalido('nueva_venta_id');
    const partes = new Map(
      datos
        .lista(
          'lineas',
          (una) => ({
            linea_id: una.uuid('linea_id'),
            cantidad_mil: una.entero('cantidad_mil', 1),
            nueva_linea_id: una.uuid('nueva_linea_id'),
            descuento_queda: una.objeto('descuento_queda'),
            descuento_sale: una.objeto('descuento_sale'),
          }),
          1,
        )
        .map((parte) => [parte.linea_id, parte]),
    );
    const quedan: Linea[] = [];
    const salen: Linea[] = [];
    for (const linea of cuenta.lineas) {
      const parte = partes.get(linea.id);
      partes.delete(linea.id);
      if (!parte) {
        quedan.push(linea);
        continue;
      }
      if (linea.envio === 'en_envio') throw conCuenta('linea_en_envio', cuenta);
      const queda = vigente(linea) - parte.cantidad_mil;
      if (queda < 0) throw invalido('lineas');
      if (queda === 0 && linea.cantidad_anulada_mil === 0) {
        salen.push(linea);
        continue;
      }
      if (cuenta.lineas.some(({ id }) => id === parte.nueva_linea_id))
        throw invalido('lineas.nueva_linea_id');
      quedan.push({
        ...linea,
        cantidad_mil: linea.cantidad_mil - parte.cantidad_mil,
        descuento: parte.descuento_queda,
      });
      salen.push({
        ...linea,
        id: parte.nueva_linea_id,
        cantidad_mil: parte.cantidad_mil,
        cantidad_anulada_mil: 0,
        descuento: parte.descuento_sale,
      });
    }
    if (partes.size > 0 || !quedan.some((linea) => vigente(linea) > 0)) throw invalido('lineas');
    const { cuenta: queda } = this.#guardar({
      ...cuenta,
      lineas: quedan,
      descuento: datos.objeto('descuento_queda'),
      por_cobrar_desde: null,
    });
    const { cuenta: nueva } = this.#guardar({
      ...cuenta,
      venta_id: nuevaId,
      version: 0,
      lineas: salen,
      anulaciones: [],
      mesas_unidas: [],
      descuento: datos.objeto('descuento_sale'),
      numero_pedido:
        cuenta.mesa_id === null ? this.#almacen.siguientePedido(cuenta.dia_operativo) : null,
      por_cobrar_desde: null,
    });
    return { cuenta: queda, nueva };
  }

  #transferir(contexto: Contexto): Hecho {
    const cuenta = this.#abierta(contexto);
    const mesaId = this.#mesa(contexto.datos);
    const ocupante = this.#enMesa(mesaId);
    if (ocupante !== null) throw conCuenta('mesa_ocupada', cuenta);
    if (cuenta.mesa_id === null) throw invalido('mesa_id');
    const movida = { ...cuenta, mesa_id: mesaId };
    for (const comanda of this.#almacen.comandasDe(cuenta.venta_id)) {
      if (comanda.estado !== 'entregado')
        this.#almacen.guardarComanda({ ...comanda, mesa_texto: this.#textoDe(movida) });
    }
    return this.#guardar(movida);
  }

  #tomar(contexto: Contexto): Hecho {
    const { datos, quien, ocurridoEn } = contexto;
    if (!EQUIPOS_DE_COBRO.includes(quien.dispositivo.modo))
      throw new ErrorDelNodo('equipo_no_puede');
    const cuenta = this.#existente(contexto.ventaId);
    const ajena =
      cuenta.en_cobro !== null && cuenta.en_cobro.dispositivo_id !== quien.dispositivo.id;
    if (ajena && !datos.si('forzar')) throw conCuenta('cuenta_en_cobro', cuenta);
    if (datos.entero('version', 1) !== cuenta.version) throw conCuenta('cuenta_cambio', cuenta);
    return this.#guardar({
      ...cuenta,
      estado: 'en_cobro',
      en_cobro: {
        dispositivo_id: quien.dispositivo.id,
        nombre: quien.dispositivo.nombre,
        desde: ocurridoEn,
      },
    });
  }

  #cerrarSinVenta(contexto: Contexto): Hecho {
    const cuenta = this.#abierta(contexto);
    if (cuenta.lineas.some((linea) => vigente(linea) > 0)) throw conCuenta('cuenta_cambio', cuenta);
    return this.#guardar({
      ...cuenta,
      estado: 'sin_venta',
      motivo_de_cierre: contexto.datos.texto('motivo'),
    });
  }
}
