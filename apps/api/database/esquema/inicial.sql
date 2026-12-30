CREATE EXTENSION IF NOT EXISTS pgcrypto;

CREATE TABLE tasa_impuesto (
  id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  regimen         TEXT    NOT NULL CHECK (regimen IN ('general','restaurante_mype','icbper')),
  vigente_desde   DATE    NOT NULL,
  vigente_hasta   DATE,
  tasa_bp         INTEGER,
  monto_unidad_cent BIGINT,
  fuente          TEXT    NOT NULL,
  confirmado_por_contador BOOLEAN NOT NULL DEFAULT false,
  UNIQUE (regimen, vigente_desde),
  CHECK ((regimen = 'icbper') = (monto_unidad_cent IS NOT NULL)),
  CHECK ((regimen = 'icbper') = (tasa_bp IS NULL))
);

CREATE TABLE capacidad (
  codigo       TEXT PRIMARY KEY,
  grupo        TEXT NOT NULL,
  descripcion  TEXT NOT NULL,
  sensible     BOOLEAN NOT NULL DEFAULT false
);

CREATE TABLE alergeno (
  id      BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  codigo  TEXT NOT NULL UNIQUE,
  nombre  TEXT NOT NULL
);

CREATE TABLE feriado (
  fecha   DATE PRIMARY KEY,
  nombre  TEXT NOT NULL
);

CREATE TABLE empresa (
  id                BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  core_tenant_id    BIGINT NOT NULL UNIQUE,
  ruc               CHAR(11) NOT NULL UNIQUE,
  razon_social      TEXT NOT NULL,
  nombre_comercial  TEXT,
  plan              TEXT NOT NULL CHECK (plan IN ('mostrador','local','cadena')),
  estado_suscripcion TEXT NOT NULL DEFAULT 'activa'
                    CHECK (estado_suscripcion IN ('prueba','activa','en_gracia','solo_lectura','suspendida','baja')),
  zona_horaria      TEXT NOT NULL DEFAULT 'America/Lima',
  creado_en         TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE empresa_regimen (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id     BIGINT NOT NULL REFERENCES empresa(id),
  regimen       TEXT   NOT NULL CHECK (regimen IN ('general','restaurante_mype')),
  vigente_desde DATE   NOT NULL,
  registrado_por BIGINT,
  UNIQUE (tenant_id, vigente_desde)
);

CREATE TABLE local (
  id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id        BIGINT NOT NULL REFERENCES empresa(id),
  nombre           TEXT NOT NULL,
  tipo             TEXT NOT NULL DEFAULT 'restaurante' CHECK (tipo IN ('restaurante','mostrador','cocina_central')),
  direccion        TEXT NOT NULL,
  ubigeo           CHAR(6),
  codigo_sunat     CHAR(4) NOT NULL DEFAULT '0000',
  hora_corte       TIME NOT NULL DEFAULT '05:00',
  recargo_consumo_bp INTEGER NOT NULL DEFAULT 0 CHECK (recargo_consumo_bp BETWEEN 0 AND 1300),
  recargo_texto    TEXT,
  modo_mostrador   BOOLEAN NOT NULL DEFAULT false,
  meta_laboral_bp  INTEGER,
  meta_insumos_bp  INTEGER,
  clonado_de_local_id BIGINT,
  activo           BOOLEAN NOT NULL DEFAULT true,
  creado_en        TIMESTAMPTZ NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, clonado_de_local_id) REFERENCES local (tenant_id, id)
);
CREATE INDEX ix_local_tenant ON local (tenant_id);

CREATE TABLE ambiente (
  id         BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id  BIGINT NOT NULL REFERENCES empresa(id),
  local_id   BIGINT NOT NULL,
  nombre     TEXT NOT NULL,
  orden      INTEGER NOT NULL DEFAULT 0,
  activo     BOOLEAN NOT NULL DEFAULT true,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id)
);
CREATE INDEX ix_ambiente_local ON ambiente (tenant_id, local_id);

CREATE TABLE mesa (
  id          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id   BIGINT NOT NULL REFERENCES empresa(id),
  ambiente_id BIGINT NOT NULL,
  numero      INTEGER NOT NULL,
  capacidad   INTEGER NOT NULL DEFAULT 4,
  forma       TEXT NOT NULL DEFAULT 'cuadrada' CHECK (forma IN ('cuadrada','redonda','rectangular')),
  pos_x       INTEGER NOT NULL DEFAULT 0,
  pos_y       INTEGER NOT NULL DEFAULT 0,
  activa      BOOLEAN NOT NULL DEFAULT true,
  UNIQUE (tenant_id, ambiente_id, numero),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, ambiente_id) REFERENCES ambiente (tenant_id, id)
);

CREATE TABLE caja (
  id         BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id  BIGINT NOT NULL REFERENCES empresa(id),
  local_id   BIGINT NOT NULL,
  nombre     TEXT NOT NULL,
  activa     BOOLEAN NOT NULL DEFAULT true,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id)
);
CREATE INDEX ix_caja_local ON caja (tenant_id, local_id);

CREATE TABLE dispositivo (
  id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  local_id        BIGINT NOT NULL,
  modo            TEXT NOT NULL CHECK (modo IN ('caja','mozo','cocina','mostrador','kiosco')),
  caja_id         BIGINT,
  nombre          TEXT NOT NULL,
  token_hash      TEXT NOT NULL,
  ultimo_contacto TIMESTAMPTZ,
  desfase_ms      INTEGER,
  version_app     TEXT,
  registrado_por  BIGINT,
  registrado_en   TIMESTAMPTZ NOT NULL DEFAULT now(),
  revocado_en     TIMESTAMPTZ,
  revocado_motivo TEXT,
  CHECK ((modo IN ('caja','mostrador')) = (caja_id IS NOT NULL)),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, caja_id) REFERENCES caja (tenant_id, id)
);

CREATE UNIQUE INDEX ux_dispositivo_caja_activo ON dispositivo (tenant_id, caja_id) WHERE revocado_en IS NULL AND caja_id IS NOT NULL;
CREATE INDEX ix_dispositivo_local ON dispositivo (tenant_id, local_id);

CREATE TABLE serie_comprobante (
  id                BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id         BIGINT NOT NULL REFERENCES empresa(id),
  caja_id           BIGINT NOT NULL,
  tipo              TEXT NOT NULL CHECK (tipo IN ('01','03','07','08')),
  serie             CHAR(4) NOT NULL,
  ultimo_correlativo_recibido BIGINT NOT NULL DEFAULT 0,
  estado            TEXT NOT NULL DEFAULT 'activa' CHECK (estado IN ('activa','congelada')),
  congelada_en      TIMESTAMPTZ,
  congelada_motivo  TEXT,
  creado_en         TIMESTAMPTZ NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, tipo, serie),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, caja_id) REFERENCES caja (tenant_id, id)
);
CREATE UNIQUE INDEX ux_serie_activa_por_caja ON serie_comprobante (tenant_id, caja_id, tipo) WHERE estado = 'activa';

CREATE TABLE traspaso_caja (
  id                  UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id           BIGINT NOT NULL REFERENCES empresa(id),
  caja_id             BIGINT NOT NULL,
  dispositivo_saliente UUID,
  dispositivo_entrante UUID NOT NULL,
  clase               TEXT NOT NULL CHECK (clase IN ('ordenado','forzado')),
  motivo              TEXT,
  autorizado_por      BIGINT,
  creado_en           TIMESTAMPTZ NOT NULL DEFAULT now(),
  CHECK (clase = 'ordenado' OR motivo IS NOT NULL),
  FOREIGN KEY (tenant_id, caja_id) REFERENCES caja (tenant_id, id),
  FOREIGN KEY (tenant_id, dispositivo_saliente) REFERENCES dispositivo (tenant_id, id),
  FOREIGN KEY (tenant_id, dispositivo_entrante) REFERENCES dispositivo (tenant_id, id)
);

CREATE TABLE serie_hueco (
  id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id        BIGINT NOT NULL REFERENCES empresa(id),
  serie_id         BIGINT NOT NULL,
  desde_correlativo BIGINT NOT NULL,
  hasta_correlativo BIGINT,
  causa            TEXT NOT NULL,
  creado_en        TIMESTAMPTZ NOT NULL DEFAULT now(),
  FOREIGN KEY (tenant_id, serie_id) REFERENCES serie_comprobante (tenant_id, id)
);

CREATE TABLE nodo_local (
  id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  local_id        BIGINT NOT NULL,
  token_hash      TEXT NOT NULL,
  version         TEXT,
  ip_local        INET,
  ultimo_contacto TIMESTAMPTZ,
  revocado_en     TIMESTAMPTZ,
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id)
);
CREATE UNIQUE INDEX ux_nodo_local_activo ON nodo_local (tenant_id, local_id) WHERE revocado_en IS NULL;

CREATE TABLE area_preparacion (
  id                 BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id          BIGINT NOT NULL REFERENCES empresa(id),
  local_id           BIGINT NOT NULL,
  nombre             TEXT NOT NULL,
  umbral_alerta_seg  INTEGER NOT NULL DEFAULT 600,
  umbral_critico_seg INTEGER NOT NULL DEFAULT 1200,
  usa_pantalla       BOOLEAN NOT NULL DEFAULT false,
  activa             BOOLEAN NOT NULL DEFAULT true,
  CHECK (umbral_critico_seg > umbral_alerta_seg),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id)
);
CREATE INDEX ix_area_local ON area_preparacion (tenant_id, local_id);

CREATE TABLE impresora (
  id                  BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id           BIGINT NOT NULL REFERENCES empresa(id),
  local_id            BIGINT NOT NULL,
  nombre              TEXT NOT NULL,
  ip                  INET NOT NULL,
  puerto              INTEGER NOT NULL DEFAULT 9100,
  ancho_mm            INTEGER NOT NULL DEFAULT 80 CHECK (ancho_mm IN (58,80)),
  area_preparacion_id BIGINT,
  uso                 TEXT NOT NULL CHECK (uso IN ('comanda','comprobante','ambos')),
  abre_cajon          BOOLEAN NOT NULL DEFAULT false,
  activa              BOOLEAN NOT NULL DEFAULT true,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, area_preparacion_id) REFERENCES area_preparacion (tenant_id, id)
);
CREATE INDEX ix_impresora_local ON impresora (tenant_id, local_id);

CREATE TABLE almacen (
  id         BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id  BIGINT NOT NULL REFERENCES empresa(id),
  local_id   BIGINT NOT NULL,
  nombre     TEXT NOT NULL DEFAULT 'Almacén',
  UNIQUE (tenant_id, local_id),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id)
);

CREATE TABLE usuario (
  id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id        BIGINT NOT NULL REFERENCES empresa(id),
  core_usuario_id  BIGINT,
  nombre           TEXT NOT NULL,
  documento        TEXT,
  telefono         TEXT,
  usuario_pos      TEXT NOT NULL,
  pin_hash         TEXT,
  pin_sal          TEXT,
  pin_iteraciones  INTEGER,
  puesto           TEXT,
  costo_hora_cent  BIGINT,
  activo           BOOLEAN NOT NULL DEFAULT true,
  desactivado_en   TIMESTAMPTZ,
  UNIQUE (tenant_id, usuario_pos),
  UNIQUE (tenant_id, id)
);

