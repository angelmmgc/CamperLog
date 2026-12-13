<?php

declare(strict_types=1);

namespace CamperLog\Repositories;

/**
 * Acceso a datos de `mantenimientos`.
 *
 * Contrato: docs/api-contract.md §4 — recurso `maintenance`.
 * `estado` tiene CHECK ('Pendiente', 'Hecho') y `tipo` es texto libre
 * (§2 de docs/estado.md: los CHECK son la fuente de verdad de las 3 capas).
 * Un estado fuera del conjunto lanza SQLSTATE 23514 → Service → 400.
 */
final class MaintenanceRepository extends Repository
{
    /** Columnas que `update()` acepta (whitelist anti-inyección). */
    private const UPDATABLE = ['vehiculo_id', 'tipo', 'fecha', 'km', 'estado', 'taller', 'coste', 'notas'];

    /** Estados válidos — misma lista que el CHECK de la BD (3 capas). */
    public const ESTADOS = ['Pendiente', 'Hecho'];

    private const COLUMNS = 'id, vehiculo_id, tipo, fecha, km::float8 AS km, estado, taller,
                             coste::float8 AS coste, notas';

    /**
     * Mantenimientos con filtros opcionales (vehículo y/o estado).
     * Orden: de la fecha más próxima (pendientes primero) a la más antigua.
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

        $sql = 'SELECT ' . self::COLUMNS . ' FROM mantenimientos'
             . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
             . ' ORDER BY fecha, id';

        return $this->all($sql, $params);
    }

    /**
     * Mantenimiento por id.
     *
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        return $this->one(
            'SELECT ' . self::COLUMNS . ' FROM mantenimientos WHERE id = ?',
            [$id]
        );
    }

    /**
     * Crea un mantenimiento y devuelve la fila creada.
     *
     * @param array<string, mixed> $data vehiculo_id, tipo, fecha, estado [+ km, taller, coste, notas]
     * @return array<string, mixed>|null
     */
    public function create(array $data): ?array
    {
        $row = $this->one(
            'INSERT INTO mantenimientos (vehiculo_id, tipo, fecha, km, estado, taller, coste, notas)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             RETURNING id',
            [
                $data['vehiculo_id'],
                $data['tipo'],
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
     * `setMaintenanceEstado` del frontend se resuelve con update(id, ['estado' => …]).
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
            'UPDATE mantenimientos SET ' . implode(', ', $sets) . ' WHERE id = ?',
            $params
        ) > 0;
    }

    /**
     * Elimina un mantenimiento. Devuelve false si no existía.
     */
    public function delete(int $id): bool
    {
        return $this->run('DELETE FROM mantenimientos WHERE id = ?', [$id]) > 0;
    }
}
