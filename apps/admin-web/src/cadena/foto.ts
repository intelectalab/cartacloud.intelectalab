const PESO_MAXIMO = 300 * 1024;
const LADOS = [1600, 1200, 900, 640, 420];
const CALIDADES = [0.8, 0.6];
const ACEPTADAS = ['image/png', 'image/webp'];

const pesoDe = (imagen: string): number =>
  Math.ceil(((imagen.length - imagen.indexOf(',') - 1) * 3) / 4);

const leer = (archivo: Blob): Promise<string | null> =>
  new Promise((resolver) => {
    const lector = new FileReader();
    lector.onload = () => {
      resolver(typeof lector.result === 'string' ? lector.result : null);
    };
    lector.onerror = () => {
      resolver(null);
    };
    lector.readAsDataURL(archivo);
  });

function reducir(imagen: ImageBitmap): string | null {
  const lienzo = document.createElement('canvas');
  const pincel = lienzo.getContext('2d');
  if (pincel === null) return null;
  const mayor = Math.max(imagen.width, imagen.height);
  for (const lado of LADOS) {
    const escala = Math.min(1, lado / mayor);
    lienzo.width = Math.max(1, Math.round(imagen.width * escala));
    lienzo.height = Math.max(1, Math.round(imagen.height * escala));
    pincel.drawImage(imagen, 0, 0, lienzo.width, lienzo.height);
    for (const calidad of CALIDADES) {
      const lista = lienzo.toDataURL('image/webp', calidad);
      if (pesoDe(lista) <= PESO_MAXIMO) return lista;
    }
  }
  return null;
}

export async function prepararFoto(archivo: File): Promise<string | null> {
  if (ACEPTADAS.includes(archivo.type) && archivo.size <= PESO_MAXIMO) return leer(archivo);
  try {
    const imagen = await createImageBitmap(archivo);
    const lista = reducir(imagen);
    imagen.close();
    return lista;
  } catch {
    return null;
  }
}
