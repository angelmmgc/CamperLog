<?php

declare(strict_types=1);

namespace CamperLog\Repositories;

/**
 * Acceso a datos de `gastos`.
 *
 * Contrato: docs/api-contract.md §4 — recurso `expenses`.
 * El listado admite filtros por viaje y categoría (query string del endpoint
 * GET /expenses?tripId=…): los filtros son estáticos y los valores siempre
 * viajan en $params — nunca se concatenan (§4 AGENTS.md).
 *
 * `categoria` tiene CHECK en la BD ('Combustible', 'Camping', 'Peajes',
 * 'Comida', 'Supermercado', 'Otros'): un valor fuera de ese conjunto lanza
 * SQLSTATE 23514 y el Service lo traduce a 400 VALIDATION_ERROR.
 */
final class ExpenseRepository extends Repository
{
    /** Columnas que `update()` acepta modificar (whitelist anti-inyección). */
    private const UPDATABLE = ['viaje_id', 'categoria', 'importe', 'fecha', 'nota'];

    /** Categorías válidas — la misma lista que el CHECK de la BD (3 capas). */
    public const CATEGORIES = ['Combustible', 'Camping', 'Peajes', 'Comida', 'Supermercado', 'Otros'];

    private const COLUMNS = 'id, viaje_id, categoria, importe::float8 AS importe, fecha, nota';

    /**
     * Gastos con filtros opcionales. Orden: del más reciente al más antiguo.
     *
     * @return list<array<string, mixed>>
     */
    public function findAll(?int $viajeId = null, ?string $categoria = null): array
    {
        $where = [];
        $params = [];

        if ($viajeId !== null) {
            $where[] = 'viaje_id = ?';
            $params[] = $viajeId;
        }

        if ($categoria !== null) {
            $where[] = 'categoria = ?';
            $params[] = $categoria;
        }

        $sql = 'SELECT ' . self::COLUMNS . ' FROM gastos'
             . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where))
             . ' ORDER BY fecha DESC, id DESC';

        return $this->all($sql, $params);
    }

    /**
     * Gasto por id.
     *
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        return $this->one(
            'SELECT ' . self::COLUMNS . ' FROM gastos WHERE id = ?',
            [$id]
        );
    }

    /**
     * Crea un gasto y devuelve la fila creada.
     *
     * @param array<string, mixed> $data viaje_id, categoria, importe, fecha [+ nota]
     * @return array<string, mixed>|null
     */
    public function create(array $data): ?array
    {
        $row = $this->one(
            'INSERT INTO gastos (viaje_id, categoria, importe, fecha, nota)
             VALUES (?, ?, ?, ?, ?)
             RETURNING id',
            [
                $data['viaje_id'],
                $data['categoria'],
                $data['importe'],
                $data['fecha'],
                $data['nota'] ?? null,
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
            'UPDATE gastos SET ' . implode(', ', $sets) . ' WHERE id = ?',
            $params
        ) > 0;
    }

    /**
     * Elimina un gasto. Devuelve false si no existía.
     */
    public function delete(int $id): bool
    {
        return $this->run('DELETE FROM gastos WHERE id = ?', [$id]) > 0;
    }
}
