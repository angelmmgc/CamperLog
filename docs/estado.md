# Estado del proyecto — CamperLog

Registro de por dónde vamos y de las diferencias entre el `README.md` (arquitectura
*objetivo*) y lo que hay realmente en disco. **Actualizarlo al cerrar cada hueco.**

> Compañero de `docs/api-contract.md` y de `AGENTS.md`.

---

## 1. 📌 Progreso

### ✅ Completado

| Fase | Qué | Detalle |
| --- | --- | --- |
| — | Documentación | `AGENTS.md` reescrito · `README.md` sincronizado a **PHP 8.6** (4 menciones) |
| — | Decisiones | **PHP 8.6** · **sin framework** (Opción A) · **JWT propio HS256** · router en `src/Core/` |
| — | Entorno | Instalado por la persona: PHP 8.6.0 (+`pdo_pgsql`), Composer 2.7.1, PostgreSQL 16.16 |
| **Fase 1 · paso 1** | Esqueleto backend | 9 archivos, 579 líneas, verificado (ver §2) |

### ⏳ Bloqueado — Tarea C (la ejecuta la persona, necesita sudo)

```bash
sudo -u postgres psql -c "CREATE ROLE angel LOGIN PASSWORD 'TU_CLAVE';"
sudo -u postgres psql -c "CREATE DATABASE camperlog OWNER angel;"
psql -U angel -d camperlog -f database/camperlog_bd.sql     # ⚠ DROP SCHEMA CASCADE
psql -U angel -d camperlog -f database/camperlog_datos.sql
cp backend/.env.example backend/.env    # y poner DB_USER=angel + la clave
```

> Motivo: PostgreSQL usa autentización `peer` en el socket local. El agente **no
> tiene sudo**, así que no puede crear roles ni bases de datos.

### ▶ Siguiente

**Fase 1 paso 2 — `src/Repositories/`** (PDO sobre `database/camperlog_bd.sql`).
Después: Auth/JWT → Middleware → endpoints según `docs/api-contract.md` §4 → tests →
conectar el frontend con `core/http.js`.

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

## 3. Huecos README ↔ disco

Diferencias verificadas. **No documentar como existentes lo que sigue aquí:**

| Elemento | README dice | Realidad |
| --- | --- | --- |
| `frontend/js/data/services.js` | Capa de servicios activa | **No existe** — pero 11 módulos lo importan → frontend **roto** |
| `frontend/js/data/mock.js` | Datos de ejemplo | **No existe** |
| `frontend/tests/run.mjs` | `node tests/run.mjs` funciona | **No existe** `frontend/tests/` |
| `frontend/package.json` | Listado en estructura | **No existe** |
| `backend/src/` (Auth, Controllers, Services, Repositories) | API implementada | **Parcial:** existen `Core/` y `Config/`. **Faltan** Auth, Middleware, Controllers, Services, Repositories |
| `database/schema.sql`, `seed.sql` | Esquema y seed | **0 bytes**; el real es `camperlog_bd.sql` / `camperlog_datos.sql` |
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