CREATE TABLE rol (
  id                    BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id             BIGINT NOT NULL REFERENCES empresa(id),
  nombre                TEXT NOT NULL,
  de_fabrica            BOOLEAN NOT NULL DEFAULT false,
  tope_descuento_bp     INTEGER NOT NULL DEFAULT 0,
  tope_cortesia_cent    BIGINT  NOT NULL DEFAULT 0,
  tope_faltante_cent    BIGINT  NOT NULL DEFAULT 0,
  UNIQUE (tenant_id, nombre),
  UNIQUE (tenant_id, id)
);

CREATE TABLE rol_capacidad (
  tenant_id  BIGINT NOT NULL REFERENCES empresa(id),
  rol_id     BIGINT NOT NULL,
  capacidad  TEXT   NOT NULL REFERENCES capacidad(codigo),
  PRIMARY KEY (tenant_id, rol_id, capacidad),
  FOREIGN KEY (tenant_id, rol_id) REFERENCES rol (tenant_id, id)
);

CREATE TABLE usuario_local (
  tenant_id  BIGINT NOT NULL REFERENCES empresa(id),
  usuario_id BIGINT NOT NULL,
  local_id   BIGINT NOT NULL,
  rol_id     BIGINT NOT NULL,
  PRIMARY KEY (tenant_id, usuario_id, local_id),
  FOREIGN KEY (tenant_id, usuario_id) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, rol_id) REFERENCES rol (tenant_id, id)
);

CREATE TABLE autorizacion (
  id              UUID PRIMARY KEY,
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  local_id        BIGINT NOT NULL,
  capacidad       TEXT   NOT NULL REFERENCES capacidad(codigo),
  solicitado_por  BIGINT NOT NULL,
  autorizado_por  BIGINT NOT NULL,
  via             TEXT   NOT NULL CHECK (via IN ('pin_en_dispositivo','dispositivo_propio')),
  dispositivo_id  UUID,
  objeto_tipo     TEXT   NOT NULL,
  objeto_id       TEXT   NOT NULL,
  detalle         JSONB,
  ocurrido_en     TIMESTAMPTZ NOT NULL,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, solicitado_por) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, autorizado_por) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, dispositivo_id) REFERENCES dispositivo (tenant_id, id)
);
CREATE INDEX ix_autorizacion_fecha ON autorizacion (tenant_id, local_id, ocurrido_en);

CREATE TABLE turno_personal (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id     BIGINT NOT NULL REFERENCES empresa(id),
  local_id      BIGINT NOT NULL,
  usuario_id    BIGINT NOT NULL,
  fecha         DATE   NOT NULL,
  inicio        TIME   NOT NULL,
  fin           TIME   NOT NULL,
  puesto        TEXT,
  costo_hora_cent BIGINT NOT NULL,
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, usuario_id) REFERENCES usuario (tenant_id, id)
);
CREATE INDEX ix_turno_personal_fecha ON turno_personal (tenant_id, local_id, fecha);

CREATE TABLE marcacion (
  id             UUID PRIMARY KEY,
  tenant_id      BIGINT NOT NULL REFERENCES empresa(id),
  local_id       BIGINT NOT NULL,
  usuario_id     BIGINT NOT NULL,
  tipo           TEXT NOT NULL CHECK (tipo IN ('entrada','salida')),
  ocurrido_en    TIMESTAMPTZ NOT NULL,
  dispositivo_id UUID,
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, usuario_id) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, dispositivo_id) REFERENCES dispositivo (tenant_id, id)
);
CREATE INDEX ix_marcacion_fecha ON marcacion (tenant_id, local_id, ocurrido_en);

CREATE TABLE categoria (
  id         BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id  BIGINT NOT NULL REFERENCES empresa(id),
  nombre     TEXT NOT NULL,
  orden      INTEGER NOT NULL DEFAULT 0,
  activa     BOOLEAN NOT NULL DEFAULT true,
  UNIQUE (tenant_id, id)
);
CREATE INDEX ix_categoria_tenant ON categoria (tenant_id);

CREATE TABLE producto (
  id                  BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id           BIGINT NOT NULL REFERENCES empresa(id),
  categoria_id        BIGINT NOT NULL,
  variante_de_id      BIGINT,
  tipo                TEXT NOT NULL DEFAULT 'simple' CHECK (tipo IN ('simple','combo')),
  nombre              TEXT NOT NULL,
  descripcion         TEXT,
  codigo_sunat        TEXT,
  afectacion_igv      TEXT NOT NULL DEFAULT '10' CHECK (afectacion_igv IN ('10','20','30')),
  area_preparacion_id BIGINT,
  tanda_sugerida      TEXT CHECK (tanda_sugerida IN ('entrada','fondo','postre','bebida')),
  foto_url            TEXT,
  aplica_icbper       BOOLEAN NOT NULL DEFAULT false,
  activo              BOOLEAN NOT NULL DEFAULT true,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, categoria_id) REFERENCES categoria (tenant_id, id),
  FOREIGN KEY (tenant_id, variante_de_id) REFERENCES producto (tenant_id, id),
  FOREIGN KEY (tenant_id, area_preparacion_id) REFERENCES area_preparacion (tenant_id, id)
);
CREATE INDEX ix_producto_categoria ON producto (tenant_id, categoria_id);

CREATE TABLE modificador_grupo (
  id         BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id  BIGINT NOT NULL REFERENCES empresa(id),
  nombre     TEXT NOT NULL,
  minimo     INTEGER NOT NULL DEFAULT 0,
  maximo     INTEGER NOT NULL DEFAULT 1,
  CHECK (minimo >= 0 AND maximo >= minimo AND maximo >= 1),
  UNIQUE (tenant_id, id)
);

CREATE TABLE modificador (
  id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id        BIGINT NOT NULL REFERENCES empresa(id),
  grupo_id         BIGINT NOT NULL,
  nombre           TEXT NOT NULL,
  precio_cent      BIGINT NOT NULL DEFAULT 0 CHECK (precio_cent >= 0),
  activo           BOOLEAN NOT NULL DEFAULT true,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, grupo_id) REFERENCES modificador_grupo (tenant_id, id)
);
CREATE INDEX ix_modificador_grupo ON modificador (tenant_id, grupo_id);

CREATE TABLE producto_modificador_grupo (
  tenant_id   BIGINT NOT NULL REFERENCES empresa(id),
  producto_id BIGINT NOT NULL,
  grupo_id    BIGINT NOT NULL,
  orden       INTEGER NOT NULL DEFAULT 0,
  PRIMARY KEY (tenant_id, producto_id, grupo_id),
  FOREIGN KEY (tenant_id, producto_id) REFERENCES producto (tenant_id, id),
  FOREIGN KEY (tenant_id, grupo_id) REFERENCES modificador_grupo (tenant_id, id)
);

CREATE TABLE combo_componente (
  id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id        BIGINT NOT NULL REFERENCES empresa(id),
  combo_id         BIGINT NOT NULL,
  producto_id      BIGINT NOT NULL,
  cantidad_mil     INTEGER NOT NULL DEFAULT 1000,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, combo_id) REFERENCES producto (tenant_id, id),
  FOREIGN KEY (tenant_id, producto_id) REFERENCES producto (tenant_id, id)
);
CREATE INDEX ix_combo_componente ON combo_componente (tenant_id, combo_id);

CREATE TABLE combo_sustituto (
  tenant_id        BIGINT NOT NULL REFERENCES empresa(id),
  componente_id    BIGINT NOT NULL,
  producto_id      BIGINT NOT NULL,
  recargo_cent     BIGINT NOT NULL DEFAULT 0 CHECK (recargo_cent >= 0),
  PRIMARY KEY (tenant_id, componente_id, producto_id),
  FOREIGN KEY (tenant_id, componente_id) REFERENCES combo_componente (tenant_id, id),
  FOREIGN KEY (tenant_id, producto_id) REFERENCES producto (tenant_id, id)
);

CREATE TABLE lista_precio (
  id         BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id  BIGINT NOT NULL REFERENCES empresa(id),
  nombre     TEXT NOT NULL,
  canal      TEXT,
  local_id   BIGINT,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id)
);

CREATE TABLE precio (
  id                BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id         BIGINT NOT NULL REFERENCES empresa(id),
  lista_precio_id   BIGINT NOT NULL,
  producto_id       BIGINT NOT NULL,
  precio_cent       BIGINT NOT NULL CHECK (precio_cent >= 0),
  vigente_desde     TIMESTAMPTZ NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, lista_precio_id, producto_id, vigente_desde),
  FOREIGN KEY (tenant_id, lista_precio_id) REFERENCES lista_precio (tenant_id, id),
  FOREIGN KEY (tenant_id, producto_id) REFERENCES producto (tenant_id, id)
);

CREATE TABLE agotado (
  id          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id   BIGINT NOT NULL REFERENCES empresa(id),
  local_id    BIGINT NOT NULL,
  producto_id BIGINT NOT NULL,
  desde       TIMESTAMPTZ NOT NULL DEFAULT now(),
  hasta       TIMESTAMPTZ,
  marcado_por BIGINT,
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, producto_id) REFERENCES producto (tenant_id, id),
  FOREIGN KEY (tenant_id, marcado_por) REFERENCES usuario (tenant_id, id)
);
CREATE UNIQUE INDEX ux_agotado_vigente ON agotado (tenant_id, local_id, producto_id) WHERE hasta IS NULL;

CREATE TABLE insumo (
  id                 BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id          BIGINT NOT NULL REFERENCES empresa(id),
  nombre             TEXT NOT NULL,
  unidad_compra      TEXT NOT NULL,
  unidad_consumo     TEXT NOT NULL,
  factor_conversion  INTEGER NOT NULL CHECK (factor_conversion > 0),
  modo_descarga      TEXT NOT NULL DEFAULT 'receta' CHECK (modo_descarga IN ('receta','conteo','ninguna')),
  es_preparacion     BOOLEAN NOT NULL DEFAULT false,
  stock_minimo_mil   BIGINT,
  activo             BOOLEAN NOT NULL DEFAULT true,
  UNIQUE (tenant_id, id)
);

CREATE TABLE insumo_stock (
  tenant_id        BIGINT NOT NULL REFERENCES empresa(id),
  almacen_id       BIGINT NOT NULL,
  insumo_id        BIGINT NOT NULL,
  cantidad_mil     BIGINT NOT NULL DEFAULT 0,
  costo_promedio_mc BIGINT NOT NULL DEFAULT 0,
  actualizado_en   TIMESTAMPTZ NOT NULL DEFAULT now(),
  PRIMARY KEY (tenant_id, almacen_id, insumo_id),
  FOREIGN KEY (tenant_id, almacen_id) REFERENCES almacen (tenant_id, id),
  FOREIGN KEY (tenant_id, insumo_id) REFERENCES insumo (tenant_id, id)
);

