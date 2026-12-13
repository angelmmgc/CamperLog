<?php

declare(strict_types=1);

namespace CamperLog\Repositories;

/**
 * Acceso a datos de `viajes` (+ `rutas` y `posiciones_gps`, sus hijas).
 *
 * Contrato: docs/api-contract.md §4 — recursos `trips` y `routes`.
 * `DELETE viaje` propaga en cascada a rutas y posiciones (ON DELETE CASCADE
 * de la BD): el repo solo borra la fila de `viajes`.
 *
 * Nota: las columnas NUMERIC (km) se devuelven como float (::float8 en SQL)
 * porque PDO devuelve NUMERIC como string; el resto de tipos llegan listos
 * (fechas como 'YYYY-MM-DD').
 */
final class TripRepository extends Repository
{
    /** Columnas que `update()` acepta modificar (whitelist anti-inyección). */
    private const UPDATABLE = ['vehiculo_id', 'nombre', 'destino', 'inicio', 'fin', 'km', 'notas'];

    /** Proyección de un viaje con km como float. */
    private const COLUMNS = 'id, vehiculo_id, nombre, destino, inicio, fin, km::float8 AS km, finalizado, notas, creado';

    /**
     * Todos los viajes, del más reciente al más antiguo por fecha de inicio.
     *
     * @return list<array<string, mixed>>
     */
    public function findAll(): array
    {
        return $this->all(
            'SELECT ' . self::COLUMNS . '
               FROM viajes
              ORDER BY inicio DESC, id DESC'
        );
    }

    /**
     * Los N viajes creados más recientemente (GET /trips?recent=1).
     *
     * @return list<array<string, mixed>>
     */
    public function findRecent(int $limit = 5): array
    {
        return $this->all(
            'SELECT ' . self::COLUMNS . '
               FROM viajes
              ORDER BY creado DESC, id DESC
              LIMIT ?',
            [$limit]
        );
    }

    /**
     * Viaje por id, sin rutas ni posiciones (el Service las compone).
     *
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        return $this->one(
            'SELECT ' . self::COLUMNS . ' FROM viajes WHERE id = ?',
            [$id]
        );
    }

    /**
     * Crea un viaje y devuelve la fila creada.
     * `fin`, `km` y `notas` son opcionales (km tiene DEFAULT 0 en la BD).
     *
     * @param array<string, mixed> $data vehiculo_id, nombre, destino, inicio [+ fin, km, notas]
     * @return array<string, mixed>|null
     */
    public function create(array $data): ?array
    {
        $row = $this->one(
            'INSERT INTO viajes (vehiculo_id, nombre, destino, inicio, fin, km, notas)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             RETURNING id',
            [
                $data['vehiculo_id'],
                $data['nombre'],
                $data['destino'],
                $data['inicio'],
                $data['fin'] ?? null,
                $data['km'] ?? 0,
                $data['notas'] ?? null,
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
            'UPDATE viajes SET ' . implode(', ', $sets) . ' WHERE id = ?',
            $params
        ) > 0;
    }

    /**
     * Marca el viaje como finalizado. Idempotente: si `fin` ya estaba
     * informada se conserva; si no, se pone la fecha actual — pero nunca
     * anterior a `inicio` (chk_viaje_fechas: fin >= inicio; GREATEST lo
     * garantiza aunque el viaje empiece en el futuro).
     * Devuelve false si el viaje no existe.
     */
    public function finalize(int $id): bool
    {
        return $this->run(
            'UPDATE viajes
                SET finalizado = TRUE,
                    fin = COALESCE(fin, GREATEST(CURRENT_DATE, inicio))
              WHERE id = ?',
            [$id]
        ) > 0;
    }

    /**
     * Elimina un viaje (las rutas e posiciones caen en cascada).
     * Devuelve false si no existía.
     */
    public function delete(int $id): bool
    {
        return $this->run('DELETE FROM viajes WHERE id = ?', [$id]) > 0;
    }

    // ── Rutas (hijas de viajes) ────────────────────────────────────────

    /**
     * Rutas de un viaje, ordenadas por fecha de inicio.
     *
     * @return list<array<string, mixed>>
     */
    public function findRoutes(int $viajeId): array
    {
        return $this->all(
            'SELECT id, viaje_id, inicio, fin, km::float8 AS km
               FROM rutas
              WHERE viaje_id = ?
              ORDER BY inicio, id',
            [$viajeId]
        );
    }

    /**
     * Añade una ruta a un viaje y la devuelve.
     *
     * @param array<string, mixed> $data inicio, fin, km
     * @return array<string, mixed>|null
     */
    public function addRoute(int $viajeId, array $data): ?array
    {
        $row = $this->one(
            'INSERT INTO rutas (viaje_id, inicio, fin, km)
             VALUES (?, ?, ?, ?)
             RETURNING id, viaje_id, inicio, fin, km::float8 AS km',
            [$viajeId, $data['inicio'], $data['fin'], $data['km']]
        );

        return $row;
    }

    /**
     * Elimina una ruta de un viaje. Devuelve false si la ruta no pertenece
     * a ese viaje o no existe (el Service lo traduce a 404).
     */
    public function deleteRoute(int $viajeId, int $rutaId): bool
    {
        return $this->run(
            'DELETE FROM rutas WHERE id = ? AND viaje_id = ?',
            [$rutaId, $viajeId]
        ) > 0;
    }

    /**
     * Posiciones GPS de una ruta (track points), en orden temporal.
     *
     * @return list<array<string, mixed>>
     */
    public function findPositions(int $rutaId): array
    {
        return $this->all(
            'SELECT ruta_id, marca_tiempo,
                    latitud::float8 AS latitud,
                    longitud::float8 AS longitud,
                    precision_m::float8 AS precision_m
               FROM posiciones_gps
              WHERE ruta_id = ?
              ORDER BY marca_tiempo',
            [$rutaId]
        );
    }
}
