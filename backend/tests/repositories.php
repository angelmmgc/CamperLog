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
use CamperLog\Repositories\BreakdownRepository;
use CamperLog\Repositories\Database;
use CamperLog\Repositories\DashboardRepository;
use CamperLog\Repositories\ExpenseRepository;
use CamperLog\Repositories\IncidenceRepository;
use CamperLog\Repositories\MaintenanceRepository;
use CamperLog\Repositories\Repository;
use CamperLog\Repositories\TripRepository;
use CamperLog\Repositories\UserRepository;
use CamperLog\Repositories\VehicleRepository;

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

// ── 6. TripRepository (viajes + rutas) ────────────────────────────────
echo "6. TripRepository\n";

$trips = new TripRepository();

$allTrips = $trips->findAll();
T::check('findAll ≥ 6 viajes (seed)', count($allTrips) >= 6, 'total: ' . count($allTrips));
T::check('km devuelto como float', is_float($allTrips[0]['km'] ?? null));
T::check('findRecent(3) devuelve 3', count($trips->findRecent(3)) === 3);
T::check('findById(1) existe', $trips->findById(1) !== null);
T::check('findById(999999) → null', $trips->findById(999999) === null);

$pdo->beginTransaction();
try {
    $trip = $trips->create([
        'vehiculo_id' => 1,
        'nombre'      => 'Viaje Test',
        'destino'     => 'Cádiz',
        'inicio'      => '2026-12-20',
        'km'          => 123.5,
    ]);
    T::check('create devuelve el viaje con id', is_array($trip) && isset($trip['id']));
    T::check('km del creado es float', is_float($trip['km'] ?? null));
    $tripId = (int) ($trip['id'] ?? 0);
    T::check('findAll +1 tras create', count($trips->findAll()) === count($allTrips) + 1);

    T::check('update aplica columna válida', $trips->update($tripId, ['nombre' => 'Viaje Editado', 'columna_mala' => 'x']) === true);
    T::check('el cambio es visible', ($trips->findById($tripId)['nombre'] ?? '') === 'Viaje Editado');
    T::check('update sin columnas válidas → false', $trips->update($tripId, ['columna_mala' => 1]) === false);
    T::check('update de id inexistente → false', $trips->update(999999, ['nombre' => 'x']) === false);

    T::check('finalize del creado → true', $trips->finalize($tripId) === true);
    $finalized = $trips->findById($tripId);
    T::check('finalizado = true', (bool) ($finalized['finalizado'] ?? false));
    T::check('fin rellena con fecha actual', ($finalized['fin'] ?? null) !== null);
    T::check('finalize de id inexistente → false', $trips->finalize(999999) === false);

    $route = $trips->addRoute($tripId, [
        'inicio' => '2026-12-20 08:00:00',
        'fin'    => '2026-12-20 10:00:00',
        'km'     => 45.2,
    ]);
    T::check('addRoute devuelve la ruta con id', is_array($route) && isset($route['id']));
    T::check('km de la ruta es float', is_float($route['km'] ?? null));
    T::check('findRoutes encuentra 1', count($trips->findRoutes($tripId)) === 1);

    $routeId = (int) ($route['id'] ?? 0);
    T::check('deleteRoute con viaje equivocado → false', $trips->deleteRoute(999999, $routeId) === false);
    T::check('deleteRoute correcto → true', $trips->deleteRoute($tripId, $routeId) === true);
    T::check('deleteRoute repetido → false', $trips->deleteRoute($tripId, $routeId) === false);

    // Cascada: si quede una ruta y se borra el viaje, la BD la elimina sola.
    $trips->addRoute($tripId, [
        'inicio' => '2026-12-20 11:00:00',
        'fin'    => '2026-12-20 12:00:00',
        'km'     => 10.0,
    ]);
    T::check('delete del viaje → true', $trips->delete($tripId) === true);
    T::check('cascada: sus rutas desaparecen', $trips->findRoutes($tripId) === []);
    T::check('delete repetido → false', $trips->delete($tripId) === false);
    T::check('findById del borrado → null', $trips->findById($tripId) === null);
} finally {
    $pdo->rollBack();
}
T::check('rollBack: nº de viajes intacto', count($trips->findAll()) === count($allTrips));

// ── 7. ExpenseRepository ──────────────────────────────────────────────
echo "7. ExpenseRepository\n";

$expenses = new ExpenseRepository();

$allExp = $expenses->findAll();
T::check('findAll ≥ 8 gastos (seed)', count($allExp) >= 8, 'total: ' . count($allExp));
T::check('importe devuelto como float', is_float($allExp[0]['importe'] ?? null));

