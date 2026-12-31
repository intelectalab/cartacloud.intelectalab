import { Bell, ChefHat, ReceiptText, Users } from 'lucide-react';
import { useState, type CSSProperties } from 'react';
import type { Borrador } from '../formulario/campos';
import { useMarca } from '../marca/contexto';
import { marcaDesde, textoDe } from '../marca/desde';
import type { Marca, Tema } from '../marca/marca';
import { menuEsOscuro, variablesDeMarca } from '../marca/variables';
import { conVocabulario } from '../marca/vocabulario';

const VISTAS = [
  { id: 'panel', nombre: 'Panel' },
  { id: 'correo', nombre: 'Correo' },
  { id: 'documento', nombre: 'Documento' },
] as const;

export type Vista = (typeof VISTAS)[number]['id'];

function Panel({ marca, tema }: { marca: Marca; tema: Tema }) {
  return (
    <div className="previa-panel">
      <div className="previa-menu">
        <img
          src={menuEsOscuro(marca, tema) ? marca.logoOscuro : marca.logoClaro}
          alt={marca.nombre}
        />
        <span className="activo">
          <ReceiptText size={14} aria-hidden /> Ventas
        </span>
        <span>
          <ChefHat size={14} aria-hidden /> Carta
        </span>
        <span>
          <Users size={14} aria-hidden /> Personal
        </span>
      </div>
      <div className="previa-contenido">
        <strong className="previa-titulo">Ventas</strong>
        <div className="previa-tarjeta">
          <span className="insignia insignia-acento">
            <Bell size={13} aria-hidden /> Aviso
          </span>
          <p>{conVocabulario('Busca una venta por {cliente} o por fecha.', marca.trato)}</p>
          <span className="previa-enlace">Ver detalle</span>
          <span className="previa-boton">Guardar</span>
        </div>
      </div>
    </div>
  );
}

function Correo({ marca, tema, borrador }: { marca: Marca; tema: Tema; borrador: Borrador }) {
  return (
    <div className="previa-hoja">
      <img src={tema === 'oscuro' ? marca.logoOscuro : marca.logoClaro} alt={marca.nombre} />
      <strong className="previa-titulo">Tu comprobante está listo</strong>
      <p>
        {textoDe(borrador, 'mensaje_comprobante') ??
          'Aquí irá el mensaje que escribas para acompañar el comprobante.'}
      </p>
      <span className="previa-boton">Descargar comprobante</span>
      <small>{textoDe(borrador, 'firma_correo') ?? marca.nombre}</small>
    </div>
  );
}

function Documento({ marca, tema, borrador }: { marca: Marca; tema: Tema; borrador: Borrador }) {
  return (
    <div className="previa-hoja previa-documento">
      <div>
        <img src={tema === 'oscuro' ? marca.logoOscuro : marca.logoClaro} alt={marca.nombre} />
        <strong>{`${textoDe(borrador, 'prefijo_cotizacion') ?? 'COT'}-0001`}</strong>
      </div>
      <strong className="previa-titulo">Cotización</strong>
      <i />
      <i />
      <i />
      <small>{textoDe(borrador, 'pie_documento') ?? 'Aquí irá el pie de tus documentos.'}</small>
    </div>
  );
}

export function VistaPrevia({ borrador, inicial }: { borrador: Borrador; inicial: Vista }) {
  const { marca: vigente } = useMarca();
  const [vista, setVista] = useState<Vista>(inicial);
  const [tema, setTema] = useState<Tema>('claro');
  const marca = marcaDesde(borrador, vigente);
  const partes = { marca, tema, borrador };
  return (
    <section className="previa" aria-label="Vista previa">
      <div className="previa-controles">
        <div className="segmentos" role="group" aria-label="Qué ver">
          {VISTAS.map(({ id, nombre }) => (
            <button
              key={id}
              type="button"
              aria-pressed={vista === id}
              onClick={() => {
                setVista(id);
              }}
            >
              {nombre}
            </button>
          ))}
        </div>
        <div className="segmentos" role="group" aria-label="Tema de la vista previa">
          {(['claro', 'oscuro'] as const).map((opcion) => (
            <button
              key={opcion}
              type="button"
              aria-pressed={tema === opcion}
              onClick={() => {
                setTema(opcion);
              }}
            >
              {opcion === 'claro' ? 'Claro' : 'Oscuro'}
            </button>
          ))}
        </div>
      </div>
      <div
        className="previa-marco"
        data-tema={tema}
        style={variablesDeMarca(marca, tema) as CSSProperties}
      >
        {vista === 'panel' && <Panel {...partes} />}
        {vista === 'correo' && <Correo {...partes} />}
        {vista === 'documento' && <Documento {...partes} />}
      </div>
    </section>
  );
}
