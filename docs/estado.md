# Estado del proyecto — CamperLog

Registro de por dónde vamos y de las diferencias entre el `README.md` (arquitectura
*objetivo*) y lo que hay realmente en disco. **Actualizarlo al cerrar cada hueco.**

> Compañero de `docs/api-contract.md` y de `AGENTS.md`.

---

## 1. 📌 Progreso

### ✅ Completado

| Fase | Qué | Detalle |
| --- | --- | --- |
| — | Documentación | `AGENTS.md` reescrito · `README.md` con **Puesta en marcha completa** (requisitos → BD → backend → frontend) |
| — | Decisiones | **PHP 8.6** · **sin framework** (Opción A) · **JWT propio HS256** · router en `src/Core/` |
| — | Entorno | Instalado por la persona: PHP 8.6.0 (+`pdo_pgsql`), Composer 2.7.1, PostgreSQL 16.16 |
| — | Renombrado | Carpeta `~/CampeLog` → **`~/CamperLog`** · repo GitHub → **`angelmmgc/CamperLog`** (remoto actualizado y verificado) |
| **Fase 1 · paso 1** | Esqueleto backend | 9 archivos, 579 líneas, verificado (ver §2) |
| **Fase 1 · paso 1½** | **Tarea C — base de datos** | BD `camperlog`: 3 roles + 13 tablas + seed · `.env` listo con `JWT_SECRET` · prueba PDO **6/6 OK** (ver §2.1) |
| **Fase 1 · paso 2** | **`src/Repositories/`** | 9 ficheros: Database, Repository base, User, Trip, Expense, Vehicle, Maintenance, Breakdown, Incidence, Dashboard · test plano **127 aserciones, 0 fallos** (ver §2.2) |

### ▶ Siguiente

**Fase 1 paso 3 — Auth/JWT + Middleware** (`src/Auth/`, `src/Middleware/`: login con
`password_verify`, emisión/validación HS256, guard de sesión) → **paso 4** Services +
Controllers según `docs/api-contract.md` §4 → tests → conectar el frontend con `core/http.js`.

---

## 2. Verificación del esqueleto (Fase 1 paso 1)

**Creados:** `backend/composer.json`, `composer.lock`, `.env.example`,
`public/index.php`, `src/Core/{Request,Response,Router,HttpException}.php`,
`src/Config/Config.php` — 579 líneas.

**Pruebas superadas:**

| Prueba | Resultado |
| --- | --- |
| `php -l` × 6 archivos | sin errores |
| `composer validate` | válido |
| autoload PSR-4 | 3 clases resueltas |
| `GET /api/health` | 200 `{"data":{"status":"ok","php":"8.6.0"}}` + CORS |
| `GET /api/nope` | 404 `NOT_FOUND` |
| `POST /api/health` | 405 `METHOD_NOT_ALLOWED` |
| `OPTIONS` (preflight) | 204 + `Access-Control-Allow-*` |
| trailing slash + query | 200 (normaliza `/api/health/`) |
| `Router::match` con `:id` | `42` ✅ · segmentos extra → `null` ✅ |
| `Config` (5 casos) | valor · int · comillas · default · línea malformada → `null` |

**Correcciones de coherencia aplicadas:** `AGENTS.md` §4.2 +fila `405`;
`AGENTS.md` §5.4 `json_response()` → `Response::*`; **bug de `.gitignore`**
(`api/vendor/` → `backend/vendor/`, el vendor no se estaba ignorando).

---

## 2.1. Verificación de la base de datos (Tarea C — 13 dic 2026)

Ejecutado por la persona (autenticación `peer` → requiere sudo), pasando los
scripts por **stdin** para que `postgres` no necesite leer la carpeta personal:

```bash
sudo -u postgres psql < database/camperlog_bd.sql
sudo -u postgres psql -d camperlog < database/camperlog_datos.sql
```

| Prueba | Resultado |
| --- | --- |
| Roles creados | `camperlog_admin` · `camperlog_usuario` · `camperlog_visitante` ✅ |
| Tablas en esquema `camperlog` | **13** ✅ |
| Seed | 5 usuarios · 6 viajes · 8 gastos · 3 roles · 5 vehiculos ✅ |
| Conexión PDO desde PHP (`Config` + `.env`, TCP 127.0.0.1) | **6/6 OK**: versión PG, 13 tablas, consulta preparada, viajes, `JWT_SECRET` ✅ |