CREATE TABLE insumo_alergeno (
  tenant_id   BIGINT NOT NULL REFERENCES empresa(id),
  insumo_id   BIGINT NOT NULL,
  alergeno_id BIGINT NOT NULL REFERENCES alergeno(id),
  PRIMARY KEY (tenant_id, insumo_id, alergeno_id),
  FOREIGN KEY (tenant_id, insumo_id) REFERENCES insumo (tenant_id, id)
);

CREATE TABLE receta (
  id          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id   BIGINT NOT NULL REFERENCES empresa(id),
  producto_id BIGINT,
  insumo_id   BIGINT,
  CHECK ((producto_id IS NULL) <> (insumo_id IS NULL)),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, producto_id) REFERENCES producto (tenant_id, id),
  FOREIGN KEY (tenant_id, insumo_id) REFERENCES insumo (tenant_id, id)
);
CREATE UNIQUE INDEX ux_receta_producto ON receta (tenant_id, producto_id) WHERE producto_id IS NOT NULL;
CREATE UNIQUE INDEX ux_receta_insumo   ON receta (tenant_id, insumo_id)   WHERE insumo_id IS NOT NULL;

CREATE TABLE receta_version (
  id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  receta_id       BIGINT NOT NULL,
  numero          INTEGER NOT NULL,
  vigente_desde   TIMESTAMPTZ NOT NULL,
  rendimiento_mil INTEGER NOT NULL DEFAULT 1000,
  procedimiento   TEXT,
  foto_url        TEXT,
  creado_por      BIGINT,
  UNIQUE (tenant_id, receta_id, numero),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, receta_id) REFERENCES receta (tenant_id, id),
  FOREIGN KEY (tenant_id, creado_por) REFERENCES usuario (tenant_id, id)
);

CREATE TABLE receta_linea (
  id                 BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id          BIGINT NOT NULL REFERENCES empresa(id),
  receta_version_id  BIGINT NOT NULL,
  insumo_id          BIGINT NOT NULL,
  cantidad_neta_mil  BIGINT NOT NULL CHECK (cantidad_neta_mil > 0),
  rendimiento_bp     INTEGER NOT NULL DEFAULT 10000 CHECK (rendimiento_bp BETWEEN 1 AND 10000),
  FOREIGN KEY (tenant_id, receta_version_id) REFERENCES receta_version (tenant_id, id),
  FOREIGN KEY (tenant_id, insumo_id) REFERENCES insumo (tenant_id, id)
);
CREATE INDEX ix_receta_linea_version ON receta_linea (tenant_id, receta_version_id);

CREATE TABLE modificador_insumo (
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  modificador_id  BIGINT NOT NULL,
  insumo_id       BIGINT NOT NULL,
  delta_mil       BIGINT NOT NULL,
  PRIMARY KEY (tenant_id, modificador_id, insumo_id),
  FOREIGN KEY (tenant_id, modificador_id) REFERENCES modificador (tenant_id, id),
  FOREIGN KEY (tenant_id, insumo_id) REFERENCES insumo (tenant_id, id)
);

CREATE TABLE turno_caja (
  id                 UUID PRIMARY KEY,
  tenant_id          BIGINT NOT NULL REFERENCES empresa(id),
  local_id           BIGINT NOT NULL,
  caja_id            BIGINT NOT NULL,
  dispositivo_id     UUID NOT NULL,
  dia_operativo      DATE NOT NULL,
  abierto_por        BIGINT NOT NULL,
  abierto_en         TIMESTAMPTZ NOT NULL,
  fondo_cent         BIGINT NOT NULL CHECK (fondo_cent >= 0),
  cerrado_por        BIGINT,
  cerrado_en         TIMESTAMPTZ,
  esperado_cent      BIGINT,
  declarado_cent     BIGINT,
  diferencia_cent    BIGINT,
  autorizacion_id    UUID,
  estado             TEXT NOT NULL DEFAULT 'abierto' CHECK (estado IN ('abierto','cerrado_local','cerrado')),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, caja_id) REFERENCES caja (tenant_id, id),
  FOREIGN KEY (tenant_id, dispositivo_id) REFERENCES dispositivo (tenant_id, id),
  FOREIGN KEY (tenant_id, abierto_por) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, cerrado_por) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, autorizacion_id) REFERENCES autorizacion (tenant_id, id)
);
CREATE UNIQUE INDEX ux_turno_abierto_por_caja ON turno_caja (tenant_id, caja_id) WHERE estado = 'abierto';
CREATE INDEX ix_turno_dia ON turno_caja (tenant_id, local_id, dia_operativo);

CREATE TABLE arqueo_detalle (
  tenant_id      BIGINT NOT NULL REFERENCES empresa(id),
  turno_id       UUID   NOT NULL,
  forma_pago     TEXT   NOT NULL,
  declarado_cent BIGINT NOT NULL,
  esperado_cent  BIGINT NOT NULL,
  PRIMARY KEY (tenant_id, turno_id, forma_pago),
  FOREIGN KEY (tenant_id, turno_id) REFERENCES turno_caja (tenant_id, id)
);

CREATE TABLE caja_movimiento (
  id            UUID PRIMARY KEY,
  tenant_id     BIGINT NOT NULL REFERENCES empresa(id),
  turno_id      UUID   NOT NULL,
  tipo          TEXT   NOT NULL CHECK (tipo IN ('ingreso','egreso','apertura_cajon')),
  monto_cent    BIGINT NOT NULL CHECK (monto_cent >= 0),
  causa         TEXT   NOT NULL,
  usuario_id    BIGINT NOT NULL,
  autorizacion_id UUID,
  ocurrido_en   TIMESTAMPTZ NOT NULL,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, turno_id) REFERENCES turno_caja (tenant_id, id),
  FOREIGN KEY (tenant_id, usuario_id) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, autorizacion_id) REFERENCES autorizacion (tenant_id, id)
);
CREATE INDEX ix_caja_mov_turno ON caja_movimiento (tenant_id, turno_id);

CREATE TABLE venta (
  id                UUID NOT NULL,
  dia_operativo     DATE NOT NULL,
  tenant_id         BIGINT NOT NULL REFERENCES empresa(id),
  local_id          BIGINT NOT NULL,
  caja_id           BIGINT,
  turno_id          UUID,
  dispositivo_id    UUID NOT NULL,
  canal             TEXT NOT NULL CHECK (canal IN ('salon','mostrador','para_llevar','delivery','marketplace','kiosco','qr_mesa','whatsapp','web','evento')),
  mesa_id           BIGINT,
  mesas_unidas      BIGINT[],
  numero_pedido     INTEGER,
  mozo_id           BIGINT,
  cajero_id         BIGINT,
  cliente_id        BIGINT,
  comensales        INTEGER,
  abierta_en        TIMESTAMPTZ NOT NULL,
  cobrada_en        TIMESTAMPTZ,

  consumo_cent      BIGINT NOT NULL DEFAULT 0,
  descuento_cent    BIGINT NOT NULL DEFAULT 0,
  recargo_cent      BIGINT NOT NULL DEFAULT 0,
  icbper_cent       BIGINT NOT NULL DEFAULT 0,
  envio_cent        BIGINT NOT NULL DEFAULT 0,
  propina_cent      BIGINT NOT NULL DEFAULT 0,
  total_cent        BIGINT NOT NULL DEFAULT 0,
  venta_neta_cent   BIGINT NOT NULL DEFAULT 0,
  costo_cent        BIGINT NOT NULL DEFAULT 0,
  estado            TEXT NOT NULL DEFAULT 'abierta' CHECK (estado IN ('abierta','cobrada','anulada')),
  verificacion      TEXT NOT NULL DEFAULT 'pendiente' CHECK (verificacion IN ('pendiente','coincide','difiere')),
  hora_dispositivo  TIMESTAMPTZ,
  recibida_en       TIMESTAMPTZ NOT NULL DEFAULT now(),
  anulado_en        TIMESTAMPTZ,
  anulado_por       BIGINT,
  anulado_motivo    TEXT,
  PRIMARY KEY (id, dia_operativo),
  UNIQUE (tenant_id, id, dia_operativo),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, caja_id) REFERENCES caja (tenant_id, id),
  FOREIGN KEY (tenant_id, mesa_id) REFERENCES mesa (tenant_id, id),
  FOREIGN KEY (tenant_id, mozo_id) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, cajero_id) REFERENCES usuario (tenant_id, id)
) PARTITION BY RANGE (dia_operativo);
CREATE INDEX ix_venta_local_dia ON venta (tenant_id, local_id, dia_operativo);
CREATE INDEX ix_venta_turno ON venta (tenant_id, turno_id);
CREATE INDEX ix_venta_cliente ON venta (tenant_id, cliente_id) WHERE cliente_id IS NOT NULL;
CREATE TABLE venta_default  PARTITION OF venta DEFAULT;
CREATE TABLE venta_2026_12 PARTITION OF venta FOR VALUES FROM ('2026-12-01') TO ('2027-01-01');
CREATE TABLE venta_2027_01 PARTITION OF venta FOR VALUES FROM ('2027-01-01') TO ('2027-02-01');

CREATE TABLE venta_detalle (
  id                  UUID PRIMARY KEY,
  tenant_id           BIGINT NOT NULL REFERENCES empresa(id),
  venta_id            UUID NOT NULL,
  dia_operativo       DATE NOT NULL,
  producto_id         BIGINT,
  nombre              TEXT   NOT NULL,
  cantidad_mil        INTEGER NOT NULL CHECK (cantidad_mil > 0),
  precio_unit_cent    BIGINT NOT NULL,
  descuento_cent      BIGINT NOT NULL DEFAULT 0,
  total_cent          BIGINT NOT NULL,
  afectacion_igv      TEXT   NOT NULL,
  tasa_bp             INTEGER NOT NULL,
  valor_venta_cent    BIGINT NOT NULL,
  igv_cent            BIGINT NOT NULL,
  costo_unit_mc       BIGINT NOT NULL DEFAULT 0,
  receta_version_id   BIGINT,
  area_preparacion_id BIGINT,
  tanda               INTEGER,
  es_cortesia         BOOLEAN NOT NULL DEFAULT false,
  autorizacion_id     UUID,
  agregado_por        BIGINT,
  agregado_en         TIMESTAMPTZ NOT NULL,
  enviado_cocina_en   TIMESTAMPTZ,
  anulado_en          TIMESTAMPTZ,
  FOREIGN KEY (tenant_id, venta_id, dia_operativo) REFERENCES venta (tenant_id, id, dia_operativo),
  CHECK (valor_venta_cent + igv_cent = total_cent),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, producto_id) REFERENCES producto (tenant_id, id),
  FOREIGN KEY (tenant_id, receta_version_id) REFERENCES receta_version (tenant_id, id),
  FOREIGN KEY (tenant_id, autorizacion_id) REFERENCES autorizacion (tenant_id, id),
  FOREIGN KEY (tenant_id, agregado_por) REFERENCES usuario (tenant_id, id)
);
CREATE INDEX ix_venta_detalle_venta ON venta_detalle (tenant_id, venta_id);
CREATE INDEX ix_venta_detalle_producto_dia ON venta_detalle (tenant_id, producto_id, dia_operativo);

