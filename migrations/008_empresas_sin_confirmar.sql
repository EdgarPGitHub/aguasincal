-- Solicitudes a una empresa que todavía no ha confirmado su email. No se le pasan los datos del cliente hasta que lo haga.
-- espera_empresa: '' (normal), 'esperando' (hay que avisarla) o 'vencida' (no confirmó a tiempo y no hay otra elegida).
ALTER TABLE leads ADD COLUMN espera_empresa TEXT NOT NULL DEFAULT '';
-- Empresa que el cliente ha aceptado para el caso de que la primera no confirme.
ALTER TABLE leads ADD COLUMN respaldo_id INTEGER REFERENCES profesionales(id);
-- Cuándo se le mandó el aviso a la empresa.
ALTER TABLE leads ADD COLUMN empresa_avisada TEXT;
