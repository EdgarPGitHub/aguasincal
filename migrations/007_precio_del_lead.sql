-- Precio de cada lead cuando se envió: si después cambia el de la empresa, los meses ya facturados no se mueven.
-- NULL = la empresa no tenía precio puesto; se usa el actual de su ficha.
ALTER TABLE leads ADD COLUMN precio REAL;
