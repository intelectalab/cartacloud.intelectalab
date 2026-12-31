const SITIO = (import.meta.env['VITE_SITIO_URL'] as string | undefined) ?? 'http://localhost:5193';
const PAGINA_DEL_RESTAURANTE =
  (import.meta.env['VITE_CARTA_URL'] as string | undefined) ?? 'http://localhost:5195';

const CLAVE = 'cartacloud.desde';
const CODIGO = /^[1-9][0-9]{0,17}-[0-9a-z]{16}$/;

export function recordarOrigen(consulta: string) {
  const codigo = new URLSearchParams(consulta).get('desde');
  if (codigo !== null && CODIGO.test(codigo)) localStorage.setItem(CLAVE, codigo);
}

export function paginaDeOrigen(): string {
  const codigo = localStorage.getItem(CLAVE);
  return codigo !== null && CODIGO.test(codigo) ? `${PAGINA_DEL_RESTAURANTE}/c/${codigo}` : SITIO;
}

export const irAlSitio = () => {
  window.location.replace(paginaDeOrigen());
};
