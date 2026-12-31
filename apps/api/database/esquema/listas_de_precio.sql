CREATE UNIQUE INDEX ux_lista_precio_alcance ON lista_precio (tenant_id, local_id, canal) NULLS NOT DISTINCT;
