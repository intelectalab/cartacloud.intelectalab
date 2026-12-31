import { ArrowUp, Plus, X } from 'lucide-react';
import { useState } from 'react';
import { useEnvio } from '../api/contexto';
import { RUTAS } from '../api/rutas';
import { useAvisar } from '../componentes/Avisos';
import { Boton } from '../componentes/Boton';
import { Campo } from '../formulario/Campo';
import { aEntero } from '../formulario/campos';
import { PanelDeEnvio } from './PanelDeEnvio';
import { OPCIONES_DE_MOMENTO, type PlantillaCompleta } from './tipos';

const MAXIMO_DE_PUNTOS = 60;
const PESO_MAXIMO = 100;

interface PuntoEscrito {
  clave: string;
  id?: number;
  texto: string;
  obligatorio: boolean;
  exige_foto: boolean;
  peso: string;
}

const nuevo = (): PuntoEscrito => ({
  clave: crypto.randomUUID(),
  texto: '',
  obligatorio: true,
  exige_foto: false,
  peso: '1',
});

const NOMBRE = {
  clave: 'nombre',
  etiqueta: 'Nombre',
  tipo: 'texto',
  maximo: 120,
  obligatorio: true,
} as const;

const MOMENTO = {
  clave: 'momento',
  etiqueta: 'Para qué es',
  tipo: 'lista',
  opciones: OPCIONES_DE_MOMENTO,
  obligatorio: true,
  ayuda: 'Después de crearla no se cambia.',
} as const;

const fallaDe = ({ texto, peso }: PuntoEscrito): string | null => {
  if (texto.trim() === '') return 'Escribe qué se revisa.';
  const valor = aEntero(peso, 0);
  return valor === null || valor < 1 || valor > PESO_MAXIMO
    ? 'El peso va de 1 a 100, sin decimales.'
    : null;
};

