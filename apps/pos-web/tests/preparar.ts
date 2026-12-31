import 'fake-indexeddb/auto';
import { cleanup } from '@testing-library/react';
import { afterEach } from 'vitest';

HTMLDialogElement.prototype.showModal = function mostrar() {
  this.open = true;
};
HTMLDialogElement.prototype.close = function cerrar() {
  this.open = false;
};

afterEach(() => {
  cleanup();
});