CREATE TABLE venta_detalle_modificador (
  id               UUID PRIMARY KEY,
  tenant_id        BIGINT NOT NULL REFERENCES empresa(id),
  venta_detalle_id UUID NOT NULL,
  modificador_id   BIGINT,
  nombre           TEXT   NOT NULL,
  precio_cent      BIGINT NOT NULL DEFAULT 0,
  FOREIGN KEY (tenant_id, venta_detalle_id) REFERENCES venta_detalle (tenant_id, id),
  FOREIGN KEY (tenant_id, modificador_id) REFERENCES modificador (tenant_id, id)
);
CREATE INDEX ix_vdm_detalle ON venta_detalle_modificador (tenant_id, venta_detalle_id);

CREATE TABLE venta_pago (
  id              UUID PRIMARY KEY,
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  venta_id        UUID NOT NULL,
  dia_operativo   DATE NOT NULL,
  forma           TEXT NOT NULL CHECK (forma IN ('efectivo','tarjeta','yape','plin','transferencia','tarjeta_regalo','cortesia')),
  monto_cent      BIGINT NOT NULL CHECK (monto_cent > 0),
  recibido_cent   BIGINT,
  vuelto_cent     BIGINT,
  marca_tarjeta   TEXT,
  ultimos4        CHAR(4),
  referencia      TEXT,
  tarjeta_regalo_id BIGINT,
  es_propina      BOOLEAN NOT NULL DEFAULT false,
  FOREIGN KEY (tenant_id, venta_id, dia_operativo) REFERENCES venta (tenant_id, id, dia_operativo),
  CHECK (forma = 'efectivo' OR (recibido_cent IS NULL AND vuelto_cent IS NULL))
);
CREATE INDEX ix_venta_pago_venta ON venta_pago (tenant_id, venta_id);

CREATE TABLE item_anulacion (
  id               UUID PRIMARY KEY,
  tenant_id        BIGINT NOT NULL REFERENCES empresa(id),
  local_id         BIGINT NOT NULL,
  venta_detalle_id UUID   NOT NULL,
  cantidad_mil     INTEGER NOT NULL,
  despues_de_enviar BOOLEAN NOT NULL,
  causa            TEXT   NOT NULL CHECK (causa IN ('error_comanda','cliente_cambio','demora','calidad','otro')),
  causa_texto      TEXT,
  anulado_por      BIGINT NOT NULL,
  autorizacion_id  UUID,
  genera_merma     BOOLEAN NOT NULL DEFAULT false,
  ocurrido_en      TIMESTAMPTZ NOT NULL,
  CHECK (NOT despues_de_enviar OR autorizacion_id IS NOT NULL),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, venta_detalle_id) REFERENCES venta_detalle (tenant_id, id),
  FOREIGN KEY (tenant_id, anulado_por) REFERENCES usuario (tenant_id, id),
  FOREIGN KEY (tenant_id, autorizacion_id) REFERENCES autorizacion (tenant_id, id)
);
CREATE INDEX ix_item_anulacion_fecha ON item_anulacion (tenant_id, local_id, ocurrido_en);

CREATE TABLE venta_promocion (
  tenant_id      BIGINT NOT NULL REFERENCES empresa(id),
  venta_id       UUID   NOT NULL,
  dia_operativo  DATE   NOT NULL,
  promocion_id   BIGINT NOT NULL,
  descuento_cent BIGINT NOT NULL,
  PRIMARY KEY (tenant_id, venta_id, promocion_id),
  FOREIGN KEY (tenant_id, venta_id, dia_operativo) REFERENCES venta (tenant_id, id, dia_operativo)
);

CREATE TABLE comprobante (
  id                 UUID PRIMARY KEY,
  tenant_id          BIGINT NOT NULL REFERENCES empresa(id),
  local_id           BIGINT NOT NULL,
  venta_id           UUID,
  dia_operativo      DATE,
  serie_id           BIGINT NOT NULL,
  tipo               TEXT   NOT NULL CHECK (tipo IN ('01','03','07','08')),
  serie              CHAR(4) NOT NULL,
  correlativo        BIGINT NOT NULL CHECK (correlativo > 0),
  emitido_en         TIMESTAMPTZ NOT NULL,
  cliente_tipo_doc   TEXT,
  cliente_num_doc    TEXT,
  cliente_nombre     TEXT,
  cliente_direccion  TEXT,
  moneda             CHAR(3) NOT NULL DEFAULT 'PEN',
  total_gravado_cent BIGINT NOT NULL DEFAULT 0,
  total_exonerado_cent BIGINT NOT NULL DEFAULT 0,
  total_inafecto_cent  BIGINT NOT NULL DEFAULT 0,
  total_igv_cent     BIGINT NOT NULL DEFAULT 0,
  total_icbper_cent  BIGINT NOT NULL DEFAULT 0,
  total_recargo_cent BIGINT NOT NULL DEFAULT 0,
  importe_total_cent BIGINT NOT NULL,
  regimen_igv        TEXT   NOT NULL,
  modifica_id        UUID,
  motivo_nota        TEXT,
  estado             TEXT NOT NULL DEFAULT 'emitido'
                     CHECK (estado IN ('emitido','enviado','aceptado','observado','rechazado','baja')),
  xml_url            TEXT,
  cdr_url            TEXT,
  pdf_url            TEXT,
  hash               TEXT,
  dispositivo_id     UUID NOT NULL,
  recibido_en        TIMESTAMPTZ NOT NULL DEFAULT now(),
  FOREIGN KEY (tenant_id, venta_id, dia_operativo) REFERENCES venta (tenant_id, id, dia_operativo),
  CHECK (tipo NOT IN ('07','08') OR modifica_id IS NOT NULL),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, serie_id) REFERENCES serie_comprobante (tenant_id, id),
  FOREIGN KEY (tenant_id, modifica_id) REFERENCES comprobante (tenant_id, id),
  FOREIGN KEY (tenant_id, dispositivo_id) REFERENCES dispositivo (tenant_id, id)
);

CREATE UNIQUE INDEX ux_comprobante_numero ON comprobante (tenant_id, tipo, serie, correlativo);
CREATE INDEX ix_comprobante_estado ON comprobante (tenant_id, estado, emitido_en);
CREATE INDEX ix_comprobante_venta ON comprobante (tenant_id, venta_id);

CREATE TABLE comprobante_detalle (
  id                 BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id          BIGINT NOT NULL REFERENCES empresa(id),
  comprobante_id     UUID   NOT NULL,
  orden              INTEGER NOT NULL,
  descripcion        TEXT   NOT NULL,
  cantidad_mil       INTEGER NOT NULL,
  unidad             TEXT   NOT NULL DEFAULT 'NIU',
  precio_unit_cent   BIGINT NOT NULL,
  valor_venta_cent   BIGINT NOT NULL,
  igv_cent           BIGINT NOT NULL,
  tasa_bp            INTEGER NOT NULL,
  afectacion_igv     TEXT   NOT NULL,
  es_recargo_consumo BOOLEAN NOT NULL DEFAULT false,
  icbper_bolsas      INTEGER,
  UNIQUE (tenant_id, comprobante_id, orden),
  FOREIGN KEY (tenant_id, comprobante_id) REFERENCES comprobante (tenant_id, id)
);

CREATE TABLE comprobante_envio (
  id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  comprobante_id  UUID   NOT NULL,
  intento         INTEGER NOT NULL,
  enviado_en      TIMESTAMPTZ NOT NULL DEFAULT now(),
  resultado       TEXT NOT NULL CHECK (resultado IN ('aceptado','observado','rechazado','error_red','error_sunat')),
  codigo_sunat    TEXT,
  mensaje         TEXT,
  UNIQUE (tenant_id, comprobante_id, intento),
  FOREIGN KEY (tenant_id, comprobante_id) REFERENCES comprobante (tenant_id, id)
);

CREATE TABLE resumen_diario (
  id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  local_id        BIGINT NOT NULL,
  fecha_emision   DATE   NOT NULL,
  correlativo     INTEGER NOT NULL,
  ticket_sunat    TEXT,
  estado          TEXT NOT NULL DEFAULT 'generado' CHECK (estado IN ('generado','enviado','aceptado','rechazado')),
  creado_en       TIMESTAMPTZ NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, fecha_emision, correlativo),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id)
);

CREATE TABLE resumen_diario_item (
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  resumen_id      BIGINT NOT NULL,
  comprobante_id  UUID   NOT NULL,
  condicion       TEXT   NOT NULL CHECK (condicion IN ('adicionar','modificar','anular')),
  PRIMARY KEY (tenant_id, resumen_id, comprobante_id),
  FOREIGN KEY (tenant_id, resumen_id) REFERENCES resumen_diario (tenant_id, id),
  FOREIGN KEY (tenant_id, comprobante_id) REFERENCES comprobante (tenant_id, id)
);

CREATE TABLE comunicacion_baja (
  id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  comprobante_id  UUID   NOT NULL,
  motivo          TEXT   NOT NULL,
  solicitado_por  BIGINT NOT NULL,
  ticket_sunat    TEXT,
  estado          TEXT NOT NULL DEFAULT 'generada' CHECK (estado IN ('generada','enviada','aceptada','rechazada')),
  creado_en       TIMESTAMPTZ NOT NULL DEFAULT now(),
  FOREIGN KEY (tenant_id, comprobante_id) REFERENCES comprobante (tenant_id, id),
  FOREIGN KEY (tenant_id, solicitado_por) REFERENCES usuario (tenant_id, id)
);

CREATE TABLE comanda (
  id                  UUID PRIMARY KEY,
  tenant_id           BIGINT NOT NULL REFERENCES empresa(id),
  local_id            BIGINT NOT NULL,
  venta_id            UUID   NOT NULL,
  area_preparacion_id BIGINT NOT NULL,
  tanda               INTEGER NOT NULL,
  es_anadido          BOOLEAN NOT NULL DEFAULT false,
  es_anulacion        BOOLEAN NOT NULL DEFAULT false,
  mesa_texto          TEXT,
  mozo_id             BIGINT,
  enviada_en          TIMESTAMPTZ NOT NULL,
  estado              TEXT NOT NULL DEFAULT 'recibido' CHECK (estado IN ('recibido','en_preparacion','listo','entregado')),
  listo_en            TIMESTAMPTZ,
  entregado_en        TIMESTAMPTZ,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, area_preparacion_id) REFERENCES area_preparacion (tenant_id, id),
  FOREIGN KEY (tenant_id, mozo_id) REFERENCES usuario (tenant_id, id)
);
CREATE INDEX ix_comanda_area ON comanda (tenant_id, local_id, area_preparacion_id, enviada_en);

