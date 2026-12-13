<?php

declare(strict_types=1);

namespace CamperLog\Repositories;

/**
 * Acceso a datos de `incidencias` — los "tickets" del frontend.
 *
 * Contrato: docs/api-contract.md §4 — recurso `incidencias`
 * (naming: la BD manda, `services.js` hará de traductor — §4 de api-contract).
 * CHECK de la BD: estado ('Abierta', 'En curso', 'Resuelta') y
 * prioridad ('Alta', 'Media', 'Baja') → SQLSTATE 23514 si se sale.
 * No hay DELETE en el contrato: solo GET / POST / PATCH.
 */
final class IncidenceRepository extends Repository
{
    /** Columnas que `update()` acepta (whitelist anti-inyección). */
    private const UPDATABLE = ['titulo', 'descripcion', 'estado', 'prioridad'];

    /** Valores CHECK — misma lista que la BD (3 capas). */
    public const ESTADOS = ['Abierta', 'En curso', 'Resuelta'];
    public const PRIORIDADES = ['Alta', 'Media', 'Baja'];

    private const COLUMNS = 'id, usuario_id, titulo, descripcion, estado, prioridad, creado';

    /**
     * Incidencias con filtros opcionales (usuario y/o estado).
     * El panel de administración las ve todas (sin filtro de usuario).
     * Orden: de la más reciente a la más antigua.
     *
     * @return list<array<string, mixed>>
     */
    public function findAll(?int $usuarioId = null, ?string $estado = null): array
    {
        $where = [];
        $params = [];

        if ($usuarioId !== null) {
            $where[] = 'usuario_id = ?';
            $params[] = $usuarioId;
        }

        if ($estado !== null) {
            $where[] = 'estado = ?';
            $params[] = $estado;
        }

        $sql = 'SELECT ' . self::COLUMNS . ' FROM incidencias'
             . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
             . ' ORDER BY creado DESC, id DESC';

        return $this->all($sql, $params);
    }

    /**
     * Incidencia por id.
     *
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        return $this->one(
            'SELECT ' . self::COLUMNS . ' FROM incidencias WHERE id = ?',
            [$id]
        );
    }

    /**
     * Crea una incidencia (ticket) y devuelve la fila creada.
     * `estado` y `prioridad` son obligatorios: los valida el CHECK de la BD.
     *
     * @param array<string, mixed> $data usuario_id, titulo, estado, prioridad [+ descripcion]
     * @return array<string, mixed>|null
     */
    public function create(array $data): ?array
    {
        $row = $this->one(
            'INSERT INTO incidencias (usuario_id, titulo, descripcion, estado, prioridad)
             VALUES (?, ?, ?, ?, ?)
             RETURNING id',
            [
                $data['usuario_id'],
                $data['titulo'],
                $data['descripcion'] ?? null,
                $data['estado'],
                $data['prioridad'],
            ]
        );

        return $row === null ? null : $this->findById((int) $row['id']);
    }

    /**
     * Actualiza solo las columnas presentes en $fields (whitelist).
     *
     * @param array<string, mixed> $fields
     */
    public function update(int $id, array $fields): bool
    {
        $sets = [];
        $params = [];

        foreach ($fields as $column => $value) {
            if (in_array($column, self::UPDATABLE, true)) {
                $sets[] = $column . ' = ?';
                $params[] = $value;
            }
        }

        if ($sets === []) {
            return false;
        }

        $params[] = $id;

        return $this->run(
            'UPDATE incidencias SET ' . implode(', ', $sets) . ' WHERE id = ?',
            $params
        ) > 0;
    }
}
