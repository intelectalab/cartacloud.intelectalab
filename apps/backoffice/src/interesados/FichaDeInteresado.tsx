import { useConsulta } from '@panel/api/contexto';
import { Boton } from '@panel/componentes/Boton';
import { Detalle } from '@panel/componentes/Detalle';
import { SegunConsulta, Vacio } from '@panel/componentes/Estados';
import { Tarjeta } from '@panel/componentes/Tarjeta';
import { FormularioCorto } from '@panel/formulario/FormularioCorto';
import { fechaCorta } from '@panel/util/formato';
import { MessageCircle, MessageSquareText, PhoneCall } from 'lucide-react';
import { useState } from 'react';
import { useParams } from 'react-router';
import { Etapa } from './Etapa';
import {
  camposDeSeguimiento,
  MOTIVOS,
  nombreDeEtapa,
  nombreDeLocales,
  paraWhatsapp,
  type Ficha,
} from './interesado';

const SIN_DATO = 'No lo dijo';

function Contenido({ ficha, recargar }: { ficha: Ficha; recargar: () => void }) {
  const [abierto, setAbierto] = useState(false);
  const cerrar = () => {
    setAbierto(false);
  };
  const motivo = MOTIVOS.find(({ valor }) => valor === ficha.motivo_perdida)?.nombre;
  return (
    <>
      <Detalle
        titulo={ficha.nombre}
        acciones={
          <>
            <a className="boton boton-secundario" href={`tel:${ficha.telefono}`}>
              <PhoneCall size={17} aria-hidden />
              Llamar
            </a>
            <a
              className="boton boton-secundario"
              href={paraWhatsapp(ficha.telefono)}
              target="_blank"
              rel="noreferrer"
            >
              <MessageCircle size={17} aria-hidden />
              WhatsApp
            </a>
            <Boton
              variante="principal"
              onClick={() => {
                setAbierto(true);
              }}
            >
              Dar seguimiento
            </Boton>
          </>
        }
        datos={[
          { nombre: 'Etapa', valor: <Etapa estado={ficha.estado} /> },
          ...(motivo === undefined ? [] : [{ nombre: 'Por qué se perdió', valor: motivo }]),
          {
            nombre: 'Próximo contacto',
            valor:
              ficha.proximo_contacto === null ? 'Sin fecha' : fechaCorta(ficha.proximo_contacto),
          },
          { nombre: 'Teléfono', valor: ficha.telefono },
          { nombre: 'Correo', valor: ficha.correo ?? SIN_DATO },
          { nombre: 'Local', valor: ficha.local_nombre ?? SIN_DATO },
          { nombre: 'Tamaño', valor: nombreDeLocales(ficha.locales) ?? SIN_DATO },
          { nombre: 'Plan que le interesa', valor: ficha.plan_interes ?? SIN_DATO },
          { nombre: 'Llegó', valor: fechaCorta(ficha.creado_en) },
          { nombre: 'Página', valor: ficha.pagina_origen ?? SIN_DATO },
          {
            nombre: 'Acepta novedades',
            valor: ficha.consentimiento_marketing ? 'Sí' : 'No, solo sobre su demo',
          },
        ]}
      >
        {ficha.mensaje !== null && <blockquote className="mensaje">{ficha.mensaje}</blockquote>}
      </Detalle>
      <Tarjeta titulo="Seguimiento">
        {ficha.notas.length === 0 ? (
          <Vacio icono={MessageSquareText} titulo="Todavía no hay notas" />
        ) : (
          <ol className="notas">
            {ficha.notas.map(({ id, autor, texto, estado_nuevo, creado_en }) => (
              <li key={id}>
                {estado_nuevo !== null && <b>Pasó a {nombreDeEtapa(estado_nuevo)}</b>}
                {texto !== '' && <p>{texto}</p>}
                <small>
                  {autor}, {fechaCorta(creado_en)}
                </small>
              </li>
            ))}
          </ol>
        )}
      </Tarjeta>
      {abierto && (
        <FormularioCorto
          titulo="Dar seguimiento"
          campos={camposDeSeguimiento}
          inicial={{
            estado: ficha.estado,
            motivo_perdida: ficha.motivo_perdida,
            proximo_contacto: ficha.proximo_contacto,
          }}
          metodo="modificar"
          ruta={`/v1/prospectos/${String(ficha.id)}`}
          hecho="Seguimiento guardado"
          alCerrar={cerrar}
          alTerminar={() => {
            cerrar();
            recargar();
          }}
        />
      )}
    </>
  );
}

export function FichaDeInteresado() {
  const { id = '' } = useParams();
  const consulta = useConsulta<Ficha>('prospectos', {}, id);
  return (
    <SegunConsulta consulta={consulta} espera="Interesado">
      {(ficha) => (
        <Contenido
          ficha={ficha}
          recargar={consulta.tipo === 'lista' ? consulta.recargar : () => undefined}
        />
      )}
    </SegunConsulta>
  );
}
