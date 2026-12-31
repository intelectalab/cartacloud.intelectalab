CREATE TABLE nucleo.ia_clave (
  id          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  proveedor   TEXT NOT NULL,
  clave       TEXT,
  creado_en   TIMESTAMPTZ NOT NULL DEFAULT now(),
  retirada_en TIMESTAMPTZ,
  CONSTRAINT ck_ia_clave_retirada CHECK ((clave IS NULL) = (retirada_en IS NOT NULL))
);
CREATE UNIQUE INDEX ux_ia_clave_vigente ON nucleo.ia_clave (proveedor) WHERE retirada_en IS NULL;

CREATE TABLE nucleo.ia_modelo (
  id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  proveedor       TEXT NOT NULL,
  modelo          TEXT NOT NULL,
  razonamiento    TEXT NOT NULL,
  precio_entrada  BIGINT NOT NULL CHECK (precio_entrada BETWEEN 1 AND 1000000000),
  precio_salida   BIGINT NOT NULL CHECK (precio_salida BETWEEN 1 AND 1000000000),
  soles_por_dolar INTEGER NOT NULL CHECK (soles_por_dolar BETWEEN 10000 AND 100000),
  verificado_en   DATE NOT NULL,
  fuente          TEXT NOT NULL,
  creado_en       TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE nucleo.ia_tope_plan (
  id        BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  plan      TEXT NOT NULL CHECK (plan IN ('mostrador','local','cadena')),
  tope_mc   BIGINT NOT NULL CHECK (tope_mc >= 0),
  creado_en TIMESTAMPTZ NOT NULL DEFAULT now()
);

INSERT INTO nucleo.ia_modelo (proveedor, modelo, razonamiento, precio_entrada, precio_salida, soles_por_dolar, verificado_en, fuente) VALUES
  ('openai', 'gpt-6-luna', 'none', 100000, 500000, 36000, '2026-12-31', 'https://developers.openai.com/api/docs/pricing');

INSERT INTO nucleo.ia_tope_plan (plan, tope_mc) VALUES ('mostrador', 100000), ('local', 300000), ('cadena', 1000000);
