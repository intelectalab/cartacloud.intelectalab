export class ClaveDeOperacion {
  #huella: string | null = null;
  #clave = '';

  para(ruta: string, cuerpo: unknown): string {
    const huella = JSON.stringify([ruta, cuerpo]);
    if (huella !== this.#huella) {
      this.#huella = huella;
      this.#clave = crypto.randomUUID();
    }
    return this.#clave;
  }

  terminar(): void {
    this.#huella = null;
  }
}
