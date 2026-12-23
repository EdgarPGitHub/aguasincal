-- Enlace al perfil de Google de la empresa: en las destacadas sale el botón «Reseñas en Google».
-- Solo se guarda el enlace: las condiciones de Google no permiten guardar la nota ni el número de reseñas.
ALTER TABLE profesionales ADD COLUMN google_url TEXT NOT NULL DEFAULT '';
