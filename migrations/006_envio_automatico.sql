-- Empresas que reciben los leads en cuanto llegan, sin que el titular pulse nada, y en más de un buzón.
ALTER TABLE profesionales ADD COLUMN emails_extra TEXT NOT NULL DEFAULT '';
ALTER TABLE profesionales ADD COLUMN envio_automatico INTEGER NOT NULL DEFAULT 0;
