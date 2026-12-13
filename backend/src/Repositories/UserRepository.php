<?php

declare(strict_types=1);

namespace CamperLog\Repositories;

/**
 * Acceso a datos de `usuarios` (+ JOIN a `roles` para el nombre del rol).
 *
 * Contrato: docs/api-contract.md §4 — recurso `users`.
 * Nota de seguridad: `password_hash` solo se selecciona en `findByEmail()`
 * (lo necesita el login). El resto de lecturas nunca lo devuelven, de modo
 * que ningún Service pueda filtrarlo por accidente.
 */
final class UserRepository extends Repository
{
    /** Columnas que `update()` acepta modificar (whitelist anti-inyección). */
    private const UPDATABLE = ['rol_id', 'nombre', 'email', 'password_hash', 'estado'];

    /** Proyección pública: todo salvo el hash de contraseña. */
    private const PUBLIC_COLUMNS = 'u.id, u.rol_id, r.nombre AS rol, u.nombre, u.email, u.created_at, u.estado';

    /**
     * Usuario por correo con su hash — exclusivo del login.
     *
     * @return array<string, mixed>|null
     */
    public function findByEmail(string $email): ?array
    {
        return $this->one(
            'SELECT ' . self::PUBLIC_COLUMNS . ', u.password_hash
               FROM usuarios u
               INNER JOIN roles r ON r.id = u.rol_id
              WHERE u.email = ?',
            [$email]
        );
    }

    /**
     * Usuario por id, sin hash de contraseña.
     *
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        return $this->one(
            'SELECT ' . self::PUBLIC_COLUMNS . '
               FROM usuarios u
               INNER JOIN roles r ON r.id = u.rol_id
              WHERE u.id = ?',
            [$id]
        );
    }

    /**
     * Todos los usuarios, sin hash de contraseña.
     *
     * @return list<array<string, mixed>>
     */
    public function findAll(): array
    {
        return $this->all(
            'SELECT ' . self::PUBLIC_COLUMNS . '
               FROM usuarios u
               INNER JOIN roles r ON r.id = u.rol_id
              ORDER BY u.id'
        );
    }

    /**
     * Crea un usuario y devuelve la fila creada (sin hash).
     *
     * `estado` usa el DEFAULT de la BD ('Activo'). Si el correo ya existe,
     * PostgreSQL lanza una violación de unicidad (SQLSTATE 23xxx): el Service
     * la traduce a 409 CONFLICT.
     *
     * @param array<string, mixed> $data rol_id, nombre, email, password_hash
     * @return array<string, mixed>|null
     */
    public function create(array $data): ?array
    {
        $id = $this->one(
            'INSERT INTO usuarios (rol_id, nombre, email, password_hash)
             VALUES (?, ?, ?, ?)
             RETURNING id',
            [
                $data['rol_id'],
                $data['nombre'],
                $data['email'],
                $data['password_hash'],
            ]
        );

        return $id === null ? null : $this->findById((int) $id['id']);
    }

    /**
     * Actualiza solo las columnas presentes en $fields (whitelist).
     * Devuelve false si no hay nada que actualizar o la fila no existe.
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
            'UPDATE usuarios SET ' . implode(', ', $sets) . ' WHERE id = ?',
            $params
        ) > 0;
    }

    /**
     * Elimina un usuario. Devuelve false si no existía.
     * Si tiene vehículos/viajes asociados, la BD restringe el borrado
     * (ON DELETE RESTRICT) y lanza SQLSTATE 23503: sube al Service, que la
     * traduce a 409 CONFLICT (no se devuelve false, eso sería un 404).
     */
    public function delete(int $id): bool
    {
        return $this->run('DELETE FROM usuarios WHERE id = ?', [$id]) > 0;
    }
}
