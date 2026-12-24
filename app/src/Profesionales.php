<?php
declare(strict_types=1);

namespace AguaSinCal;

use PDO;

final class Profesionales
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function obtener(int $id): ?array
    {
        $st = $this->db->prepare('SELECT * FROM profesionales WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    /** @return list<array> */
    public function todos(bool $soloActivos = false): array
    {
        $sql = 'SELECT * FROM profesionales' . ($soloActivos ? ' WHERE activo = 1' : '') . ' ORDER BY activo DESC, nombre_comercial';
        return $this->db->query($sql)->fetchAll();
    }

    /** Todos los emails que reciben sus leads: el principal y los demás. @return list<string> */
    public static function emails(array $profesional): array
    {
        $todos = array_merge([(string) $profesional['email']], preg_split('/[\s,;]+/', (string) ($profesional['emails_extra'] ?? '')) ?: []);
        return array_values(array_unique(array_filter(array_map(fn ($e) => mb_strtolower(trim($e)), $todos))));
    }

    /** Valida y normaliza los datos del formulario del panel. @return array{0: array, 1: array<string,string>} */
    public static function validar(array $in): array
    {
        $datos = [
            'nombre_comercial' => trim((string) ($in['nombre_comercial'] ?? '')),
            'razon_social' => trim((string) ($in['razon_social'] ?? '')),
            'email' => trim((string) ($in['email'] ?? '')),
            'whatsapp' => preg_replace('/\D+/', '', (string) ($in['whatsapp'] ?? '')),
            'precio_lead' => (float) str_replace(',', '.', (string) ($in['precio_lead'] ?? '0')),
            'notas' => trim((string) ($in['notas'] ?? '')),
            'activo' => !empty($in['activo']) ? 1 : 0,
            'emails_extra' => implode(', ', preg_split('/[\s,;]+/', is_string($in['emails_extra'] ?? null) ? $in['emails_extra'] : '', -1, PREG_SPLIT_NO_EMPTY) ?: []),
            'envio_automatico' => !empty($in['envio_automatico']) ? 1 : 0,
        ];
        $errores = [];
        if ($datos['nombre_comercial'] === '' || mb_strlen($datos['nombre_comercial']) > 120) {
            $errores['nombre_comercial'] = 'Indica el nombre comercial.';
        }
        if ($datos['email'] !== '' && !filter_var($datos['email'], FILTER_VALIDATE_EMAIL)) {
            $errores['email'] = 'El email no es válido.';
        }
        $extra = $datos['emails_extra'] === '' ? [] : explode(', ', $datos['emails_extra']);
        if (count($extra) > 5 || array_filter($extra, fn ($e) => !filter_var($e, FILTER_VALIDATE_EMAIL))) {
            $errores['emails_extra'] = 'Escribe hasta 5 emails válidos, separados por comas.';
        }
        if ($datos['envio_automatico'] && $datos['email'] === '') {
            $errores['email'] = 'Para el envío automático hace falta un email.';
        }
        if ($datos['whatsapp'] !== '' && !preg_match('/^\d{9,15}$/', $datos['whatsapp'])) {
            $errores['whatsapp'] = 'Escribe el número con prefijo de país, por ejemplo 34600000000.';
        }
        if ($datos['precio_lead'] < 0) {
            $errores['precio_lead'] = 'El precio no puede ser negativo.';
        }
        return [$datos, $errores];
    }

    public function guardar(?int $id, array $datos): int
    {
        $datos += ['emails_extra' => '', 'envio_automatico' => 0];
        if ($id === null) {
            $st = $this->db->prepare('INSERT INTO profesionales (nombre_comercial, razon_social, email, whatsapp, precio_lead, notas, activo, emails_extra, envio_automatico, creado)
                VALUES (:nombre_comercial, :razon_social, :email, :whatsapp, :precio_lead, :notas, :activo, :emails_extra, :envio_automatico, :creado)');
            $st->execute($datos + ['creado' => Db::ahora()]);
            return (int) $this->db->lastInsertId();
        }
        $st = $this->db->prepare('UPDATE profesionales SET nombre_comercial = :nombre_comercial, razon_social = :razon_social,
            email = :email, whatsapp = :whatsapp, precio_lead = :precio_lead, notas = :notas, activo = :activo,
            emails_extra = :emails_extra, envio_automatico = :envio_automatico WHERE id = :id');
        $st->execute($datos + ['id' => $id]);
        return $id;
    }
}