$anyTripId = (int) ($allExp[0]['viaje_id'] ?? 0);
$byTrip = $expenses->findAll($anyTripId);
T::check('filtro por viaje: no vacío y todos de ese viaje', $byTrip !== [] && array_reduce(
    $byTrip,
    static fn (bool $carry, array $g): bool => $carry && (int) $g['viaje_id'] === $anyTripId,
    true
));

$anyCategory = (string) ($allExp[0]['categoria'] ?? '');
$byCategory = $expenses->findAll(null, $anyCategory);
T::check('filtro por categoría: no vacío y todos de esa categoría', $byCategory !== [] && array_reduce(
    $byCategory,
    static fn (bool $carry, array $g): bool => $carry && $g['categoria'] === $anyCategory,
    true
));

$pdo->beginTransaction();
try {
    $expense = $expenses->create([
        'viaje_id'  => 1,
        'categoria' => 'Otros',
        'importe'   => 15.75,
        'fecha'     => '2026-12-21',
        'nota'      => 'gasto de prueba',
    ]);
    T::check('create devuelve el gasto con id', is_array($expense) && isset($expense['id']));
    T::check('importe del creado es float', is_float($expense['importe'] ?? null));
    $expenseId = (int) ($expense['id'] ?? 0);
    T::check('findAll +1 tras create', count($expenses->findAll()) === count($allExp) + 1);

    T::check('update aplica columna válida', $expenses->update($expenseId, ['importe' => 20.5, 'columna_mala' => 'x']) === true);
    T::check('el cambio es visible', ($expenses->findById($expenseId)['importe'] ?? 0) == 20.5);
    T::check('update sin columnas válidas → false', $expenses->update($expenseId, ['columna_mala' => 1]) === false);
    T::check('update de id inexistente → false', $expenses->update(999999, ['importe' => 1]) === false);

    T::check('delete del creado → true', $expenses->delete($expenseId) === true);
    T::check('delete repetido → false', $expenses->delete($expenseId) === false);
} finally {
    $pdo->rollBack();
}
T::check('rollBack: nº de gastos intacto', count($expenses->findAll()) === count($allExp));

// Errores de BD en transacciones propias: cada uno aborta la transacción,
// así que van en bloques separados (patrón del bloque 4).
$pdo->beginTransaction();
try {
    $fk = false;
    try {
        $expenses->create(['viaje_id' => 999999, 'categoria' => 'Otros', 'importe' => 1, 'fecha' => '2026-01-01']);
    } catch (PDOException $e) {
        $fk = $e->getCode() === '23503';
    }
    T::check('create con viaje inexistente → SQLSTATE 23503 (FK)', $fk);
} finally {
    $pdo->rollBack();
}

$pdo->beginTransaction();
try {
    $badCheck = false;
    try {
        $expenses->create(['viaje_id' => 1, 'categoria' => 'NoExiste', 'importe' => 1, 'fecha' => '2026-01-01']);
    } catch (PDOException $e) {
        $badCheck = $e->getCode() === '23514';
    }
    T::check('create con categoría fuera del CHECK → SQLSTATE 23514', $badCheck);
} finally {
    $pdo->rollBack();
}

// ── 8. VehicleRepository (ficha + documentos) ──────────────────────────
echo "8. VehicleRepository\n";

$vehicles = new VehicleRepository();

$car1 = $vehicles->findByUsuario(1);
T::check('findByUsuario(1) devuelve el vehículo', is_array($car1) && isset($car1['id']));
T::check('matricula presente', is_array($car1) && ($car1['matricula'] ?? '') !== '');
T::check('km_actual es float', is_array($car1) && is_float($car1['km_actual']));
T::check('findByUsuario(999999) → null', $vehicles->findByUsuario(999999) === null);
T::check('findById(999999) → null', $vehicles->findById(999999) === null);

$vehicleId = (int) ($car1['id'] ?? 0);
$docsBefore = count($vehicles->findDocuments($vehicleId));