CREATE TABLE comanda_item (
  id               UUID PRIMARY KEY,
  tenant_id        BIGINT NOT NULL REFERENCES empresa(id),
  comanda_id       UUID   NOT NULL,
  venta_detalle_id UUID   NOT NULL,
  cantidad_mil     INTEGER NOT NULL,
  texto            TEXT   NOT NULL,
  modificadores    TEXT[],
  FOREIGN KEY (tenant_id, comanda_id) REFERENCES comanda (tenant_id, id)
);
CREATE INDEX ix_comanda_item ON comanda_item (tenant_id, comanda_id);

CREATE TABLE comanda_impresion (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id     BIGINT NOT NULL REFERENCES empresa(id),
  comanda_id    UUID   NOT NULL,
  impresora_id  BIGINT,
  intento       INTEGER NOT NULL,
  resultado     TEXT NOT NULL CHECK (resultado IN ('impresa','error','reintento_otra')),
  error         TEXT,
  ocurrido_en   TIMESTAMPTZ NOT NULL,
  FOREIGN KEY (tenant_id, comanda_id) REFERENCES comanda (tenant_id, id),
  FOREIGN KEY (tenant_id, impresora_id) REFERENCES impresora (tenant_id, id)
);

CREATE TABLE movimiento_inventario (
  id                UUID NOT NULL DEFAULT gen_random_uuid(),
  fecha             DATE NOT NULL,
  tenant_id         BIGINT NOT NULL REFERENCES empresa(id),
  almacen_id        BIGINT NOT NULL,
  insumo_id         BIGINT NOT NULL,
  tipo              TEXT   NOT NULL CHECK (tipo IN ('venta','compra','merma','ajuste_conteo','produccion_entrada','produccion_salida','traslado_entrada','traslado_salida','evento')),
  cantidad_mil      BIGINT NOT NULL,
  costo_unit_mc     BIGINT NOT NULL,
  origen_tipo       TEXT,
  origen_id         TEXT,
  creado_en         TIMESTAMPTZ NOT NULL DEFAULT now(),
  PRIMARY KEY (id, fecha),
  FOREIGN KEY (tenant_id, almacen_id) REFERENCES almacen (tenant_id, id),
  FOREIGN KEY (tenant_id, insumo_id) REFERENCES insumo (tenant_id, id)
) PARTITION BY RANGE (fecha);
CREATE INDEX ix_mov_inv_insumo ON movimiento_inventario (tenant_id, almacen_id, insumo_id, fecha);
CREATE TABLE movimiento_inventario_default PARTITION OF movimiento_inventario DEFAULT;
CREATE TABLE movimiento_inventario_2026_12 PARTITION OF movimiento_inventario FOR VALUES FROM ('2026-12-01') TO ('2027-01-01');
CREATE TABLE movimiento_inventario_2027_01 PARTITION OF movimiento_inventario FOR VALUES FROM ('2027-01-01') TO ('2027-02-01');

CREATE TABLE merma (
  id               UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id        BIGINT NOT NULL REFERENCES empresa(id),
  local_id         BIGINT NOT NULL,
  clase            TEXT   NOT NULL CHECK (clase IN ('almacen','servicio')),
  insumo_id        BIGINT,
  producto_id      BIGINT,
  cantidad_mil     BIGINT NOT NULL,
  costo_cent       BIGINT NOT NULL,
  causa            TEXT   NOT NULL,
  item_anulacion_id UUID,
  registrado_por   BIGINT,
  ocurrido_en      TIMESTAMPTZ NOT NULL,
  CHECK (clase <> 'servicio' OR item_anulacion_id IS NOT NULL),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, insumo_id) REFERENCES insumo (tenant_id, id),
  FOREIGN KEY (tenant_id, producto_id) REFERENCES producto (tenant_id, id),
  FOREIGN KEY (tenant_id, item_anulacion_id) REFERENCES item_anulacion (tenant_id, id),
  FOREIGN KEY (tenant_id, registrado_por) REFERENCES usuario (tenant_id, id)
);
CREATE INDEX ix_merma_fecha ON merma (tenant_id, local_id, ocurrido_en);

CREATE TABLE inventario_fisico (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id     BIGINT NOT NULL REFERENCES empresa(id),
  almacen_id    BIGINT NOT NULL,
  iniciado_por  BIGINT NOT NULL,
  iniciado_en   TIMESTAMPTZ NOT NULL DEFAULT now(),
  cerrado_en    TIMESTAMPTZ,
  estado        TEXT NOT NULL DEFAULT 'contando' CHECK (estado IN ('contando','cerrado')),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, almacen_id) REFERENCES almacen (tenant_id, id),
  FOREIGN KEY (tenant_id, iniciado_por) REFERENCES usuario (tenant_id, id)
);

CREATE TABLE inventario_fisico_linea (
  tenant_id          BIGINT NOT NULL REFERENCES empresa(id),
  inventario_id      BIGINT NOT NULL,
  insumo_id          BIGINT NOT NULL,
  contado_mil        BIGINT NOT NULL,
  teorico_mil        BIGINT,
  causa_diferencia   TEXT,
  PRIMARY KEY (tenant_id, inventario_id, insumo_id),
  FOREIGN KEY (tenant_id, inventario_id) REFERENCES inventario_fisico (tenant_id, id),
  FOREIGN KEY (tenant_id, insumo_id) REFERENCES insumo (tenant_id, id)
);

CREATE TABLE proveedor (
  id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  ruc             CHAR(11),
  razon_social    TEXT NOT NULL,
  contacto        TEXT,
  telefono        TEXT,
  dias_credito    INTEGER NOT NULL DEFAULT 0,
  activo          BOOLEAN NOT NULL DEFAULT true,
  UNIQUE (tenant_id, id)
);
CREATE UNIQUE INDEX ux_proveedor_ruc ON proveedor (tenant_id, ruc) WHERE ruc IS NOT NULL;

CREATE TABLE orden_compra (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id     BIGINT NOT NULL REFERENCES empresa(id),
  local_id      BIGINT NOT NULL,
  proveedor_id  BIGINT NOT NULL,
  numero        INTEGER NOT NULL,
  estado        TEXT NOT NULL DEFAULT 'emitida' CHECK (estado IN ('borrador','emitida','parcial','recibida','cancelada')),
  creado_por    BIGINT,
  creado_en     TIMESTAMPTZ NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, numero),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, proveedor_id) REFERENCES proveedor (tenant_id, id),
  FOREIGN KEY (tenant_id, creado_por) REFERENCES usuario (tenant_id, id)
);

CREATE TABLE orden_compra_linea (
  id                BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id         BIGINT NOT NULL REFERENCES empresa(id),
  orden_compra_id   BIGINT NOT NULL,
  insumo_id         BIGINT NOT NULL,
  cantidad_compra_mil BIGINT NOT NULL,
  precio_unit_cent  BIGINT NOT NULL,
  FOREIGN KEY (tenant_id, orden_compra_id) REFERENCES orden_compra (tenant_id, id),
  FOREIGN KEY (tenant_id, insumo_id) REFERENCES insumo (tenant_id, id)
);

CREATE TABLE recepcion (
  id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id        BIGINT NOT NULL REFERENCES empresa(id),
  almacen_id       BIGINT NOT NULL,
  proveedor_id     BIGINT NOT NULL,
  orden_compra_id  BIGINT,
  doc_proveedor    TEXT,
  total_cent       BIGINT NOT NULL,
  recibido_por     BIGINT,
  recibido_en      TIMESTAMPTZ NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, almacen_id) REFERENCES almacen (tenant_id, id),
  FOREIGN KEY (tenant_id, proveedor_id) REFERENCES proveedor (tenant_id, id),
  FOREIGN KEY (tenant_id, orden_compra_id) REFERENCES orden_compra (tenant_id, id),
  FOREIGN KEY (tenant_id, recibido_por) REFERENCES usuario (tenant_id, id)
);

CREATE TABLE recepcion_linea (
  id                  BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id           BIGINT NOT NULL REFERENCES empresa(id),
  recepcion_id        BIGINT NOT NULL,
  insumo_id           BIGINT NOT NULL,
  cantidad_compra_mil BIGINT NOT NULL,
  costo_unit_compra_cent BIGINT NOT NULL,
  variacion_precio_bp INTEGER,
  FOREIGN KEY (tenant_id, recepcion_id) REFERENCES recepcion (tenant_id, id),
  FOREIGN KEY (tenant_id, insumo_id) REFERENCES insumo (tenant_id, id)
);

CREATE TABLE cuenta_por_pagar (
  id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  proveedor_id    BIGINT NOT NULL,
  recepcion_id    BIGINT,
  monto_cent      BIGINT NOT NULL,
  saldo_cent      BIGINT NOT NULL,
  vence_en        DATE,
  CHECK (saldo_cent BETWEEN 0 AND monto_cent),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, proveedor_id) REFERENCES proveedor (tenant_id, id),
  FOREIGN KEY (tenant_id, recepcion_id) REFERENCES recepcion (tenant_id, id)
);

CREATE TABLE pago_proveedor (
  id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id        BIGINT NOT NULL REFERENCES empresa(id),
  cuenta_por_pagar_id BIGINT NOT NULL,
  monto_cent       BIGINT NOT NULL CHECK (monto_cent > 0),
  forma            TEXT NOT NULL,
  caja_movimiento_id UUID,
  pagado_en        TIMESTAMPTZ NOT NULL DEFAULT now(),
  FOREIGN KEY (tenant_id, cuenta_por_pagar_id) REFERENCES cuenta_por_pagar (tenant_id, id),
  FOREIGN KEY (tenant_id, caja_movimiento_id) REFERENCES caja_movimiento (tenant_id, id)
);

CREATE TABLE zona_reparto (
  id          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id   BIGINT NOT NULL REFERENCES empresa(id),
  local_id    BIGINT NOT NULL,
  nombre      TEXT NOT NULL,
  costo_cent  BIGINT NOT NULL DEFAULT 0,
  poligono    JSONB,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id)
);

CREATE TABLE pedido_delivery (
  id             UUID PRIMARY KEY,
  tenant_id      BIGINT NOT NULL REFERENCES empresa(id),
  venta_id       UUID NOT NULL,
  dia_operativo  DATE NOT NULL,
  zona_id        BIGINT,
  direccion      TEXT NOT NULL,
  referencia     TEXT,
  telefono       TEXT,
  repartidor_id  BIGINT,
  estado         TEXT NOT NULL DEFAULT 'recibido' CHECK (estado IN ('recibido','en_cocina','en_camino','entregado','cancelado')),
  FOREIGN KEY (tenant_id, venta_id, dia_operativo) REFERENCES venta (tenant_id, id, dia_operativo),
  FOREIGN KEY (tenant_id, zona_id) REFERENCES zona_reparto (tenant_id, id),
  FOREIGN KEY (tenant_id, repartidor_id) REFERENCES usuario (tenant_id, id)
);

