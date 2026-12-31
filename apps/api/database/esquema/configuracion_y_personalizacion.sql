ALTER TABLE empresa ADD COLUMN ayuda_encendida BOOLEAN NOT NULL DEFAULT true;

ALTER TABLE local
  ADD COLUMN factor_popularidad_bp INTEGER NOT NULL DEFAULT 7000,
  ADD COLUMN horas_sin_subir INTEGER NOT NULL DEFAULT 12,
  ADD COLUMN confirma_mozo BOOLEAN NOT NULL DEFAULT true,
  ADD CONSTRAINT ck_local_metas CHECK (
    meta_laboral_bp BETWEEN 0 AND 10000 AND meta_insumos_bp BETWEEN 0 AND 10000
    AND factor_popularidad_bp BETWEEN 1 AND 20000 AND horas_sin_subir BETWEEN 1 AND 72
  );

CREATE TABLE personalizacion (
  id        BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id BIGINT NOT NULL REFERENCES empresa(id),
  seccion   TEXT NOT NULL,
  valores   JSONB NOT NULL,
  CONSTRAINT ck_personalizacion_seccion CHECK (seccion IN ('marca','colores','portal','legales','mensajes','documentos','vocabulario')),
  UNIQUE (tenant_id, seccion),
  UNIQUE (tenant_id, id)
);
ALTER TABLE personalizacion ENABLE ROW LEVEL SECURITY;
ALTER TABLE personalizacion FORCE ROW LEVEL SECURITY;
CREATE POLICY aislamiento_tenant ON personalizacion
  USING (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint)
  WITH CHECK (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint);