$pdo->beginTransaction();
try {
    $ok = $vehicles->update($vehicleId, [
        'km_actual'   => 99999.5,
        'dimensiones' => '0,00 x 0,00 x 0,00 m',
        'columna_mala'=> 'x',
    ]);
    T::check('update de la ficha (2 columnas)', $ok === true);
    $updatedCar = $vehicles->findById($vehicleId);
    T::check('el cambio es visible', ($updatedCar['km_actual'] ?? 0) == 99999.5);
    T::check('update sin columnas válidas → false', $vehicles->update($vehicleId, ['columna_mala' => 1]) === false);

    $doc = $vehicles->addDocument($vehicleId, [
        'nombre' => 'Seguro Test',
        'tipo'   => 'Seguro',
        'vence'  => '2026-12-31',
    ]);
    T::check('addDocument devuelve el documento con id', is_array($doc) && isset($doc['id']));
    T::check('findDocuments +1', count($vehicles->findDocuments($vehicleId)) === $docsBefore + 1);
    $docId = (int) ($doc['id'] ?? 0);

    T::check('updateDocument aplica columna válida', $vehicles->updateDocument($docId, ['tipo' => 'ITV', 'columna_mala' => 'x']) === true);
    T::check('el cambio del doc es visible', ($vehicles->findDocument($docId)['tipo'] ?? '') === 'ITV');
    T::check('deleteDocument → true', $vehicles->deleteDocument($docId) === true);
    T::check('deleteDocument repetido → false', $vehicles->deleteDocument($docId) === false);
} finally {
    $pdo->rollBack();
}
T::check('rollBack: nº de documentos intacto', count($vehicles->findDocuments($vehicleId)) === $docsBefore);

$pdo->beginTransaction();
try {
    $badTipo = false;
    try {
        $vehicles->addDocument($vehicleId, ['nombre' => 'Doc Malo', 'tipo' => 'NoValido']);
    } catch (PDOException $e) {
        $badTipo = $e->getCode() === '23514';
    }
    T::check('addDocument con tipo fuera del CHECK → SQLSTATE 23514', $badTipo);
} finally {
    $pdo->rollBack();
}

// ── 9. MaintenanceRepository ───────────────────────────────────────────
echo "9. MaintenanceRepository\n";

$maint = new MaintenanceRepository();

$allMaint = $maint->findAll();
T::check('findAll ≥ 5 (seed)', count($allMaint) >= 5, 'total: ' . count($allMaint));
$pendientes = $maint->findAll(null, 'Pendiente');
T::check('filtro por estado Pendiente', $pendientes !== [] && array_reduce(
    $pendientes,
    static fn (bool $carry, array $m): bool => $carry && $m['estado'] === 'Pendiente',
    true
));
T::check('findAll(999999) → vacío', $maint->findAll(999999) === []);

$pdo->beginTransaction();
try {
    $m = $maint->create([
        'vehiculo_id' => 1,
        'tipo'        => 'Aceite',
        'fecha'       => '2026-12-15',
        'estado'      => 'Pendiente',
        'coste'       => 45.5,
    ]);
    T::check('create devuelve el mantenimiento con id', is_array($m) && isset($m['id']));
    T::check('coste es float', is_float($m['coste'] ?? null));
    $mId = (int) ($m['id'] ?? 0);
    T::check('findAll +1 tras create', count($maint->findAll()) === count($allMaint) + 1);

    T::check('update estado (setMaintenanceEstado)', $maint->update($mId, ['estado' => 'Hecho']) === true);
    T::check('el cambio es visible', ($maint->findById($mId)['estado'] ?? '') === 'Hecho');
    T::check('update sin columnas válidas → false', $maint->update($mId, ['columna_mala' => 1]) === false);
    T::check('delete → true', $maint->delete($mId) === true);
    T::check('delete repetido → false', $maint->delete($mId) === false);
} finally {
    $pdo->rollBack();
}
T::check('rollBack: nº de mantenimientos intacto', count($maint->findAll()) === count($allMaint));

$pdo->beginTransaction();
try {
    $badEstado = false;
    try {
        $maint->create(['vehiculo_id' => 1, 'tipo' => 'X', 'fecha' => '2026-01-01', 'estado' => 'NoValido']);
    } catch (PDOException $e) {
        $badEstado = $e->getCode() === '23514';
    }
    T::check('create con estado fuera del CHECK → SQLSTATE 23514', $badEstado);
} finally {
    $pdo->rollBack();
}

// ── 10. BreakdownRepository ────────────────────────────────────────────
echo "10. BreakdownRepository\n";

$breakdowns = new BreakdownRepository();

$allBreak = $breakdowns->findAll();
T::check('findAll ≥ 5 (seed)', count($allBreak) >= 5, 'total: ' . count($allBreak));
$abiertas = $breakdowns->findAll(null, 'Abierta');
T::check('filtro por estado Abierta', $abiertas !== [] && array_reduce(
    $abiertas,
    static fn (bool $carry, array $b): bool => $carry && $b['estado'] === 'Abierta',
    true
));

