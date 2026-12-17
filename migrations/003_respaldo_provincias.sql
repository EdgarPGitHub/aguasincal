-- Ficha de respaldo: provincias enteras (códigos INE separados por comas, p. ej. 08,17,25,43) donde una ficha
-- destacada sale también fuera de su radio, pero solo en los municipios sin otra destacada. Vacío = solo su radio.
ALTER TABLE profesionales ADD COLUMN provincias TEXT NOT NULL DEFAULT '';
