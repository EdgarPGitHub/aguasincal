-- Las cuatro webs de captación del equipo se dieron de alta como empresas normales. Marcadas como propias, el visitante
-- ve «Es un servicio del equipo de AguaSinCal» cuando se le proponen en lugar de otra empresa.
UPDATE profesionales SET origen = 'propia' WHERE slug IN (
    'descalcificadores-dt-terrassa',
    'descalcificadores-prom-martorell',
    'descalcificadores-pro-viladecans-viladecans',
    'sat-descalcificadores-esplugues-de-llobregat'
);
