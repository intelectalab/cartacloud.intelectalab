ALTER TABLE serie_comprobante
  ADD COLUMN modifica_tipo TEXT,
  ADD COLUMN emisor TEXT NOT NULL DEFAULT 'equipo',
  ADD CONSTRAINT ck_serie_modifica CHECK (modifica_tipo IS NULL OR modifica_tipo IN ('01','03') AND tipo IN ('07','08')),
  ADD CONSTRAINT ck_serie_emisor CHECK (emisor IN ('equipo','panel'));
DROP INDEX ux_serie_activa_por_caja;
CREATE UNIQUE INDEX ux_serie_activa_por_caja ON serie_comprobante (tenant_id, caja_id, tipo, emisor, (coalesce(modifica_tipo, ''))) WHERE estado = 'activa';

DO $$
DECLARE cliente BIGINT;
BEGIN
  FOR cliente IN SELECT id FROM empresa ORDER BY id LOOP
    PERFORM set_config('app.tenant_id', cliente::text, true);
    INSERT INTO serie_comprobante (tenant_id, caja_id, tipo, serie, modifica_tipo)
    SELECT cliente, caja.caja_id, '07', letras.prefijo || lpad(caja.numero::text, 2, '0'), letras.modifica
    FROM (
      SELECT caja_id, row_number() OVER (ORDER BY caja_id) AS numero
      FROM serie_comprobante
      WHERE tenant_id = cliente AND estado = 'activa' AND tipo IN ('01','03')
      GROUP BY caja_id
    ) caja
    CROSS JOIN (VALUES ('FC', '01'), ('BC', '03')) AS letras (prefijo, modifica)
    WHERE NOT EXISTS (
      SELECT FROM serie_comprobante propia
      WHERE propia.tenant_id = cliente AND propia.caja_id = caja.caja_id AND propia.tipo = '07' AND propia.estado = 'activa'
    )
    ON CONFLICT DO NOTHING;
  END LOOP;
  PERFORM set_config('app.tenant_id', '', true);
END $$;

ALTER TABLE comprobante
  ALTER COLUMN dispositivo_id DROP NOT NULL,
  ADD COLUMN emitido_por BIGINT,
  ADD COLUMN motivo_codigo TEXT,
  ADD COLUMN reemplaza_a UUID,
  ADD COLUMN proximo_envio_en TIMESTAMPTZ,
  ADD COLUMN envio_detenido TEXT,
  ADD CONSTRAINT ck_comprobante_origen CHECK (dispositivo_id IS NOT NULL OR emitido_por IS NOT NULL),
  ADD CONSTRAINT comprobante_tenant_id_emitido_por_fkey FOREIGN KEY (tenant_id, emitido_por) REFERENCES usuario (tenant_id, id),
  ADD CONSTRAINT comprobante_tenant_id_reemplaza_a_fkey FOREIGN KEY (tenant_id, reemplaza_a) REFERENCES comprobante (tenant_id, id);
CREATE INDEX ix_comprobante_modifica ON comprobante (tenant_id, modifica_id) WHERE modifica_id IS NOT NULL;
CREATE INDEX ix_comprobante_por_enviar ON comprobante (tenant_id, emitido_en) WHERE estado IN ('emitido','enviado');

ALTER TABLE comprobante_detalle ADD COLUMN origen_orden INTEGER;

CREATE TABLE comprobante_archivo (
  id             BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id      BIGINT NOT NULL REFERENCES empresa(id),
  comprobante_id UUID,
  resumen_id     BIGINT,
  baja_id        BIGINT,
  clase          TEXT NOT NULL CHECK (clase IN ('xml','constancia')),
  nombre         TEXT NOT NULL,
  contenido      TEXT NOT NULL,
  creado_en      TIMESTAMPTZ NOT NULL DEFAULT now(),
  CONSTRAINT ck_archivo_de_uno CHECK (num_nonnulls(comprobante_id, resumen_id, baja_id) = 1),
  FOREIGN KEY (tenant_id, comprobante_id) REFERENCES comprobante (tenant_id, id),
  FOREIGN KEY (tenant_id, resumen_id) REFERENCES resumen_diario (tenant_id, id)
);
CREATE INDEX ix_archivo_comprobante ON comprobante_archivo (tenant_id, comprobante_id, clase, id) WHERE comprobante_id IS NOT NULL;
CREATE INDEX ix_archivo_resumen ON comprobante_archivo (tenant_id, resumen_id, clase, id) WHERE resumen_id IS NOT NULL;
CREATE INDEX ix_archivo_baja ON comprobante_archivo (tenant_id, baja_id, clase, id) WHERE baja_id IS NOT NULL;

