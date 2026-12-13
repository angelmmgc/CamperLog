<?php

declare(strict_types=1);

namespace CamperLog\Repositories;

/**
 * Acceso a datos de `averias`.
 *
 * Contrato: docs/api-contract.md §4 — recurso `breakdowns`.
 * `estado` tiene CHECK ('Abierta', 'Reparada') — fuente de verdad de las
 * 3 capas; un valor fuera del conjunto lanza SQLSTATE 23514 → 400.
 */
final class BreakdownRepository extends Repository
{
    /** Columnas que `update()` acepta (whitelist anti-inyección). */
    private const UPDATABLE = ['vehiculo_id', 'descripcion', 'fecha', 'km', 'estado', 'taller', 'coste', 'notas'];

    /** Estados válidos — misma lista que el CHECK de la BD (3 capas). */
    public const ESTADOS = ['Abierta', 'Reparada'];

    private const COLUMNS = 'id, vehiculo_id, descripcion, fecha, km::float8 AS km, estado, taller,
                             coste::float8 AS coste, notas';

    /**
     * Averías con filtros opcionales (vehículo y/o estado).
     * Orden: de la más reciente a la más antigua.
     *
     * @return list<array<string, mixed>>
     */
    public function findAll(?int $vehiculoId = null, ?string $estado = null): array
    {
        $where = [];
        $params = [];

        if ($vehiculoId !== null) {
            $where[] = 'vehiculo_id = ?';
            $params[] = $vehiculoId;
        }

        if ($estado !== null) {
            $where[] = 'estado = ?';
            $params[] = $estado;
        }

        $sql = 'SELECT ' . self::COLUMNS . ' FROM averias'
             . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
             . ' ORDER BY fecha DESC, id DESC';

        return $this->all($sql, $params);
    }

    /**
     * Avería por id.
     *
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        return $this->one(
            'SELECT ' . self::COLUMNS . ' FROM averias WHERE id = ?',
            [$id]
        );
    }

    /**
     * Crea una avería y devuelve la fila creada.
     *
     * @param array<string, mixed> $data vehiculo_id, descripcion, fecha, estado [+ km, taller, coste, notas]
     * @return array<string, mixed>|null
     */
    public function create(array $data): ?array
    {
        $row = $this->one(
            'INSERT INTO averias (vehiculo_id, descripcion, fecha, km, estado, taller, coste, notas)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             RETURNING id',
            [
                $data['vehiculo_id'],
                $data['descripcion'],
                $data['fecha'],
                $data['km'] ?? null,
                $data['estado'],
                $data['taller'] ?? null,
                $data['coste'] ?? null,
                $data['notas'] ?? null,
            ]
        );

        return $row === null ? null : $this->findById((int) $row['id']);
    }

    /**
     * Actualiza solo las columnas presentes en $fields (whitelist).
     * `setBreakdownEstado` del frontend se resuelve con update(id, ['estado' => …]).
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
            'UPDATE averias SET ' . implode(', ', $sets) . ' WHERE id = ?',
            $params
        ) > 0;
    }

    /**
     * Elimina una avería. Devuelve false si no existía.
     */
    public function delete(int $id): bool
    {
        return $this->run('DELETE FROM averias WHERE id = ?', [$id]) > 0;
    }
}
