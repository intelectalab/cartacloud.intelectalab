import { cleanup } from '@testing-library/react';
import { afterEach, vi } from 'vitest';

HTMLDialogElement.prototype.showModal = function mostrar() {
  this.open = true;
};
HTMLDialogElement.prototype.close = function cerrar() {
  this.open = false;
};
HTMLElement.prototype.showPopover = function mostrar() {
  this.style.display = 'block';
};
Element.prototype.scrollIntoView = () => undefined;
window.scrollTo = vi.fn();

afterEach(() => {
  cleanup();
  localStorage.clear();
  sessionStorage.clear();
});
