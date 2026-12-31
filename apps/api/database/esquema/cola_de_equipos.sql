ALTER TABLE dispositivo
  ADD COLUMN cola_pendiente INTEGER,
  ADD COLUMN cola_informada_en TIMESTAMPTZ,
  ADD CONSTRAINT ck_dispositivo_cola CHECK (cola_pendiente >= 0 AND (cola_pendiente IS NULL) = (cola_informada_en IS NULL));
