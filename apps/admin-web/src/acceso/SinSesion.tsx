import { useEffect } from 'react';
import { Navigate, useLocation } from 'react-router';
import { useToken } from './contexto';
import { Entrar } from './Entrar';
import { irAlSitio, recordarOrigen } from './sitio';

export function HaciaElSitio() {
  const { search } = useLocation();
  useEffect(() => {
    recordarOrigen(search);
    irAlSitio();
  }, [search]);
  return (
    <div className="abriendo" role="status">
      <span className="solo-lector">Abriendo CartaCloud</span>
    </div>
  );
}

export function Ingresar() {
  const { search } = useLocation();
  useEffect(() => {
    recordarOrigen(search);
  }, [search]);
  return useToken() === null ? <Entrar /> : <Navigate to="/" replace />;
}
