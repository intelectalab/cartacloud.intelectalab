ALTER TABLE empresa ADD COLUMN mensualidad_cent BIGINT;
ALTER TABLE empresa ADD COLUMN firmada_en DATE;
ALTER TABLE empresa ADD CONSTRAINT ck_empresa_mensualidad CHECK (mensualidad_cent >= 0);

CREATE TABLE suscripcion_cambio (
  id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id        BIGINT NOT NULL REFERENCES empresa(id),
  plan             TEXT NOT NULL CHECK (plan IN ('mostrador','local','cadena')),
  estado           TEXT NOT NULL CHECK (estado IN ('prueba','activa','en_gracia','solo_lectura','suspendida','baja')),
  mensualidad_cent BIGINT CHECK (mensualidad_cent >= 0),
  motivo           TEXT NOT NULL,
  hecho_por        TEXT NOT NULL,
  creado_en        TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX ix_suscripcion_cambio ON suscripcion_cambio (tenant_id, creado_en);
ALTER TABLE suscripcion_cambio ENABLE ROW LEVEL SECURITY;
ALTER TABLE suscripcion_cambio FORCE ROW LEVEL SECURITY;
CREATE POLICY aislamiento_tenant ON suscripcion_cambio
  USING (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint)
  WITH CHECK (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint);

ALTER TABLE anomalia ADD COLUMN dia_operativo DATE;
ALTER TABLE anomalia ADD COLUMN descartada_en TIMESTAMPTZ;
ALTER TABLE anomalia ADD COLUMN vista_por BIGINT;
ALTER TABLE anomalia ADD CONSTRAINT fk_anomalia_vista_por FOREIGN KEY (tenant_id, vista_por) REFERENCES usuario (tenant_id, id);
ALTER TABLE anomalia ADD CONSTRAINT ux_anomalia_dia UNIQUE (tenant_id, local_id, dia_operativo, tipo);

CREATE TABLE resumen_dueno (
  id             BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id      BIGINT NOT NULL REFERENCES empresa(id),
  dia_operativo  DATE NOT NULL,
  cifras         JSONB NOT NULL,
  texto          TEXT NOT NULL,
  redactado_por  TEXT NOT NULL CHECK (redactado_por IN ('ia','plantilla')),
  creado_en      TIMESTAMPTZ NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, dia_operativo)
);
ALTER TABLE resumen_dueno ENABLE ROW LEVEL SECURITY;
ALTER TABLE resumen_dueno FORCE ROW LEVEL SECURITY;
CREATE POLICY aislamiento_tenant ON resumen_dueno
  USING (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint)
  WITH CHECK (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint);

ALTER TABLE feriado ADD COLUMN retirado_en TIMESTAMPTZ;
ALTER TABLE feriado ADD COLUMN retirado_motivo TEXT;
ALTER TABLE feriado ADD CONSTRAINT ck_feriado_retirado CHECK ((retirado_en IS NULL) = (retirado_motivo IS NULL));
ALTER TABLE feriado ENABLE ROW LEVEL SECURITY;
CREATE POLICY todos_leen ON feriado FOR SELECT USING (true);
CREATE POLICY equipo_agrega ON feriado FOR INSERT WITH CHECK (current_setting('app.equipo_interno', true) = 'si');
CREATE POLICY equipo_cambia ON feriado FOR UPDATE USING (current_setting('app.equipo_interno', true) = 'si');

INSERT INTO feriado (fecha, nombre) VALUES
  ('2026-10-08', 'Combate de Angamos'),
  ('2026-11-01', 'Día de Todos los Santos'),
  ('2026-12-08', 'Inmaculada Concepción'),
  ('2026-12-09', 'Batalla de Ayacucho'),
  ('2026-12-25', 'Navidad'),
  ('2027-01-01', 'Año Nuevo'),
  ('2027-03-25', 'Jueves Santo'),
  ('2027-03-26', 'Viernes Santo'),
  ('2027-05-01', 'Día del Trabajo'),
  ('2027-06-07', 'Batalla de Arica y Día de la Bandera'),
  ('2027-06-29', 'San Pedro y San Pablo'),
  ('2027-07-23', 'Día de la Fuerza Aérea del Perú'),
  ('2027-07-28', 'Fiestas Patrias'),
  ('2027-07-29', 'Fiestas Patrias'),
  ('2027-08-06', 'Batalla de Junín'),
  ('2027-08-30', 'Santa Rosa de Lima'),
  ('2027-10-08', 'Combate de Angamos'),
  ('2027-11-01', 'Día de Todos los Santos'),
  ('2027-12-08', 'Inmaculada Concepción'),
  ('2027-12-09', 'Batalla de Ayacucho'),
  ('2027-12-25', 'Navidad');

ALTER TABLE alerta_local ADD COLUMN ultimo_dia DATE;
ALTER TABLE alerta_local ADD COLUMN atendida_por TEXT;
CREATE UNIQUE INDEX ux_alerta_abierta ON alerta_local (local_id, tipo) WHERE atendida_en IS NULL;
ALTER TABLE alerta_local ENABLE ROW LEVEL SECURITY;
CREATE POLICY equipo ON alerta_local USING (current_setting('app.equipo_interno', true) = 'si');

ALTER TABLE nucleo.operador ADD COLUMN suspendido_motivo TEXT;

CREATE TABLE nucleo.operador_accion (
  id          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  operador_id BIGINT REFERENCES nucleo.operador (id),
  accion      TEXT NOT NULL,
  objeto      TEXT NOT NULL,
  detalle     JSONB,
  creado_en   TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX ix_comprobante_local_emitido ON comprobante (tenant_id, local_id, emitido_en);
