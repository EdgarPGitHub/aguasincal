-- Cuándo se avisó al titular de la solicitud. NULL = el correo no salió: se reintenta solo (ver Entregas).
ALTER TABLE leads ADD COLUMN avisado TEXT;
UPDATE leads SET avisado = creado;