CREATE TABLE marketplace_pedido (
  id               UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id        BIGINT NOT NULL REFERENCES empresa(id),
  local_id         BIGINT NOT NULL,
  plataforma       TEXT NOT NULL,
  id_externo       TEXT NOT NULL,
  venta_id         UUID,
  comision_bp      INTEGER,
  payload          JSONB NOT NULL,
  recibido_en      TIMESTAMPTZ NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, plataforma, id_externo),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id)
);

CREATE TABLE reserva (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id     BIGINT NOT NULL REFERENCES empresa(id),
  local_id      BIGINT NOT NULL,
  ambiente_id   BIGINT,
  cliente_id    BIGINT,
  nombre        TEXT NOT NULL,
  telefono      TEXT,
  personas      INTEGER NOT NULL,
  inicio        TIMESTAMPTZ NOT NULL,
  fin           TIMESTAMPTZ NOT NULL,
  origen        TEXT NOT NULL DEFAULT 'manual' CHECK (origen IN ('manual','web','whatsapp','evento')),
  cotizacion_id BIGINT,
  estado        TEXT NOT NULL DEFAULT 'pendiente' CHECK (estado IN ('pendiente','confirmada','llego','no_llego','cancelada')),
  CHECK (fin > inicio),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, ambiente_id) REFERENCES ambiente (tenant_id, id)
);
CREATE INDEX ix_reserva_fecha ON reserva (tenant_id, local_id, inicio);

CREATE TABLE fila_virtual (
  id               UUID PRIMARY KEY DEFAULT gen_random_uuid(),
  tenant_id        BIGINT NOT NULL REFERENCES empresa(id),
  local_id         BIGINT NOT NULL,
  nombre           TEXT NOT NULL,
  telefono         TEXT,
  personas         INTEGER NOT NULL,
  estimado_min     INTEGER,
  registrado_en    TIMESTAMPTZ NOT NULL DEFAULT now(),
  avisado_en       TIMESTAMPTZ,
  resuelto_en      TIMESTAMPTZ,
  resultado        TEXT CHECK (resultado IN ('sentado','se_fue','cancelo')),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id)
);
CREATE INDEX ix_fila_local ON fila_virtual (tenant_id, local_id, registrado_en);

CREATE TABLE cliente (
  id             BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id      BIGINT NOT NULL REFERENCES empresa(id),
  tipo_doc       TEXT,
  num_doc        TEXT,
  nombre         TEXT,
  telefono       TEXT,
  correo         TEXT,
  creado_en      TIMESTAMPTZ NOT NULL DEFAULT now(),
  anonimizado_en TIMESTAMPTZ,
  UNIQUE (tenant_id, id)
);
CREATE UNIQUE INDEX ux_cliente_doc ON cliente (tenant_id, tipo_doc, num_doc) WHERE num_doc IS NOT NULL AND anonimizado_en IS NULL;
CREATE INDEX ix_cliente_telefono ON cliente (tenant_id, telefono);

CREATE TABLE cliente_direccion (
  id          BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id   BIGINT NOT NULL REFERENCES empresa(id),
  cliente_id  BIGINT NOT NULL,
  direccion   TEXT NOT NULL,
  referencia  TEXT,
  FOREIGN KEY (tenant_id, cliente_id) REFERENCES cliente (tenant_id, id)
);

CREATE TABLE cliente_consentimiento (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id     BIGINT NOT NULL REFERENCES empresa(id),
  cliente_id    BIGINT NOT NULL,
  finalidad     TEXT NOT NULL CHECK (finalidad IN ('servicio','marketing')),
  otorgado      BOOLEAN NOT NULL,
  canal         TEXT NOT NULL,
  texto_aceptado TEXT NOT NULL,
  registrado_en TIMESTAMPTZ NOT NULL DEFAULT now(),
  FOREIGN KEY (tenant_id, cliente_id) REFERENCES cliente (tenant_id, id)
);
CREATE INDEX ix_consentimiento ON cliente_consentimiento (tenant_id, cliente_id, finalidad, registrado_en);

CREATE TABLE programa_puntos (
  id                    BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id             BIGINT NOT NULL REFERENCES empresa(id) UNIQUE,
  cent_por_punto        BIGINT NOT NULL,
  valor_punto_cent      BIGINT NOT NULL,
  vence_meses           INTEGER,
  activo                BOOLEAN NOT NULL DEFAULT true
);

CREATE TABLE punto_movimiento (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id     BIGINT NOT NULL REFERENCES empresa(id),
  cliente_id    BIGINT NOT NULL,
  venta_id      UUID,
  puntos        INTEGER NOT NULL,
  motivo        TEXT NOT NULL CHECK (motivo IN ('acumulacion','canje','vencimiento','ajuste')),
  creado_en     TIMESTAMPTZ NOT NULL DEFAULT now(),
  FOREIGN KEY (tenant_id, cliente_id) REFERENCES cliente (tenant_id, id)
);
CREATE INDEX ix_puntos_cliente ON punto_movimiento (tenant_id, cliente_id);

CREATE TABLE promocion (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id     BIGINT NOT NULL REFERENCES empresa(id),
  nombre        TEXT NOT NULL,
  tipo          TEXT NOT NULL CHECK (tipo IN ('porcentaje','monto','nxm','precio_fijo')),
  regla         JSONB NOT NULL,
  desde         TIMESTAMPTZ NOT NULL,
  hasta         TIMESTAMPTZ,
  locales       BIGINT[],
  activa        BOOLEAN NOT NULL DEFAULT true,
  UNIQUE (tenant_id, id)
);

CREATE TABLE cupon (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id     BIGINT NOT NULL REFERENCES empresa(id),
  promocion_id  BIGINT NOT NULL,
  codigo        TEXT NOT NULL,
  usos_maximos  INTEGER,
  usos          INTEGER NOT NULL DEFAULT 0,
  UNIQUE (tenant_id, codigo),
  FOREIGN KEY (tenant_id, promocion_id) REFERENCES promocion (tenant_id, id)
);

CREATE TABLE tarjeta_regalo (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id     BIGINT NOT NULL REFERENCES empresa(id),
  codigo        TEXT NOT NULL,
  saldo_cent    BIGINT NOT NULL DEFAULT 0 CHECK (saldo_cent >= 0),
  vence_en      DATE,
  cliente_id    BIGINT,
  creada_en     TIMESTAMPTZ NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, codigo),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, cliente_id) REFERENCES cliente (tenant_id, id)
);

CREATE TABLE tarjeta_regalo_movimiento (
  id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  tarjeta_id      BIGINT NOT NULL,
  tipo            TEXT NOT NULL CHECK (tipo IN ('carga','consumo','vencimiento','ajuste')),
  monto_cent      BIGINT NOT NULL,
  venta_pago_id   UUID,
  operacion_uuid  UUID,
  verificar       BOOLEAN NOT NULL DEFAULT false,
  creado_en       TIMESTAMPTZ NOT NULL DEFAULT now(),
  UNIQUE (tenant_id, operacion_uuid),
  FOREIGN KEY (tenant_id, tarjeta_id) REFERENCES tarjeta_regalo (tenant_id, id)
);
CREATE INDEX ix_trm_tarjeta ON tarjeta_regalo_movimiento (tenant_id, tarjeta_id);

CREATE TABLE regla_maridaje (
  id                  BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id           BIGINT NOT NULL REFERENCES empresa(id),
  producto_id         BIGINT NOT NULL,
  sugerir_producto_id BIGINT NOT NULL,
  texto               TEXT,
  prioridad           INTEGER NOT NULL DEFAULT 0,
  FOREIGN KEY (tenant_id, producto_id) REFERENCES producto (tenant_id, id),
  FOREIGN KEY (tenant_id, sugerir_producto_id) REFERENCES producto (tenant_id, id)
);

CREATE TABLE cotizacion (
  id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id        BIGINT NOT NULL REFERENCES empresa(id),
  local_id         BIGINT NOT NULL,
  numero           INTEGER NOT NULL,
  cliente_id       BIGINT,
  cliente_nombre   TEXT NOT NULL,
  tipo_evento      TEXT NOT NULL,
  personas         INTEGER NOT NULL,
  fecha_evento     TIMESTAMPTZ NOT NULL,
  ambiente_id      BIGINT,
  vigente_hasta    DATE NOT NULL,
  total_cent       BIGINT NOT NULL DEFAULT 0,
  costo_proyectado_cent BIGINT NOT NULL DEFAULT 0,
  costo_real_cent  BIGINT,
  horas_personal_proyectadas INTEGER,
  horas_personal_reales      INTEGER,
  adelanto_comprobante_id UUID,
  saldo_comprobante_id    UUID,
  estado           TEXT NOT NULL DEFAULT 'borrador' CHECK (estado IN ('borrador','enviada','confirmada','vencida','cerrada','cancelada')),
  UNIQUE (tenant_id, numero),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, cliente_id) REFERENCES cliente (tenant_id, id),
  FOREIGN KEY (tenant_id, ambiente_id) REFERENCES ambiente (tenant_id, id),
  FOREIGN KEY (tenant_id, adelanto_comprobante_id) REFERENCES comprobante (tenant_id, id),
  FOREIGN KEY (tenant_id, saldo_comprobante_id) REFERENCES comprobante (tenant_id, id)
);

CREATE TABLE cotizacion_linea (
  id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  cotizacion_id   BIGINT NOT NULL,
  producto_id     BIGINT,
  descripcion     TEXT NOT NULL,
  receta_version_id BIGINT,
  cantidad_mil    INTEGER NOT NULL,
  precio_unit_cent BIGINT NOT NULL,
  costo_unit_mc   BIGINT NOT NULL,
  FOREIGN KEY (tenant_id, cotizacion_id) REFERENCES cotizacion (tenant_id, id),
  FOREIGN KEY (tenant_id, producto_id) REFERENCES producto (tenant_id, id),
  FOREIGN KEY (tenant_id, receta_version_id) REFERENCES receta_version (tenant_id, id)
);

CREATE TABLE cotizacion_cargo (
  id             BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id      BIGINT NOT NULL REFERENCES empresa(id),
  cotizacion_id  BIGINT NOT NULL,
  concepto       TEXT NOT NULL CHECK (concepto IN ('mozos','alquiler','traslado','otro')),
  descripcion    TEXT,
  monto_cent     BIGINT NOT NULL,
  costo_cent     BIGINT NOT NULL DEFAULT 0,
  FOREIGN KEY (tenant_id, cotizacion_id) REFERENCES cotizacion (tenant_id, id)
);

CREATE TABLE liquidacion (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id     BIGINT NOT NULL REFERENCES empresa(id),
  local_id      BIGINT NOT NULL,
  tipo          TEXT NOT NULL CHECK (tipo IN ('propina','recargo_consumo')),
  desde         DATE NOT NULL,
  hasta         DATE NOT NULL,
  pozo_cent     BIGINT NOT NULL,
  regla         TEXT NOT NULL CHECK (regla IN ('horas','partes_iguales','horas_ponderadas')),
  factores      JSONB,
  estado        TEXT NOT NULL DEFAULT 'borrador' CHECK (estado IN ('borrador','cerrada')),
  cerrada_por   BIGINT,
  cerrada_en    TIMESTAMPTZ,
  CHECK (hasta >= desde),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, cerrada_por) REFERENCES usuario (tenant_id, id)
);