ALTER TABLE resumen_diario
  ADD COLUMN generado_el DATE NOT NULL DEFAULT (now() AT TIME ZONE 'America/Lima')::date,
  ADD COLUMN intentos INTEGER NOT NULL DEFAULT 0,
  ADD COLUMN proximo_envio_en TIMESTAMPTZ,
  ADD COLUMN envio_detenido TEXT,
  ADD COLUMN codigo_sunat TEXT,
  ADD COLUMN mensaje TEXT,
  ADD CONSTRAINT ux_resumen_numero UNIQUE (tenant_id, generado_el, correlativo);
CREATE INDEX ix_resumen_item_comprobante ON resumen_diario_item (tenant_id, comprobante_id);

ALTER TABLE comunicacion_baja
  ADD COLUMN generada_el DATE,
  ADD COLUMN correlativo INTEGER,
  ADD COLUMN resumen_id BIGINT,
  ADD COLUMN intentos INTEGER NOT NULL DEFAULT 0,
  ADD COLUMN proximo_envio_en TIMESTAMPTZ,
  ADD COLUMN envio_detenido TEXT,
  ADD COLUMN codigo_sunat TEXT,
  ADD COLUMN mensaje TEXT,
  ADD CONSTRAINT comunicacion_baja_tenant_id_id_key UNIQUE (tenant_id, id),
  ADD CONSTRAINT ux_baja_numero UNIQUE (tenant_id, generada_el, correlativo),
  ADD CONSTRAINT ck_baja_numero CHECK ((generada_el IS NULL) = (correlativo IS NULL)),
  ADD CONSTRAINT comunicacion_baja_tenant_id_resumen_id_fkey FOREIGN KEY (tenant_id, resumen_id) REFERENCES resumen_diario (tenant_id, id);
CREATE UNIQUE INDEX ux_baja_vigente ON comunicacion_baja (tenant_id, comprobante_id) WHERE estado <> 'rechazada';
ALTER TABLE comprobante_archivo
  ADD CONSTRAINT comprobante_archivo_tenant_id_baja_id_fkey FOREIGN KEY (tenant_id, baja_id) REFERENCES comunicacion_baja (tenant_id, id);

CREATE TABLE credencial_sunat (
  id                  BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id           BIGINT NOT NULL REFERENCES empresa(id),
  certificado         TEXT,
  contrasena          TEXT,
  usuario_sol         TEXT NOT NULL,
  clave_sol           TEXT,
  titular             TEXT NOT NULL,
  vigente_desde       TIMESTAMPTZ NOT NULL,
  vigente_hasta       TIMESTAMPTZ NOT NULL,
  clave_comprobada_en TIMESTAMPTZ,
  clave_rechazada_en  TIMESTAMPTZ,
  guardada_por        BIGINT NOT NULL,
  guardada_en         TIMESTAMPTZ NOT NULL DEFAULT now(),
  retirada_en         TIMESTAMPTZ,
  retirada_por        BIGINT,
  CONSTRAINT ck_credencial_retirada CHECK (
    num_nulls(certificado, contrasena, clave_sol) = CASE WHEN retirada_en IS NULL THEN 0 ELSE 3 END
  ),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, guardada_por) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, retirada_por) REFERENCES usuario (tenant_id, id)
);
CREATE UNIQUE INDEX ux_credencial_vigente ON credencial_sunat (tenant_id) WHERE retirada_en IS NULL;

ALTER TABLE comprobante_archivo ENABLE ROW LEVEL SECURITY;
ALTER TABLE comprobante_archivo FORCE ROW LEVEL SECURITY;
CREATE POLICY aislamiento_tenant ON comprobante_archivo
  USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::bigint)
  WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::bigint);
ALTER TABLE credencial_sunat ENABLE ROW LEVEL SECURITY;
ALTER TABLE credencial_sunat FORCE ROW LEVEL SECURITY;
CREATE POLICY aislamiento_tenant ON credencial_sunat
  USING (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::bigint)
  WITH CHECK (tenant_id = NULLIF(current_setting('app.tenant_id', true), '')::bigint);