**Bug corregido:** `backend/.env.example` indicaba `DB_USER=camperlog` — un rol que
**no existe** (el script solo crea `camperlog_admin/usuario/visitante`). Ahora usa
`camperlog_admin`, el único con acceso total a todas las tablas (el panel de
administración necesita `usuarios`).

> `backend/.env` ya está creado en local (con `JWT_SECRET` aleatorio) y **no se
> versiona** (verificado con `git check-ignore`).

---

## 2.2. Verificación de `src/Repositories/` (Fase 1 paso 2 — 13 dic 2026)

**Ficheros (9):** `Database` (PDO única + `SET search_path TO camperlog`) ·
`Repository` (base: `one/all/run/transaction`) · `UserRepository` ·
`TripRepository` (+ rutas y posiciones) · `ExpenseRepository` ·
`VehicleRepository` (+ documentos) · `MaintenanceRepository` ·
`BreakdownRepository` · `IncidenceRepository` · `DashboardRepository`.

**Test:** `backend/tests/repositories.php` — script plano sin dependencias
(`php tests/repositories.php`): **127 aserciones, 0 fallos**, todas las
mutaciones con `rollBack` (la BD queda intacta).

| Bloque | Cobertura destacada |
| --- | --- |
| 1 · Database + User | conexión única, `findByEmail` + `password_verify`, hash nunca expuesto, whitelist de update, FK `23503` |
| 2 · Trip + Expense | `finalize`, cascada de rutas, filtros, `23503` (FK) y `23514` (CHECK de categoría) |
| 3 · resto | ficha+documentos, estados de mantenimiento/averías, tickets, agregados del dashboard |

**Bugs cazados por los tests:** `finalize()` violaba `chk_viaje_fechas` con
viajes de inicio futuro (`CURRENT_DATE < inicio` → corregido con `GREATEST`);
`summary()` tenía comillas SQL duplicadas. Ambos corregidos antes del commit.

---

## 3. Huecos README ↔ disco

Diferencias verificadas. **No documentar como existentes lo que sigue aquí:**

| Elemento | README dice | Realidad |
| --- | --- | --- |
| `frontend/js/data/services.js` | Capa de servicios activa | **No existe** — pero 11 módulos lo importan → frontend **roto** |
| `frontend/js/data/mock.js` | Datos de ejemplo | **No existe** |
| `frontend/tests/run.mjs` | — (ahora marcado ⚠ pendiente en Puesta en marcha) | **No existe** `frontend/tests/` |
| `frontend/package.json` | Listado en estructura | **No existe** |
| `backend/src/` (Auth, Controllers, Services) | API implementada | **Parcial:** existen `Core/`, `Config/` y `Repositories/` (9 ficheros, 127 tests). **Faltan** Auth, Middleware, Controllers, Services |
| `database/schema.sql`, `seed.sql` | — (ahora marcados ⚠ placeholders en la estructura) | **0 bytes**; el real es `camperlog_bd.sql` / `camperlog_datos.sql` |
| `frontend/js/layout/` | Carpeta `layout` | El disco dice **`layaout/`** (typo) |
| `main-app.js` | Carga el shell privado | Importa `"layout/…"` **sin `./`** y la carpeta se llama `layaout` → **roto** |
| `frontend/sw.js` | — | **0 bytes** |
| `database/*.sql:Zone.Identifier` | — | Basura de Windows; no debería versionarse |

> El objetivo es **vaciar esta tabla**, no conservarla.

---

## 4. Pendientes de la Fase 2 (deuda del frontend)

1. Crear `js/data/services.js` + `js/data/mock.js` con el contrato de `docs/api-contract.md` §4.
2. Corregir `main-app.js` (`./layaout/…`) o renombrar `layaout/` → `layout/`.
3. Crear `frontend/tests/run.mjs` (Node sin dependencias).
4. Contenido de `sw.js`, borrar `*:Zone.Identifier` y los placeholders vacíos de `database/`.
