<?php

declare(strict_types=1);

namespace CamperLog\Repositories;

/**
 * Acceso a datos de `vehiculos` (+ `documentos`, su hija).
 *
 * Contrato: docs/api-contract.md §4 — recurso `vehicle` y `documents`.
 * La maqueta asume un vehículo por usuario (GET /vehicle devuelve la ficha
 * del vehículo de la sesión): `findByUsuario()` devuelve el primero.
 * `DELETE vehiculo` propaga en cascada a sus documentos.
 */
final class VehicleRepository extends Repository
{
    /** Columnas que `update()` acepta en la ficha (whitelist anti-inyección). */
    private const UPDATABLE = ['marca', 'modelo', 'matricula', 'anio', 'dimensiones', 'mma', 'km_actual'];

    /** Columnas que `updateDocument()` acepta (whitelist). */
    private const DOC_UPDATABLE = ['nombre', 'tipo', 'vence', 'notas'];

    private const COLUMNS = 'id, usuario_id, marca, modelo, matricula, anio, dimensiones,
                             mma::float8 AS mma, km_actual::float8 AS km_actual';

    /**
     * Ficha del vehículo de un usuario (el primero, por id).
     *
     * @return array<string, mixed>|null
     */
    public function findByUsuario(int $usuarioId): ?array
    {
        return $this->one(
            'SELECT ' . self::COLUMNS . '
               FROM vehiculos
              WHERE usuario_id = ?
              ORDER BY id
              LIMIT 1',
            [$usuarioId]
        );
    }

    /**
     * Vehículo por id.
     *
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        return $this->one(
            'SELECT ' . self::COLUMNS . ' FROM vehiculos WHERE id = ?',
            [$id]
        );
    }

    /**
     * Crea un vehículo y devuelve la fila creada.
     *
     * @param array<string, mixed> $data usuario_id, marca, modelo, matricula, anio [+ dimensiones, mma, km_actual]
     * @return array<string, mixed>|null
     */
    public function create(array $data): ?array
    {
        $row = $this->one(
            'INSERT INTO vehiculos (usuario_id, marca, modelo, matricula, anio, dimensiones, mma, km_actual)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             RETURNING id',
            [
                $data['usuario_id'],
                $data['marca'],
                $data['modelo'],
                $data['matricula'],
                $data['anio'],
                $data['dimensiones'] ?? null,
                $data['mma'] ?? null,
                $data['km_actual'] ?? 0,
            ]
        );

        return $row === null ? null : $this->findById((int) $row['id']);
    }

    /**
     * Actualiza la ficha (solo columnas de la whitelist).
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
            'UPDATE vehiculos SET ' . implode(', ', $sets) . ' WHERE id = ?',
            $params
        ) > 0;
    }

    // ── Documentos (hijos del vehículo) ────────────────────────────────

    /**
     * Documentos de un vehículo, con los que vencen primero arriba.
     *
     * @return list<array<string, mixed>>
     */
    public function findDocuments(int $vehiculoId): array
    {
        return $this->all(
            'SELECT id, vehiculo_id, nombre, tipo, vence, notas
               FROM documentos
              WHERE vehiculo_id = ?
              ORDER BY vence IS NULL, vence, id',
            [$vehiculoId]
        );
    }

    /**
     * Documento por id.
     *
     * @return array<string, mixed>|null
     */
    public function findDocument(int $id): ?array
    {
        return $this->one(
            'SELECT id, vehiculo_id, nombre, tipo, vence, notas FROM documentos WHERE id = ?',
            [$id]
        );
    }

    /**
     * Añade un documento y lo devuelve. `vence` puede ser null (sin caducidad).
     *
     * @param array<string, mixed> $data nombre, tipo, [+ vence, notas]
     * @return array<string, mixed>|null
     */
    public function addDocument(int $vehiculoId, array $data): ?array
    {
        $row = $this->one(
            'INSERT INTO documentos (vehiculo_id, nombre, tipo, vence, notas)
             VALUES (?, ?, ?, ?, ?)
             RETURNING id',
            [
                $vehiculoId,
                $data['nombre'],
                $data['tipo'],
                $data['vence'] ?? null,
                $data['notas'] ?? null,
            ]
        );

        return $row === null ? null : $this->findDocument((int) $row['id']);
    }

    /**
     * Actualiza un documento (solo columnas de la whitelist).
     *
     * @param array<string, mixed> $fields
     */
    public function updateDocument(int $id, array $fields): bool
    {
        $sets = [];
        $params = [];

        foreach ($fields as $column => $value) {
            if (in_array($column, self::DOC_UPDATABLE, true)) {
                $sets[] = $column . ' = ?';
                $params[] = $value;
            }
        }

        if ($sets === []) {
            return false;
        }

        $params[] = $id;

        return $this->run(
            'UPDATE documentos SET ' . implode(', ', $sets) . ' WHERE id = ?',
            $params
        ) > 0;
    }

    /**
     * Elimina un documento. Devuelve false si no existía.
     */
    public function deleteDocument(int $id): bool
    {
        return $this->run('DELETE FROM documentos WHERE id = ?', [$id]) > 0;
    }
}
