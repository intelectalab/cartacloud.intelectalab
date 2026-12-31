ALTER TABLE bandeja_revision
  ADD COLUMN nota TEXT,
  ADD CONSTRAINT ck_bandeja_resuelta CHECK (resuelto_por IS NULL OR resuelto_en IS NOT NULL AND btrim(coalesce(nota, '')) <> '');
CREATE INDEX ix_bandeja_local ON bandeja_revision (tenant_id, local_id, creado_en, id);

ALTER TABLE orden_compra
  ADD COLUMN entrega_en DATE,
  ADD COLUMN nota TEXT,
  ADD COLUMN cancelado_por BIGINT,
  ADD COLUMN cancelado_en TIMESTAMPTZ,
  ADD COLUMN cancelado_motivo TEXT,
  ADD CONSTRAINT ck_orden_cancelada CHECK (
    (estado = 'cancelada') = (cancelado_en IS NOT NULL) AND (cancelado_en IS NULL) = (cancelado_motivo IS NULL)
  ),
  ADD FOREIGN KEY (tenant_id, cancelado_por) REFERENCES usuario (tenant_id, id);
CREATE INDEX ix_orden_compra_local ON orden_compra (tenant_id, local_id, creado_en, id);

ALTER TABLE orden_compra_linea
  ADD COLUMN retirada_en TIMESTAMPTZ,
  ADD CONSTRAINT ck_orden_linea_cantidad CHECK (cantidad_compra_mil > 0),
  ADD CONSTRAINT ck_orden_linea_precio CHECK (precio_unit_cent >= 0);
CREATE UNIQUE INDEX ux_orden_linea_insumo ON orden_compra_linea (tenant_id, orden_compra_id, insumo_id) WHERE retirada_en IS NULL;

CREATE INDEX ix_recepcion_orden ON recepcion (tenant_id, orden_compra_id) WHERE orden_compra_id IS NOT NULL;
CREATE INDEX ix_recepcion_linea_recepcion ON recepcion_linea (tenant_id, recepcion_id);

ALTER TABLE cuenta_por_pagar
  ADD COLUMN local_id BIGINT NOT NULL,
  ADD COLUMN creado_en TIMESTAMPTZ NOT NULL DEFAULT now(),
  ADD FOREIGN KEY (tenant_id, local_id) REFERENCES local (tenant_id, id);
CREATE UNIQUE INDEX ux_cuenta_recepcion ON cuenta_por_pagar (tenant_id, recepcion_id) WHERE recepcion_id IS NOT NULL;
CREATE INDEX ix_cuenta_por_pagar_local ON cuenta_por_pagar (tenant_id, local_id, vence_en, id);

ALTER TABLE pago_proveedor
  ADD COLUMN registrado_por BIGINT NOT NULL,
  ADD COLUMN referencia TEXT,
  ADD COLUMN anulado_en TIMESTAMPTZ,
  ADD COLUMN anulado_por BIGINT,
  ADD COLUMN anulado_motivo TEXT,
  ADD COLUMN devolucion_movimiento_id UUID,
  ADD UNIQUE (tenant_id, id),
  ADD CONSTRAINT ck_pago_proveedor_forma CHECK (forma IN ('efectivo','tarjeta','yape','plin','transferencia')),
  ADD CONSTRAINT ck_pago_proveedor_caja CHECK (caja_movimiento_id IS NULL OR forma = 'efectivo'),
  ADD CONSTRAINT ck_pago_proveedor_anulado CHECK (
    (anulado_en IS NULL) = (anulado_motivo IS NULL) AND (anulado_en IS NULL) = (anulado_por IS NULL)
  ),
  ADD FOREIGN KEY (tenant_id, registrado_por) REFERENCES usuario (tenant_id, id),
  ADD FOREIGN KEY (tenant_id, anulado_por) REFERENCES usuario (tenant_id, id),
  ADD FOREIGN KEY (tenant_id, devolucion_movimiento_id) REFERENCES caja_movimiento (tenant_id, id);
CREATE INDEX ix_pago_proveedor_cuenta ON pago_proveedor (tenant_id, cuenta_por_pagar_id);

CREATE FUNCTION crear_particiones(meses integer) RETURNS TABLE (particion text, resultado text)
  LANGUAGE plpgsql SECURITY DEFINER SET search_path = pg_catalog, public SET timezone = 'UTC' SET lock_timeout = '5s'
  AS $$
DECLARE
  tabla text;
  columna text;
  mes date;
  ocupada boolean;
BEGIN
  IF meses NOT BETWEEN 1 AND 24 THEN
    RAISE EXCEPTION 'Indica entre 1 y 24 meses';
  END IF;
  FOR tabla, columna IN VALUES ('venta', 'dia_operativo'), ('movimiento_inventario', 'fecha'), ('auditoria', 'creado_en') LOOP
    FOR paso IN 0..meses LOOP
      mes := (date_trunc('month', now()) + make_interval(months => paso))::date;
      particion := tabla || to_char(mes, '_YYYY_MM');
      IF to_regclass('public.' || particion) IS NOT NULL THEN
        resultado := 'existente';
      ELSE
        EXECUTE format('SELECT EXISTS (SELECT FROM public.%I WHERE %I >= %L AND %I < %L)',
          tabla || '_default', columna, mes, columna, (mes + interval '1 month')::date) INTO ocupada;
        IF ocupada THEN
          resultado := 'con_datos';
        ELSE
          EXECUTE format('CREATE TABLE public.%I PARTITION OF public.%I FOR VALUES FROM (%L) TO (%L)',
            particion, tabla, mes, (mes + interval '1 month')::date);
          IF tabla = 'auditoria' THEN
            EXECUTE format('CREATE TRIGGER tg_auditoria_sin_vaciar BEFORE TRUNCATE ON public.%I
              FOR EACH STATEMENT EXECUTE FUNCTION public.auditoria_inmutable()', particion);
          END IF;
          resultado := 'creada';
        END IF;
      END IF;
      RETURN NEXT;
    END LOOP;
  END LOOP;
END $$;
REVOKE EXECUTE ON FUNCTION crear_particiones(integer) FROM PUBLIC;
