<?php

declare(strict_types=1);

namespace CamperLog\Repositories;

use PDO;
use Throwable;

/**
 * Base común de todos los repositorios.
 *
 * Reglas (§4 AGENTS.md):
 *  - Solo consultas **preparadas**: los valores viajan siempre en $params.
 *  - El repositorio no conoce HTTP ni lanza HttpException: devuelve datos
 *    o `null` / `false`; la traducción a códigos de estado la hace el Service.
 *  - Nombres de método en inglés, mensajes y documentación en español.
 */
abstract class Repository
{
    protected PDO $db;

    public function __construct(?PDO $db = null)
    {
        // Inyección opcional para tests; en producción, la conexión única.
        $this->db = $db ?? Database::connection();
    }

    /**
     * Ejecuta una consulta preparada y devuelve la primera fila (o null).
     *
     * @param array<string|int, mixed> $params valores enlazados al placeholder
     */
    protected function one(string $sql, array $params = []): ?array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Ejecuta una consulta preparada y devuelve todas las filas.
     *
     * @param array<string|int, mixed> $params
     * @return list<array<string, mixed>>
     */
    protected function all(string $sql, array $params = []): array
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll();
    }

    /**
     * Ejecuta una consulta preparada (INSERT/UPDATE/DELETE) y devuelve
     * el número de filas afectadas.
     *
     * @param array<string|int, mixed> $params
     */
    protected function run(string $sql, array $params = []): int
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        return $statement->rowCount();
    }

    /**
     * Ejecuta $fn dentro de una transacción: commit si termina bien,
     * rollBack si lanza cualquier excepción.
     *
     * @template T
     * @param callable(PDO): T $fn
     * @return T
     */
    protected function transaction(callable $fn): mixed
    {
        $this->db->beginTransaction();

        try {
            $result = $fn($this->db);
            $this->db->commit();

            return $result;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