$pdo->beginTransaction();
try {
    $b = $breakdowns->create([
        'vehiculo_id'  => 1,
        'descripcion'  => 'Avería de prueba',
        'fecha'        => '2026-12-10',
        'estado'       => 'Abierta',
        'coste'        => 120.75,
    ]);
    T::check('create devuelve la avería con id', is_array($b) && isset($b['id']));
    T::check('coste es float', is_float($b['coste'] ?? null));
    $bId = (int) ($b['id'] ?? 0);
    T::check('findAll +1 tras create', count($breakdowns->findAll()) === count($allBreak) + 1);

    T::check('update estado (setBreakdownEstado)', $breakdowns->update($bId, ['estado' => 'Reparada']) === true);
    T::check('el cambio es visible', ($breakdowns->findById($bId)['estado'] ?? '') === 'Reparada');
    T::check('update de id inexistente → false', $breakdowns->update(999999, ['estado' => 'Reparada']) === false);
    T::check('delete → true', $breakdowns->delete($bId) === true);
    T::check('delete repetido → false', $breakdowns->delete($bId) === false);
} finally {
    $pdo->rollBack();
}
T::check('rollBack: nº de averías intacto', count($breakdowns->findAll()) === count($allBreak));

// ── 11. IncidenceRepository (tickets) ──────────────────────────────────
echo "11. IncidenceRepository\n";

$incidences = new IncidenceRepository();

$allInc = $incidences->findAll();
T::check('findAll ≥ 5 (seed)', count($allInc) >= 5, 'total: ' . count($allInc));
T::check('filtro por usuario 1', array_reduce(
    $incidences->findAll(1),
    static fn (bool $carry, array $i): bool => $carry && (int) $i['usuario_id'] === 1,
    true
));

$pdo->beginTransaction();
try {
    $inc = $incidences->create([
        'usuario_id' => 1,
        'titulo'     => 'Ticket de prueba',
        'estado'     => 'Abierta',
        'prioridad'  => 'Alta',
    ]);
    T::check('create devuelve la incidencia con id', is_array($inc) && isset($inc['id']));
    $incId = (int) ($inc['id'] ?? 0);
    T::check('findAll +1 tras create', count($incidences->findAll()) === count($allInc) + 1);

    T::check('update estado (updateTicket)', $incidences->update($incId, ['estado' => 'En curso']) === true);
    T::check('el cambio es visible', ($incidences->findById($incId)['estado'] ?? '') === 'En curso');
    T::check('update sin columnas válidas → false', $incidences->update($incId, ['columna_mala' => 1]) === false);
} finally {
    $pdo->rollBack();
}
T::check('rollBack: nº de incidencias intacto', count($incidences->findAll()) === count($allInc));

$pdo->beginTransaction();
try {
    $badPrioridad = false;
    try {
        $incidences->create(['usuario_id' => 1, 'titulo' => 'X', 'estado' => 'Abierta', 'prioridad' => 'Critical']);
    } catch (PDOException $e) {
        $badPrioridad = $e->getCode() === '23514';
    }
    T::check('create con prioridad fuera del CHECK → SQLSTATE 23514', $badPrioridad);
} finally {
    $pdo->rollBack();
}

// ── 12. DashboardRepository ────────────────────────────────────────────
echo "12. DashboardRepository\n";

$dashboard = new DashboardRepository();

$summary = $dashboard->summary();
T::check('summary devuelve 8 agregados', count($summary) === 8, 'claves: ' . implode(',', array_keys($summary)));
T::check('viajes ≥ 6 (seed)', (int) ($summary['viajes'] ?? 0) >= 6);
T::check('viajes_activos ≤ viajes', (int) ($summary['viajes_activos'] ?? 0) <= (int) ($summary['viajes'] ?? 0));
T::check('km_totales es float', is_float($summary['km_totales'] ?? null));
T::check('gastos_mes es float', is_float($summary['gastos_mes'] ?? null));

$alerts = $dashboard->alerts();
T::check('alerts es una lista', is_array($alerts));
$origenes = array_unique(array_column($alerts, 'origen'));
T::check('origenes dentro del conjunto', array_diff($origenes, ['documento', 'mantenimiento', 'averia']) === []);

// ── Resumen ────────────────────────────────────────────────────────────
echo "\n" . str_repeat('─', 46) . "\n";
echo sprintf("Resultado: %d correctas · %d fallidas\n", T::$passed, T::$failed);
exit(T::$failed > 0 ? 1 : 0);
