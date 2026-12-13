# AGENTS.md — CamperLog

Guía rápida para agentes. Solo lo que **no se deduce leyendo un archivo suelto**.
Complementos: [`docs/api-contract.md`](docs/api-contract.md) · [`docs/estado.md`](docs/estado.md)

---

## 1. Resumen y stack

Gestión de viajes, rutas GPS, gastos, mantenimiento, averías y documentación de autocaravanas. Proyecto de **DAW / FCT**.

- **Frontend:** JavaScript vanilla (ES Modules + Web Components *light DOM*) — **sin bundler ni frameworks**
- **Backend:** **PHP 8.6** · API REST · **sin framework** · PDO · **JWT propio HS256**
- **Base de datos:** **PostgreSQL 16** — esquema en `database/camperlog_bd.sql` (13 tablas)
- **Sin dependencias de runtime** en ninguna capa: decisión de arquitectura, no carencia.

## 2. Estructura de carpetas

```text
backend/                     API REST (esqueleto listo, resto pendiente)
├── public/index.php         Front controller: CORS → Router → JSON. Único archivo expuesto
├── src/Core/                Request · Response · Router · HttpException (andamio HTTP puro)
├── src/Config/              Config: loader de .env
├── src/Repositories/       ✅ 9 ficheros + tests (127 aserciones)
├── src/Auth|Middleware|Controllers|Services/   ❌ aún no existen
├── .env.example             Plantilla → copiar a .env (nunca se versiona .env)
└── tests/                   ❌ aún no existe
frontend/                    Servir por HTTP; no funciona con file://
├── index.html · login.html · app.html     3 entradas independientes
├── js/core/                 Lógica pura sin DOM: format, trips, expenses, http, auth…
├── js/components/ + js/pages/             Web Components (cl-*) y páginas (*-page)
├── js/data/                 ❌ NO EXISTE → el frontend está roto (ver docs/estado.md)
├── js/layaout/              ⚠ typo real del disco, NO es "layout"
└── css/                     tokens → base → components → public/auth → app  (@layer)
database/                    camperlog_bd.sql (esquema) · camperlog_datos.sql (seed)
docs/                        api-contract.md · estado.md · diagramas SVG
```

## 3. Comandos clave

```bash
cd frontend && python3 -m http.server 8000       # frontend → localhost:8000 (HTTP obligatorio)
cd backend && composer install                   # autoload, 0 dependencias
cd backend && php -S localhost:8080 -t public    # API → localhost:8080/api/health
composer lint                                    # php -l de todos los .php
sudo -u postgres psql < database/camperlog_bd.sql                 # ⚠ DROP SCHEMA CASCADE, solo local (stdin: postgres no lee tu home)
sudo -u postgres psql -d camperlog < database/camperlog_datos.sql
cd backend && php tests/repositories.php          # tests de datos (127 aserciones, sin dependencias)
cd frontend && node tests/run.mjs                # ❌ aún no existe
```

## 4. Convenciones y estilo

- **Idioma:** identificadores en inglés (`getTrips`); UI, comentarios y mensajes de error en español.
- **Nombres:** clases PascalCase (`TripController.php`), funciones/variables camelCase, constantes UPPER_SNAKE.
- **PSR-4:** `CamperLog\Controllers\TripController` → `src/Controllers/TripController.php`.
- **Capas:** `Controller → Service → Repository`, nunca al revés. El Repository no conoce HTTP; el Controller no escribe SQL.
- **PDO:** solo consultas **preparadas** con placeholders (`?` / `:nombre`). Nunca concatenar valores. Transacciones con `beginTransaction()` / `commit()` / `rollBack()`.
- **Errores:** se lanza `HttpException` (códigos en `docs/api-contract.md` §2) y `index.php` la traduce a `{error:{code,message,fields?}}`. El detalle va a `error_log`, **jamás al cliente**.
- **Respuestas:** salen solo por `Response::send()` / `Response::data()` / `Response::error()`.
- **PHP:** `declare(strict_types=1)` en todo, tipos en todas las firmas, sin variables globales.
- **Frontend:** *light DOM* (nunca Shadow), registro protegido `if (!customElements.get(…))`, y **siempre** `escapeHtml()` en contenido de usuario. Las páginas solo importan `js/data/services.js` — nunca `localStorage` ni `fetch` directo.
- **CSS:** respetar `@layer tokens, base, components, layout, pages, utilities`.

## 5. Reglas críticas / prohibiciones

1. **No tocar `.env`** ni subirlo al repo; solo se versiona `.env.example`.
2. **No modificar el esquema SQL sin avisar.** `camperlog_bd.sql` ejecuta `DROP SCHEMA CASCADE`, y sus `CHECK` de estado/categoría deben cambiar a la vez en las **3 capas**: SQL + `frontend/js/core/` + API.
3. **No instalar librerías externas sin permiso.** Runtime completo: PHP 8.6 + `pdo_pgsql` en el backend, cero dependencias en el frontend.
4. **No inventar estructura.** El `README.md` describe la arquitectura *objetivo*, no el disco: verifica con `ls`/`grep` antes de asumir que algo existe.
5. **No exponer** stack traces, hashes de contraseña, tokens ni SQL crudo en ninguna respuesta.
6. **No ejecutar nada que requiera `sudo`** (crear BD, instalar paquetes): lo hace siempre la persona.
7. **No renombrar** `frontend/js/layaout/` sin corregir también todos sus imports.
8. Commits en español, cortos y descriptivos (`añadimos README.md`).
