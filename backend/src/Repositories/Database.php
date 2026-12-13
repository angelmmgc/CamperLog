<?php

declare(strict_types=1);

namespace CamperLog\Repositories;

use CamperLog\Config\Config;
use PDO;
use Throwable;

/**
 * Factoría de la conexión PDO — una sola conexión perezosa por proceso.
 *
 * Lee la configuración de backend/.env mediante Config (§2 AGENTS.md).
 * Todas las capas de datos obtienen la conexión desde aquí: ningún otro
 * fichero debe instanciar PDO directamente.
 */
final class Database
{
    private static ?PDO $connection = null;

    private function __construct()
    {
    }

    /**
     * Devuelve la conexión PDO compartida, creándola en la primera llamada.
     *
     * @throws Throwable si la conexión falla (el detalle va a error_log en
     *                   index.php; jamás se devuelve al cliente).
     */
    public static function connection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            Config::get('DB_HOST', '127.0.0.1'),
            Config::get('DB_PORT', '5432'),
            Config::get('DB_NAME', 'camperlog')
        );

        try {
            self::$connection = new PDO(
                $dsn,
                Config::get('DB_USER'),
                Config::get('DB_PASSWORD'),
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_STRINGIFY_FETCHES  => false,
                ]
            );

            // Las tablas viven en el esquema `camperlog` (no en `public`):
            // se alinea el search_path una sola vez para que todas las
            // consultas puedan escribirse en forma simple (FROM usuarios).
            // Cadena estática, sin interpolación de valores → no es una
            // consulta concatenada (§4 AGENTS.md).
            self::$connection->exec('SET search_path TO camperlog, public');
        } catch (Throwable $e) {
            error_log('[Database] ' . $e->getMessage());
            self::$connection = null;
            throw $e;
        }

        return self::$connection;
    }

    /**
     * Descarta la conexión actual (solo para tests: forzar una reconexión).
     */
    public static function reset(): void
    {
        self::$connection = null;
    }
}
