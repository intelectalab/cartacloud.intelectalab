interface EventoConEspera extends Event {
  waitUntil: (promesa: Promise<unknown>) => void;
}
interface EventoDePedido extends EventoConEspera {
  readonly request: Request;
  respondWith: (respuesta: Promise<Response>) => void;
}
interface Trabajador extends EventTarget {
  readonly clients: { claim: () => Promise<void> };
  skipWaiting: () => Promise<void>;
}

const trabajador = globalThis as unknown as Trabajador;
const ALMACEN = 'pos-__VERSION__';
const ARCHIVOS = '__ARCHIVOS__'.split('|');

const guardado = async (pedido: Request | string): Promise<Response> =>
  (await caches.match(pedido, { cacheName: ALMACEN, ignoreVary: true })) ?? fetch(pedido);

trabajador.addEventListener('install', (evento) => {
  (evento as EventoConEspera).waitUntil(
    caches
      .open(ALMACEN)
      .then((almacen) =>
        almacen.addAll(ARCHIVOS.map((archivo) => new Request(archivo, { cache: 'reload' }))),
      ),
  );
});

trabajador.addEventListener('activate', (evento) => {
  const limpiar = async () => {
    const nombres = await caches.keys();
    await Promise.all(
      nombres
        .filter((nombre) => nombre.startsWith('pos-') && nombre !== ALMACEN)
        .map((nombre) => caches.delete(nombre)),
    );
    await trabajador.clients.claim();
  };
  (evento as EventoConEspera).waitUntil(limpiar());
});

trabajador.addEventListener('message', (evento) => {
  if ((evento as MessageEvent).data === 'actualizar') void trabajador.skipWaiting();
});

trabajador.addEventListener('fetch', (evento) => {
  const { request, respondWith } = evento as EventoDePedido;
  const { origin, pathname } = new URL(request.url);
  if (request.method !== 'GET' || origin !== location.origin || pathname.startsWith('/v1/')) return;
  respondWith.call(evento, guardado(request.mode === 'navigate' ? '/' : request));
});