CREATE TABLE liquidacion_linea (
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  liquidacion_id  BIGINT NOT NULL,
  usuario_id      BIGINT NOT NULL,
  horas_mil       BIGINT NOT NULL,
  factor_bp       INTEGER NOT NULL DEFAULT 10000,
  monto_cent      BIGINT NOT NULL,
  PRIMARY KEY (tenant_id, liquidacion_id, usuario_id),
  FOREIGN KEY (tenant_id, liquidacion_id) REFERENCES liquidacion (tenant_id, id),
  FOREIGN KEY (tenant_id, usuario_id) REFERENCES usuario (tenant_id, id)
);

CREATE TABLE checklist_plantilla (
  id         BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id  BIGINT NOT NULL REFERENCES empresa(id),
  nombre     TEXT NOT NULL,
  momento    TEXT NOT NULL CHECK (momento IN ('apertura','cierre','auditoria','otro')),
  UNIQUE (tenant_id, id)
);

CREATE TABLE checklist_item (
  id             BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id      BIGINT NOT NULL REFERENCES empresa(id),
  plantilla_id   BIGINT NOT NULL,
  texto          TEXT NOT NULL,
  obligatorio    BOOLEAN NOT NULL DEFAULT false,
  exige_foto     BOOLEAN NOT NULL DEFAULT false,
  peso           INTEGER NOT NULL DEFAULT 1,
  orden          INTEGER NOT NULL DEFAULT 0,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, plantilla_id) REFERENCES checklist_plantilla (tenant_id, id)
);

CREATE TABLE checklist_ejecucion (
  id            UUID PRIMARY KEY,
  tenant_id     BIGINT NOT NULL REFERENCES empresa(id),
  local_id      BIGINT NOT NULL,
  plantilla_id  BIGINT NOT NULL,
  usuario_id    BIGINT NOT NULL,
  iniciado_en   TIMESTAMPTZ NOT NULL,
  firmado_en    TIMESTAMPTZ,
  puntaje_bp    INTEGER,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, plantilla_id) REFERENCES checklist_plantilla (tenant_id, id),
  FOREIGN KEY (tenant_id, usuario_id) REFERENCES usuario (tenant_id, id)
);

CREATE TABLE checklist_respuesta (
  tenant_id     BIGINT NOT NULL REFERENCES empresa(id),
  ejecucion_id  UUID   NOT NULL,
  item_id       BIGINT NOT NULL,
  cumple        BOOLEAN NOT NULL,
  foto_url      TEXT,
  comentario    TEXT,
  PRIMARY KEY (tenant_id, ejecucion_id, item_id),
  FOREIGN KEY (tenant_id, ejecucion_id) REFERENCES checklist_ejecucion (tenant_id, id),
  FOREIGN KEY (tenant_id, item_id) REFERENCES checklist_item (tenant_id, id)
);

CREATE TABLE incidencia (
  id             BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id      BIGINT NOT NULL REFERENCES empresa(id),
  local_id       BIGINT NOT NULL,
  ejecucion_id   UUID,
  descripcion    TEXT NOT NULL,
  reportado_por  BIGINT NOT NULL,
  estado         TEXT NOT NULL DEFAULT 'abierta' CHECK (estado IN ('abierta','en_curso','resuelta')),
  creado_en      TIMESTAMPTZ NOT NULL DEFAULT now(),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, ejecucion_id) REFERENCES checklist_ejecucion (tenant_id, id),
  FOREIGN KEY (tenant_id, reportado_por) REFERENCES usuario (tenant_id, id)
);

CREATE TABLE red_franquicia (
  id                    BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id             BIGINT NOT NULL REFERENCES empresa(id),
  franquiciado_empresa_id BIGINT NOT NULL REFERENCES empresa(id),
  regalia_bp            INTEGER NOT NULL,
  marketing_bp          INTEGER NOT NULL DEFAULT 0,
  comparte_reportes     BOOLEAN NOT NULL DEFAULT true,
  desde                 DATE NOT NULL,
  UNIQUE (tenant_id, franquiciado_empresa_id)
);

CREATE TABLE lote_produccion (
  id                 BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id          BIGINT NOT NULL REFERENCES empresa(id),
  local_id           BIGINT NOT NULL,
  insumo_id          BIGINT NOT NULL,
  receta_version_id  BIGINT NOT NULL,
  teorico_mil        BIGINT NOT NULL,
  producido_mil      BIGINT,
  costo_total_cent   BIGINT,
  producido_en       TIMESTAMPTZ NOT NULL DEFAULT now(),
  codigo_lote        TEXT NOT NULL,
  UNIQUE (tenant_id, codigo_lote),
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, insumo_id) REFERENCES insumo (tenant_id, id),
  FOREIGN KEY (tenant_id, receta_version_id) REFERENCES receta_version (tenant_id, id)
);

CREATE TABLE pedido_central (
  id               BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id        BIGINT NOT NULL REFERENCES empresa(id),
  local_origen_id  BIGINT NOT NULL,
  central_id       BIGINT NOT NULL,
  estado           TEXT NOT NULL DEFAULT 'pedido' CHECK (estado IN ('pedido','despachado','recibido','con_diferencia')),
  pedido_en        TIMESTAMPTZ NOT NULL DEFAULT now(),
  despachado_en    TIMESTAMPTZ,
  recibido_en      TIMESTAMPTZ,
  recibido_por     BIGINT,
  UNIQUE (tenant_id, id),
  FOREIGN KEY (tenant_id, local_origen_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, central_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, recibido_por) REFERENCES usuario (tenant_id, id)
);

CREATE TABLE pedido_central_linea (
  id                BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id         BIGINT NOT NULL REFERENCES empresa(id),
  pedido_id         BIGINT NOT NULL,
  insumo_id         BIGINT NOT NULL,
  pedido_mil        BIGINT NOT NULL,
  despachado_mil    BIGINT,
  recibido_mil      BIGINT,
  lote_id           BIGINT,
  FOREIGN KEY (tenant_id, pedido_id) REFERENCES pedido_central (tenant_id, id),
  FOREIGN KEY (tenant_id, insumo_id) REFERENCES insumo (tenant_id, id),
  FOREIGN KEY (tenant_id, lote_id) REFERENCES lote_produccion (tenant_id, id)
);

CREATE TABLE sincronizacion_log (
  id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  operacion_uuid  UUID   NOT NULL,
  dispositivo_id  UUID   NOT NULL,
  tipo            TEXT   NOT NULL,
  secuencia_local BIGINT NOT NULL,
  resultado       TEXT   NOT NULL CHECK (resultado IN ('aceptada','rechazada')),
  motivo          TEXT,
  respuesta       JSONB  NOT NULL,
  hora_dispositivo TIMESTAMPTZ NOT NULL,
  recibido_en     TIMESTAMPTZ NOT NULL DEFAULT now(),
  CONSTRAINT ux_sync_operacion UNIQUE (tenant_id, operacion_uuid),
  FOREIGN KEY (tenant_id, dispositivo_id) REFERENCES dispositivo (tenant_id, id)
);
CREATE INDEX ix_sync_dispositivo ON sincronizacion_log (tenant_id, dispositivo_id, secuencia_local);

CREATE TABLE bandeja_revision (
  id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  local_id        BIGINT,
  tipo            TEXT NOT NULL CHECK (tipo IN ('rechazo_sync','calculo_difiere','reloj_desfasado','tarjeta_regalo_sin_red','comprobante_rechazado','stock_negativo')),
  referencia_tipo TEXT,
  referencia_id   TEXT,
  detalle         JSONB NOT NULL,
  resuelto_por    BIGINT,
  resuelto_en     TIMESTAMPTZ,
  creado_en       TIMESTAMPTZ NOT NULL DEFAULT now(),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, resuelto_por) REFERENCES usuario (tenant_id, id)
);
CREATE INDEX ix_bandeja_pendiente ON bandeja_revision (tenant_id, creado_en) WHERE resuelto_en IS NULL;

CREATE TABLE ia_inferencia (
  id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  funcion         TEXT NOT NULL,
  proveedor       TEXT NOT NULL,
  modelo          TEXT NOT NULL,
  tokens_entrada  INTEGER NOT NULL,
  tokens_salida   INTEGER NOT NULL,
  costo_mc        BIGINT NOT NULL,
  latencia_ms     INTEGER NOT NULL,
  resultado       TEXT NOT NULL CHECK (resultado IN ('ok','error','timeout','tope_alcanzado')),
  creado_en       TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX ix_ia_inferencia ON ia_inferencia (tenant_id, creado_en);

CREATE TABLE ia_consumo_mes (
  tenant_id     BIGINT NOT NULL REFERENCES empresa(id),
  mes           DATE   NOT NULL,
  costo_mc      BIGINT NOT NULL DEFAULT 0,
  tope_mc       BIGINT NOT NULL,
  PRIMARY KEY (tenant_id, mes)
);

CREATE TABLE anomalia (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  tenant_id     BIGINT NOT NULL REFERENCES empresa(id),
  local_id      BIGINT NOT NULL,
  tipo          TEXT NOT NULL,
  detalle       JSONB NOT NULL,
  severidad     TEXT NOT NULL CHECK (severidad IN ('info','alerta','critica')),
  detectada_en  TIMESTAMPTZ NOT NULL DEFAULT now(),
  vista_en      TIMESTAMPTZ,
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id)
);

CREATE TABLE pronostico (
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  local_id        BIGINT NOT NULL,
  fecha           DATE   NOT NULL,
  franja          SMALLINT NOT NULL,
  venta_neta_cent BIGINT NOT NULL,
  cuentas         INTEGER NOT NULL,
  generado_en     TIMESTAMPTZ NOT NULL DEFAULT now(),
  PRIMARY KEY (tenant_id, local_id, fecha, franja),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id)
);

CREATE TABLE sugerencia_cruzada (
  tenant_id           BIGINT NOT NULL REFERENCES empresa(id),
  local_id            BIGINT NOT NULL,
  producto_id         BIGINT NOT NULL,
  sugerir_producto_id BIGINT NOT NULL,
  fuente              TEXT NOT NULL CHECK (fuente IN ('regla','historial')),
  puntaje_bp          INTEGER NOT NULL,
  calculado_en        TIMESTAMPTZ NOT NULL DEFAULT now(),
  PRIMARY KEY (tenant_id, local_id, producto_id, sugerir_producto_id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id),
  FOREIGN KEY (tenant_id, producto_id) REFERENCES producto (tenant_id, id),
  FOREIGN KEY (tenant_id, sugerir_producto_id) REFERENCES producto (tenant_id, id)
);

