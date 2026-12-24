-- Direcciones que tuvo una ficha antes de cambiarla: llevan a la actual (301) y no se reutilizan.
CREATE TABLE direcciones_antiguas (
    slug TEXT PRIMARY KEY,
    profesional_id INTEGER NOT NULL REFERENCES profesionales(id) ON DELETE CASCADE
);
