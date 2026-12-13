<?php

declare(strict_types=1);

/**
 * Tests de la capa de datos — script plano, SIN dependencias externas
 * (phpunit prohibido: §5.3 AGENTS.md). Se ejecuta contra la BD real con seed.
 *
 * Uso:  php tests/repositories.php      (desde backend/)
 *
 * Cobertura Bloque 1: Database · Repository (transaction) · UserRepository.
 * Todas las mutaciones se hacen dentro de transacciones con rollBack: la BD
 * queda intacta aunque el test falle por el medio.
 */

require __DIR__ . '/../vendor/autoload.php';

use CamperLog\Config\Config;
use CamperLog\Repositories\Database;
use CamperLog\Repositories\Repository;
use CamperLog\Repositories\UserRepository;

Config::load(__DIR__ . '/../.env');

/** Mini-arraigador de aserciones (sin globales: contador estático). */
final class T
{
    public static int $passed = 0;
    public static int $failed = 0;

    public static function check(string $label, bool $ok, string $detail = ''): void
    {
        if ($ok) {
            self::$passed++;
            echo "  ok   {$label}\n";
        } else {
            self::$failed++;
            echo "  FALLA {$label}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
        }
    }
}

// ── 1. Conexión ────────────────────────────────────────────────────────
echo "1. Database\n";

$pdo = Database::connection();
T::check('connection() devuelve PDO', $pdo instanceof PDO);
T::check('connection() reutiliza la misma instancia', Database::connection() === $pdo);

// ── 2. findByEmail (login) ─────────────────────────────────────────────
echo "2. UserRepository::findByEmail\n";

$repo = new UserRepository();
$angel = $repo->findByEmail('angel@example.com');

T::check('encuentra angel@example.com', $angel !== null);
T::check('incluye password_hash (lo necesita el login)', is_array($angel) && isset($angel['password_hash']));
T::check('JOIN de rol resuelto (administrador)', is_array($angel) && ($angel['rol'] ?? '') === 'administrador');
T::check(
    'el hash del seed verifica con password_verify',
    is_array($angel) && password_verify('CamperLog2026!', (string) $angel['password_hash'])
);
T::check('correo inexistente → null', $repo->findByEmail('no-existe@ejemplo.com') === null);

// ── 3. Lecturas públicas (nunca exponen el hash) ──────────────────────
echo "3. findById / findAll\n";

$u1 = $repo->findById(1);
T::check('findById(1) existe', $u1 !== null);
T::check('findById(1) NO trae password_hash', is_array($u1) && !array_key_exists('password_hash', $u1));

$all = $repo->findAll();
T::check('findAll devuelve ≥ 5 usuarios (seed)', count($all) >= 5, 'total: ' . count($all));
T::check('findAll no expone password_hash', !array_key_exists('password_hash', $all[0] ?? []));
T::check('findById(999999) → null', $repo->findById(999999) === null);

// ── 4. Mutaciones con rollBack (BD intacta al final) ──────────────────
echo "4. create / update / delete (transacción con rollBack)\n";

$before = count($repo->findAll());
$pdo->beginTransaction();

try {
    $created = $repo->create([
        'rol_id'        => 2,
        'nombre'        => 'Test Repositorio',
        'email'         => 'test-repo@camperlog.local',
        'password_hash' => password_hash('clave-de-test', PASSWORD_DEFAULT),
    ]);

    T::check('create devuelve la fila nueva con id', is_array($created) && isset($created['id']));
    T::check('create NO expone password_hash', is_array($created) && !array_key_exists('password_hash', $created));
    T::check('findAll +1 tras create', count($repo->findAll()) === $before + 1);

    $newId = (int) ($created['id'] ?? 0);
    T::check('el id devuelto se puede recuperar con findById', $repo->findById($newId) !== null);

    $ok = $repo->update($newId, ['nombre' => 'Test Actualizado', 'columna_mala' => 'x']);
    T::check('update aplica solo la columna válida', $ok === true);
    T::check('el cambio es visible', ($repo->findById($newId)['nombre'] ?? '') === 'Test Actualizado');
    T::check('update sin columnas válidas → false', $repo->update($newId, ['columna_mala' => 1]) === false);
    T::check('update de id inexistente → false', $repo->update(999999, ['nombre' => 'x']) === false);

    T::check('delete del usuario creado → true', $repo->delete($newId) === true);
    T::check('delete repetido → false', $repo->delete($newId) === false);
    T::check('ya no existe', $repo->findById($newId) === null);

    // FK RESTRICT: el usuario 1 tiene vehículo → 23503. Va el último, porque
    // en PostgreSQL un error deja la transacción abortada (solo rollBack después).
    $restricted = false;
    try {
        $repo->delete(1);
    } catch (PDOException $e) {
        $restricted = $e->getCode() === '23503';
    }
    T::check('delete(1) restringido por FK → SQLSTATE 23503', $restricted);
} finally {
    $pdo->rollBack();
}

T::check('rollBack: nº de usuarios igual que al empezar', count($repo->findAll()) === $before);

// ── 5. Repository::transaction (commit y rollBack) ────────────────────
echo "5. Repository::transaction\n";

$txRepo = new class extends Repository {
    public function tx(callable $fn): mixed
    {
        return $this->transaction($fn);
    }
};

$txRepo->tx(function (PDO $db): void {
    $statement = $db->prepare(
        'INSERT INTO usuarios (rol_id, nombre, email, password_hash) VALUES (2, ?, ?, ?)'
    );
    $statement->execute(['Tx Commit', 'tx-commit@camperlog.local', password_hash('x', PASSWORD_DEFAULT)]);
});
T::check('commit: la fila persiste', $repo->findByEmail('tx-commit@camperlog.local') !== null);

$cleanup = $pdo->prepare('DELETE FROM usuarios WHERE email = ?');
$cleanup->execute(['tx-commit@camperlog.local']);
T::check('limpieza del usuario de prueba', $repo->findByEmail('tx-commit@camperlog.local') === null);

$beforeTx = count($repo->findAll());
try {
    $txRepo->tx(function () use ($beforeTx): void {
        throw new RuntimeException('fallo intencional para forzar el rollBack');
    });
} catch (RuntimeException) {
    // esperado
}
T::check('rollBack: nada persiste tras la excepción', count($repo->findAll()) === $beforeTx);

// ── Resumen ────────────────────────────────────────────────────────────
echo "\n" . str_repeat('─', 46) . "\n";
echo sprintf("Resultado: %d correctas · %d fallidas\n", T::$passed, T::$failed);
exit(T::$failed > 0 ? 1 : 0);
