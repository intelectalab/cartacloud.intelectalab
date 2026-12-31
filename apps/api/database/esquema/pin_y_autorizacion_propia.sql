ALTER TABLE rol
  ADD COLUMN pide_pin BOOLEAN NOT NULL DEFAULT true,
  ADD COLUMN autoriza_lo_propio BOOLEAN NOT NULL DEFAULT true;

ALTER TABLE usuario
  ADD COLUMN pide_pin BOOLEAN,
  ADD COLUMN autoriza_lo_propio BOOLEAN,
  ADD CONSTRAINT ck_usuario_pin CHECK (num_nulls(pin_hash, pin_sal, pin_iteraciones) IN (0, 3));