export function FormularioDePlantilla({
  plantilla,
  alCerrar,
  alTerminar,
}: {
  plantilla?: PlantillaCompleta;
  alCerrar: () => void;
  alTerminar: () => void;
}) {
  const { enviar, enviando, problema } = useEnvio();
  const avisar = useAvisar();
  const [iniciales] = useState<PuntoEscrito[]>(
    () =>
      plantilla?.items.map(({ id, texto, obligatorio, exige_foto, peso }) => ({
        clave: String(id),
        id,
        texto,
        obligatorio,
        exige_foto,
        peso: String(peso),
      })) ?? [nuevo()],
  );
  const [nombre, setNombre] = useState(plantilla?.nombre ?? '');
  const [momento, setMomento] = useState('');
  const [puntos, setPuntos] = useState(iniciales);
  const [revisado, setRevisado] = useState(false);
  const cambio = nombre !== (plantilla?.nombre ?? '') || momento !== '' || puntos !== iniciales;

  const cambiar = (clave: string, datos: Partial<PuntoEscrito>) => {
    setPuntos(puntos.map((uno) => (uno.clave === clave ? { ...uno, ...datos } : uno)));
  };
  const subir = (lugar: number) => {
    const orden = [...puntos];
    orden.splice(lugar - 1, 2, ...orden.slice(lugar - 1, lugar + 1).reverse());
    setPuntos(orden);
  };
  const guardar = async () => {
    setRevisado(true);
    const incompleto =
      nombre.trim() === '' ||
      (plantilla === undefined && momento === '') ||
      puntos.some((uno) => fallaDe(uno) !== null);
    if (incompleto) return;
    const items = puntos.map(({ id, texto, obligatorio, exige_foto, peso }) => ({
      ...(id === undefined ? {} : { id }),
      texto: texto.trim(),
      obligatorio,
      exige_foto,
      peso: Number(peso),
    }));
    const hecho =
      plantilla === undefined
        ? await enviar('crear', RUTAS.listasDeControl.ruta, {
            nombre: nombre.trim(),
            momento,
            items,
          })
        : await enviar('modificar', `${RUTAS.listasDeControl.ruta}/${String(plantilla.id)}`, {
            nombre: nombre.trim(),
            items,
          });
    if (hecho === null) return;
    avisar('bien', 'La lista se guardó.');
    alTerminar();
  };
  const vacio = 'Completa este dato.';

  return (
    <PanelDeEnvio
      titulo={plantilla === undefined ? 'Nueva lista' : 'Editar lista'}
      enviando={enviando}
      problema={problema}
      motivo={cambio ? null : 'Todavía no cambiaste nada'}
      conCambios={cambio}
      alEnviar={() => {
        void guardar();
      }}
      alCerrar={alCerrar}
    >
      <Campo
        campo={NOMBRE}
        valor={nombre}
        error={revisado && nombre.trim() === '' ? vacio : problema?.campos['nombre']}
        alCambiar={(texto) => {
          setNombre(String(texto));
        }}
      />
      {plantilla === undefined && (
        <Campo
          campo={MOMENTO}
          valor={momento}
          error={revisado && momento === '' ? vacio : problema?.campos['momento']}
          alCambiar={(valor) => {
            setMomento(String(valor));
          }}
        />
      )}
      <div className="lineas-escritas">
        {puntos.map((punto, i) => {
          const lugar = String(i + 1);
          const falla = revisado ? fallaDe(punto) : null;
          return (
            <fieldset key={punto.clave} className="linea-escrita" aria-label={`Punto ${lugar}`}>
              <div className="linea-de-punto">
                <div className="entrada">
                  <input
                    type="text"
                    autoComplete="off"
                    maxLength={200}
                    placeholder="Qué se revisa"
                    aria-label={`Qué se revisa, punto ${lugar}`}
                    value={punto.texto}
                    onChange={(evento) => {
                      cambiar(punto.clave, { texto: evento.target.value });
                    }}
                  />
                </div>
                <Boton
                  icono={ArrowUp}
                  variante="tenue"
                  nombre={`Subir el punto ${lugar}`}
                  motivo={i === 0 ? 'Ya es el primero' : null}
                  onClick={() => {
                    subir(i);
                  }}
                />
                <Boton
                  icono={X}
                  variante="tenue"
                  nombre={`Quitar el punto ${lugar}`}
                  motivo={puntos.length === 1 ? 'Necesitas al menos uno' : null}
                  onClick={() => {
                    setPuntos(puntos.filter(({ clave }) => clave !== punto.clave));
                  }}
                />
              </div>
              <div className="opciones-de-punto">
                {(
                  [
                    ['obligatorio', 'Obligatorio'],
                    ['exige_foto', 'Pide foto'],
                  ] as const
                ).map(([clave, texto]) => (
                  <button
                    key={clave}
                    type="button"
                    role="switch"
                    className="interruptor"
                    aria-label={`${texto}, punto ${lugar}`}
                    aria-checked={punto[clave]}
                    onClick={() => {
                      cambiar(punto.clave, { [clave]: !punto[clave] });
                    }}
                  >
                    <i aria-hidden />
                    <span>{texto}</span>
                  </button>
                ))}
                <label className="peso-de-punto">
                  <span>Peso</span>
                  <div className="entrada">
                    <input
                      type="text"
                      inputMode="numeric"
                      autoComplete="off"
                      aria-label={`Peso, punto ${lugar}`}
                      value={punto.peso}
                      onChange={(evento) => {
                        cambiar(punto.clave, { peso: evento.target.value });
                      }}
                    />
                  </div>
                </label>
              </div>
              {falla !== null && (
                <p className="campo-error" role="alert">
                  {falla}
                </p>
              )}
            </fieldset>
          );
        })}
        <Boton
          icono={Plus}
          motivo={puntos.length >= MAXIMO_DE_PUNTOS ? 'Llegaste a 60 puntos' : null}
          onClick={() => {
            setPuntos([...puntos, nuevo()]);
          }}
        >
          Agregar punto
        </Boton>
      </div>
    </PanelDeEnvio>
  );
}