CREATE TABLE auditoria (
  id           BIGINT GENERATED ALWAYS AS IDENTITY,
  creado_en    TIMESTAMPTZ NOT NULL DEFAULT now(),
  tenant_id    BIGINT NOT NULL,
  local_id     BIGINT,
  usuario_id   BIGINT,
  dispositivo_id UUID,
  accion       TEXT NOT NULL,
  objeto_tipo  TEXT,
  objeto_id    TEXT,
  detalle      JSONB,
  ip           INET,
  PRIMARY KEY (id, creado_en)
) PARTITION BY RANGE (creado_en);
CREATE INDEX ix_auditoria ON auditoria (tenant_id, creado_en);
CREATE TABLE auditoria_default PARTITION OF auditoria DEFAULT;
CREATE TABLE auditoria_2026_12 PARTITION OF auditoria FOR VALUES FROM ('2026-12-01') TO ('2027-01-01');
CREATE TABLE auditoria_2027_01 PARTITION OF auditoria FOR VALUES FROM ('2027-01-01') TO ('2027-02-01');

CREATE FUNCTION auditoria_inmutable() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  RAISE EXCEPTION 'La bitácora es append-only: % no permitido', TG_OP;
END $$;
CREATE TRIGGER tg_auditoria_inmutable BEFORE UPDATE OR DELETE ON auditoria
  FOR EACH ROW EXECUTE FUNCTION auditoria_inmutable();

CREATE TRIGGER tg_auditoria_sin_vaciar BEFORE TRUNCATE ON auditoria
  FOR EACH STATEMENT EXECUTE FUNCTION auditoria_inmutable();
CREATE TRIGGER tg_auditoria_sin_vaciar BEFORE TRUNCATE ON auditoria_default
  FOR EACH STATEMENT EXECUTE FUNCTION auditoria_inmutable();
CREATE TRIGGER tg_auditoria_sin_vaciar BEFORE TRUNCATE ON auditoria_2026_12
  FOR EACH STATEMENT EXECUTE FUNCTION auditoria_inmutable();
CREATE TRIGGER tg_auditoria_sin_vaciar BEFORE TRUNCATE ON auditoria_2027_01
  FOR EACH STATEMENT EXECUTE FUNCTION auditoria_inmutable();

CREATE TABLE resumen_venta_dia (
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  local_id        BIGINT NOT NULL,
  dia_operativo   DATE   NOT NULL,
  canal           TEXT   NOT NULL,
  cuentas         INTEGER NOT NULL,
  venta_neta_cent BIGINT NOT NULL,
  costo_cent      BIGINT NOT NULL,
  recargo_cent    BIGINT NOT NULL,
  propina_cent    BIGINT NOT NULL,
  PRIMARY KEY (tenant_id, local_id, dia_operativo, canal),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id)
);

CREATE TABLE resumen_producto_dia (
  tenant_id       BIGINT NOT NULL REFERENCES empresa(id),
  local_id        BIGINT NOT NULL,
  dia_operativo   DATE   NOT NULL,
  producto_id     BIGINT NOT NULL,
  unidades_mil    BIGINT NOT NULL,
  venta_neta_cent BIGINT NOT NULL,
  costo_cent      BIGINT NOT NULL,
  PRIMARY KEY (tenant_id, local_id, dia_operativo, producto_id),
  FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id)
);

CREATE TABLE prospecto (
  id              BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  nombre          TEXT NOT NULL,
  local_nombre    TEXT,
  telefono        TEXT NOT NULL,
  correo          TEXT,
  locales         TEXT,
  tipo_negocio    TEXT,
  sistema_actual  TEXT,
  mensaje         TEXT,
  origen          TEXT NOT NULL,
  consentimiento_contacto  BOOLEAN NOT NULL,
  consentimiento_marketing BOOLEAN NOT NULL DEFAULT false,
  estado          TEXT NOT NULL DEFAULT 'nuevo' CHECK (estado IN ('nuevo','contactado','demo','cliente','perdido')),
  motivo_perdida  TEXT CHECK (estado <> 'perdido' OR motivo_perdida IS NOT NULL),
  palabras_cliente TEXT,
  plan_interes    TEXT CHECK (plan_interes IN ('mostrador','local','cadena')),
  pagina_origen   TEXT,
  proximo_contacto DATE,
  enviado_crm_en  TIMESTAMPTZ,
  creado_en       TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE prospecto_nota (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  prospecto_id  BIGINT NOT NULL REFERENCES prospecto(id),
  autor         TEXT NOT NULL,
  texto         TEXT NOT NULL,
  estado_nuevo  TEXT,
  creado_en     TIMESTAMPTZ NOT NULL DEFAULT now()
);
CREATE INDEX ix_prospecto_nota ON prospecto_nota (prospecto_id, creado_en);

CREATE TABLE alerta_local (
  id            BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  empresa_id    BIGINT NOT NULL REFERENCES empresa(id),
  local_id      BIGINT NOT NULL REFERENCES local(id),
  tipo          TEXT NOT NULL CHECK (tipo IN ('sin_facturar_3_dias','rechazos_sunat','cola_atrasada')),
  detectada_en  TIMESTAMPTZ NOT NULL DEFAULT now(),
  atendida_en   TIMESTAMPTZ,
  nota          TEXT
);

DO $$
DECLARE t record;
BEGIN
  FOR t IN
    SELECT c.relname
    FROM pg_class c
    JOIN pg_attribute a ON a.attrelid = c.oid AND a.attname = 'tenant_id' AND NOT a.attisdropped
    WHERE c.relnamespace = 'public'::regnamespace AND c.relkind IN ('r','p') AND NOT c.relispartition
  LOOP
    EXECUTE format('ALTER TABLE %I ENABLE ROW LEVEL SECURITY', t.relname);
    EXECUTE format('ALTER TABLE %I FORCE ROW LEVEL SECURITY', t.relname);
    EXECUTE format($p$CREATE POLICY aislamiento_tenant ON %I
                    USING (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint)
                    WITH CHECK (tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint)$p$, t.relname);
  END LOOP;
END $$;

ALTER TABLE empresa ENABLE ROW LEVEL SECURITY;
CREATE POLICY aislamiento_empresa ON empresa
  USING (id = nullif(current_setting('app.tenant_id', true), '')::bigint)
  WITH CHECK (id = nullif(current_setting('app.tenant_id', true), '')::bigint);

CREATE FUNCTION tenants_existentes() RETURNS SETOF bigint
  LANGUAGE sql STABLE SECURITY DEFINER SET search_path = pg_catalog, public
  AS $$ SELECT id FROM public.empresa ORDER BY id $$;
REVOKE EXECUTE ON FUNCTION tenants_existentes() FROM PUBLIC;

INSERT INTO tasa_impuesto (regimen, vigente_desde, vigente_hasta, tasa_bp, fuente) VALUES
  ('general',          '2000-01-01', NULL,         1800, 'IGV 16% + IPM 2%'),
  ('restaurante_mype', '2026-01-01', '2026-12-31', 1050, 'Ley 32219: IGV 8% + IPM 2.5% (orientación SUNAT 2026)'),
  ('restaurante_mype', '2027-01-01', '2027-12-31', 1500, 'Ley 32219: IGV 12% + IPM 3% (por confirmar)'),
  ('restaurante_mype', '2028-01-01', NULL,         1800, 'Fin de la tasa especial (por confirmar)');
INSERT INTO tasa_impuesto (regimen, vigente_desde, monto_unidad_cent, fuente) VALUES
  ('icbper', '2023-01-01', 50, 'Ley 30884: S/ 0.50 por bolsa desde 2023 (por confirmar)');

INSERT INTO capacidad (codigo, grupo, descripcion, sensible) VALUES
  ('mesa.abrir','venta','Abrir mesa',false),
  ('pedido.tomar','venta','Tomar pedido',false),
  ('comanda.enviar','venta','Enviar comanda',false),
  ('cuenta.dividir','venta','Dividir cuenta',false),
  ('cuenta.unir','venta','Unir mesas',false),
  ('cuenta.transferir','venta','Transferir cuenta',false),
  ('venta.cobrar','venta','Cobrar',false),
  ('precuenta.imprimir','venta','Imprimir precuenta',false),
  ('item.anular_enviado','sensible','Anular ítem enviado a cocina',true),
  ('descuento.sobre_tope','sensible','Descuento sobre el tope del rol',true),
  ('cajon.abrir_sin_venta','sensible','Abrir cajón sin venta',true),
  ('precio.modificar_en_venta','sensible','Modificar precio en la venta',true),
  ('turno.cerrar_con_faltante','sensible','Cerrar turno con faltante sobre el tope',true),
  ('comprobante.anular','sensible','Anular comprobante (nota o baja)',true),
  ('cortesia.aplicar','sensible','Cortesía sobre el tope',true),
  ('turno.abrir','caja','Abrir turno',false),
  ('turno.cerrar','caja','Cerrar turno',false),
  ('caja.movimiento','caja','Ingresos y egresos de caja',false),
  ('catalogo.editar','catalogo','Editar catálogo',false),
  ('precio.editar','catalogo','Editar precios',false),
  ('agotado.marcar','catalogo','Marcar agotado',false),
  ('receta.ver','recetas','Ver receta',false),
  ('receta.ver_costo','recetas','Ver costo de receta',true),
  ('receta.editar','recetas','Editar receta',false),
  ('receta.exportar','recetas','Exportar receta',true),
  ('inventario.mover','inventario','Registrar movimientos',false),
  ('inventario.contar','inventario','Conteo físico',false),
  ('compra.registrar','inventario','Registrar compras',false),
  ('personal.programar','personal','Programar turnos',true),
  ('propina.liquidar','personal','Liquidar propinas',false),
  ('recargo.liquidar','personal','Liquidar recargo al consumo',false),
  ('reporte.operativo','reportes','Reportes operativos',false),
  ('reporte.financiero','reportes','Reportes financieros',true),
  ('usuario.gestionar','admin','Gestionar usuarios',true),
  ('rol.gestionar','admin','Gestionar roles',true),
  ('dispositivo.registrar','admin','Registrar dispositivos y traspasos',true),
  ('configuracion.editar','admin','Editar configuración',true),
  ('datos.exportar','admin','Exportar datos',true),
  ('cadena.comparar','cadena','Comparar locales',false),
  ('franquicia.gestionar','cadena','Gestionar franquicias',true),
  ('cocina_central.gestionar','cadena','Gestionar cocina central',false);

INSERT INTO alergeno (codigo, nombre) VALUES
  ('gluten','Gluten'),('crustaceos','Crustáceos'),('huevo','Huevo'),('pescado','Pescado'),
  ('mani','Maní'),('soya','Soya'),('lacteos','Lácteos'),('frutos_secos','Frutos secos'),
  ('apio','Apio'),('mostaza','Mostaza'),('sesamo','Sésamo'),('sulfitos','Sulfitos'),
  ('moluscos','Moluscos'),('altramuces','Altramuces');
