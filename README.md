# CamperLog

Aplicación web full-stack para el registro y gestión de viajes, rutas GPS, gastos, mantenimiento, averías y documentación de autocaravanas, desarrollada como proyecto de DAW / FCT.

Evoluciona desde la maqueta frontend (`camperlogV4`) hacia un sistema completo con arquitectura modular: frontend en JavaScript vanilla (ES Modules y Web Components), backend en **PHP 8.6** (API REST, JWT, PDO) y base de datos relacional en **PostgreSQL 16**.

## Arquitectura general

El proyecto se organiza como un monolito modular con separación clara de responsabilidades:

* **Base de datos (`database/`):** Esquema relacional en PostgreSQL 16 (13 tablas, 12 claves foráneas, 10 permisos, 17 asignaciones rol-permiso y datos semilla).
* **Backend (`backend/`):** API REST en PHP 8.6 **sin framework**, estructurada en capas (`Config`, `Core`, `Auth`, `Middleware`, `Controllers`, `Services`, `Repositories`) con autenticación JWT propia (HS256) y acceso a datos mediante PDO.
* **Frontend (`frontend/`):** Aplicación multi-entrada (`index.html`, `login.html`, `app.html`) construida con JavaScript vanilla, ES Modules y Web Components con light DOM, sin *bundler* ni dependencias de ejecución pesadas.
* **Documentación (`docs/`):** Memoria técnica, requisitos y documentación del proyecto.

> Es necesario servir `frontend/` por HTTP. Los módulos ES, el sprite SVG y las peticiones al backend no funcionan al abrir los archivos con `file://`.

## Puesta en marcha

### Requisitos

| Herramienta | Versión | Comprobación |
| --- | --- | --- |
| PHP | **8.6** con `pdo_pgsql` | `php -v` · `php -m \| grep pdo_pgsql` |
| Composer | 2.x | `composer -V` |
| PostgreSQL | 16 | `psql --version` |
| Python 3 | cualquiera (servidor estático) | `python3 --version` |

### 1. Base de datos

Los scripts de `database/` crean la base de datos `camperlog`, los tres roles de
aplicación y el esquema completo (13 tablas) con datos de ejemplo. Se pasan por
**stdin** para que el usuario `postgres` no necesite permisos de lectura sobre tu
carpeta personal:

```bash
cd CamperLog
sudo -u postgres psql < database/camperlog_bd.sql                 # BD + roles + esquema
sudo -u postgres psql -d camperlog < database/camperlog_datos.sql # datos iniciales
```

> ⚠ `camperlog_bd.sql` ejecuta `DROP SCHEMA … CASCADE`: **destruye los datos
> existentes**. Solo para desarrollo local.
>
> Si ya eres superusuario de PostgreSQL, vale el modo clásico:
> `psql -f database/camperlog_bd.sql`.

Roles creados (contraseñas de desarrollo, hardcodeadas en el propio script):

| Rol | Contraseña | Uso |
| --- | --- | --- |
| `camperlog_admin` | `C4mperLog!Admin` | API — acceso total a todas las tablas |
| `camperlog_usuario` | `C4mperLog!User` | usuario normal (sin acceso a `usuarios`) |
| `camperlog_visitante` | `C4mperLog!Guest` | solo lectura |

### 2. Backend

```bash
cd backend
cp .env.example .env                        # conexión y JWT (no se versiona)
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"   # → pegar en JWT_SECRET de .env
composer install                             # autoload, 0 dependencias
php -S localhost:8080 -t public
```

Comprueba en <http://localhost:8080/api/health> → `{"data":{"status":"ok",…}}`.

### 3. Frontend (desarrollo)

```bash
cd frontend
python3 -m http.server 8000
```

Abre <http://localhost:8000/> (o <http://localhost:8000/login.html> y <http://localhost:8000/app.html>).

> ⚠ **Pendiente (Fase 2):** `frontend/js/data/` todavía no existe, así que los
> módulos que importan `services.js` fallan en consola. Ver `docs/estado.md`.

### 4. Pruebas del frontend

```bash
cd frontend
node tests/run.mjs
```

> ⚠ `frontend/tests/` **aún no existe** — ver `docs/estado.md`.

Las pruebas no tienen dependencias externas y cubren migración, gastos, regresión de viajes y rutas, borrado/descarte de rutas, edición de viajes y gastos, mantenimiento, averías, vehículo con documentación, usuarios, acceso, registro seguido de acceso, perfil e incidencias.

## Documentos HTML (`frontend/`)

| Documento | Contenido |
| --- | --- |
| `index.html` | Web pública: portada, Acerca de y Registro. |
| `login.html` | Acceso independiente. |
| `app.html` | Aplicación privada protegida por sesión. |

Cada documento carga únicamente los estilos y el punto de entrada que necesita.

## Rutas

### Públicas (`index.html`, navegación por hash)

| Ruta | Componente | Página |
| --- | --- | --- |
| `#/` | `home-page` | Portada |
| `#/acerca` | `about-page` | Acerca de |
| `#/registro` | `register-page` | Crear cuenta |

### Acceso (`login.html`)

* `login.html` muestra `login-page`.
* `login.html?registrado=1` añade el aviso de cuenta creada.

### Privadas (`app.html`, navegación por hash)

| Ruta | Componente | Página |
| --- | --- | --- |
| `#/inicio` | `dashboard-page` | Panel principal |
| `#/viajes` | `trips-page` | Lista de viajes, filtros y alta de viaje |
| `#/viajes/:id` | `trip-detail-page` | Detalle, GPS, rutas por día y gastos |
| `#/gastos` | `expenses-page` | Resumen global de gastos con filtro por viaje |
| `#/mantenimiento` | `maintenance-page` | Mantenimiento |
| `#/averias` | `breakdowns-page` | Averías |
| `#/vehiculo` | `vehicle-page` | Ficha editable y documentación con vencimientos |
| `#/admin` | `admin-page` | Administración |
| `#/perfil` | `profile-page` | Perfil y ajustes |

Las rutas privadas se cargan con `import()` diferido desde `js/main-app.js`. El router admite rutas parametrizadas (`#/viajes/:id`) y entrega los parámetros a la página como `params`. `requireAuth()` redirige a `login.html` si no existe sesión.

## Acceso y persistencia actual

Durante la fase de integración con el backend en PHP 8.6 + PostgreSQL 16, el frontend conserva su capa de servicios (`js/data/services.js`) y cliente HTTP (`js/core/http.js`), apoyándose en `localStorage` para los módulos persistentes y datos de ejemplo cuando se trabaja sin backend conectado:

* El correo debe existir en `camperlog.users`; en modo maqueta la contraseña no se valida.
* El registro crea el usuario y guarda un registro pendiente solo para rellenar el correo; después redirige a `login.html?registrado=1`.
* Al entrar se crea una sesión en `localStorage` con la forma `{ name, email, rol, since }` bajo la clave `camperlog.session`.
* El usuario pendiente se guarda bajo `camperlog.pendingUser`.
* Cerrar sesión elimina la sesión y vuelve a `index.html`.
* Los viajes, sus rutas GPS y los gastos se guardan en `localStorage` bajo `camperlog.trips`, con la forma `{ version: 2, trips, routes, expenses }`.
* El mantenimiento se guarda aparte, bajo `camperlog.maintenance`, con la forma `{ version: 1, items }`.
* Las averías se guardan bajo `camperlog.breakdowns`, con la forma `{ version: 1, items }`.
* El vehículo y sus documentos se guardan bajo `camperlog.vehicle`, con la forma `{ version: 1, vehicle, documents }`.
* La primera vez se siembran con los datos de ejemplo. Los viajes, los gastos, el mantenimiento, las averías y el vehículo persisten. El resto de datos mock viven en memoria: **al recargar se reinician**.
* El GPS usa la ubicación real del navegador. Si no está disponible o se deniega el permiso, entra en modo simulado. La ruta activa sobrevive a la navegación interna, pero se cancela al recargar; las rutas detenidas sí quedan guardadas.

## Viajes y rutas GPS

Cada viaje tiene nombre, destino, fecha de inicio, fecha de fin opcional y notas. Su estado se deriva de las fechas y del cierre manual:

* **Planificado**: la fecha de inicio es futura.
* **En curso**: ya ha empezado y no se ha finalizado.
* **Finalizado**: se ha cerrado manualmente o su fecha de fin ya pasó.

El viaje se puede editar desde la tarjeta de la lista o desde la cabecera del detalle. Se pueden corregir el nombre, el destino, las fechas y las notas. El identificador del viaje no cambia, así que sus rutas y gastos siguen vinculados. Editar las fechas no reescribe las rutas ya registradas: el historial conserva los horarios reales de cada ruta. Un viaje finalizado también se puede editar, pero la edición no lo reabre.

Dentro de un viaje se pueden registrar varias rutas GPS. Cada ruta guarda su inicio, fin y kilómetros; el detalle del viaje las agrupa por día y calcula los totales. Los viajes, sus rutas y sus gastos se guardan en `localStorage` (`camperlog.trips`), mientras que el resto de datos mock siguen siendo un clon mutable en memoria que se reinicia en cada recarga.

Cada ruta guardada se puede eliminar con el botón de papelera y confirmación. Los totales de kilómetros y rutas se recalculan al momento. Mientras hay una ruta en curso, el panel GPS ofrece **Detener ruta** para guardarla o **Descartar ruta** para cancelarla sin guardar ningún kilómetro.

Desde la lista se puede eliminar un viaje con el botón de papelera. Se pide confirmación y se borran también todas sus rutas registradas y sus gastos. Si el viaje tiene una ruta GPS en curso, primero hay que detenerla.

## Gastos

Cada gasto es una entrada individual vinculada a un viaje:

```js
{
  id: "gasto-...",
  viajeId: "picos-de-europa",
  categoria: "Combustible",
  importe: 60.5,
  fecha: "2026-10-24",
  nota: "Repostaje en Cangas" // opcional
}
```

Las categorías disponibles son `Combustible`, `Camping`, `Peajes`, `Comida`, `Supermercado` y `Otros`. Los importes están en euros.

* En el detalle del viaje se muestra el total gastado, el desglose por categoría y el listado de movimientos. Se pueden añadir y eliminar gastos en cualquier estado del viaje, incluidos los planificados y los finalizados.
* Cada gasto se puede editar con el botón de lápiz, tanto en el detalle como en la página global. Desde la página global también se puede cambiar el gasto de viaje; los totales de ambos viajes se recalculan.
* La página **Gastos** es un resumen global. Permite ver todos los movimientos o filtrar por un viaje concreto, y también da de alta gastos eligiendo el viaje.
* El coste de cada viaje se calcula sumando sus gastos; ya no es un valor fijo.
* El panel principal usa esos mismos gastos para el gasto del mes (comparado con el mes anterior), el coste de los viajes recientes y el desglose por categoría.
* Al eliminar un viaje se borran también sus rutas y sus gastos.

El almacén de viajes está en versión 2. Al abrir una versión 1 se migran los viajes y las rutas existentes y se añaden los gastos de ejemplo solo para los viajes de demostración que sigan existiendo.

## Mantenimiento

Cada mantenimiento es una entrada independiente del vehículo:

```js
{
  id: "mant-...",
  tipo: "Cambio de aceite y filtro",
  fecha: "2026-12-01",   // opcional
  km: 85000,             // opcional
  estado: "Pendiente",   // Pendiente | Hecho
  taller: "",
  coste: 0,
  notas: ""
}
```

* Se puede crear, editar, eliminar y marcar como hecho o reabrir.
* Los pendientes se ordenan primero por kilometraje y después por fecha; los hechos quedan al final.
* La página **Mantenimiento** permite filtrar por `Todos`, `Pendientes` y `Hechos`.
* Los datos se guardan en `localStorage` bajo `camperlog.maintenance`, con la forma `{ version: 1, items }`. Es un almacén independiente de `camperlog.trips`, así que no afecta a viajes ni gastos.
* El panel principal calcula **Próxima revisión** a partir del mantenimiento pendiente por kilómetros más cercano y añade sus avisos a la lista de alertas.

## Averías

Cada avería registra una incidencia del vehículo:

```js
{
  id: "averia-...",
  desc: "Fallo bomba de agua",
  fecha: "2026-07-12",   // obligatoria
  km: 79850,             // opcional
  estado: "Reparada",    // Abierta | Reparada
  taller: "Taller Hnos. Pérez",
  coste: 240,
  notas: ""
}
```

* Se puede crear, editar, eliminar y marcar como reparada o reabrir.
* Las abiertas se ordenan primero, de más reciente a más antigua; después van las reparadas con el mismo criterio.
* La página **Averías** permite buscar por descripción, taller, estado o notas y filtrar por `Todas`, `Abiertas` y `Reparadas`.
* Los datos se guardan en `localStorage` bajo `camperlog.breakdowns`, con la forma `{ version: 1, items }`. Es un almacén independiente, así que no afecta a viajes, gastos ni mantenimiento.
* Las averías abiertas aparecen en la lista de alertas del panel principal.

## Vehículo y documentación

La ficha del vehículo se puede editar y los documentos se gestionan por separado:

```js
// vehicle
{
  brand: "Fiat",
  model: "Ducato Adria Coral",
  plate: "1234 LMN",
  year: "2019",
  dimensions: "6,99 × 2,30 × 2,90 m",
  maxWeight: "3.500 kg"
}

// document
{
  id: "doc-...",
  nombre: "ITV",
  tipo: "ITV", // Seguro | ITV | Permiso | Otro
  vence: "2026-11-19",
  notas: ""
}
```

* Marca, modelo y matrícula son obligatorios; año, dimensiones y peso son opcionales.
* Los documentos se pueden crear, editar y eliminar con tipo `Seguro`, `ITV`, `Permiso` u `Otro`. Su estado se calcula solo: **Vencido**, **Hoy**, **N días** cuando faltan 30 días o menos, y **OK**.
* La página **Mi autocaravana** ordena los documentos por fecha de vencimiento.
* El panel principal genera avisos para los documentos vencidos o que vencen en los próximos 30 días.
* Los datos se guardan en `localStorage` bajo `camperlog.vehicle`, con la forma `{ version: 1, vehicle, documents }`. Es un almacén independiente del resto.

## Base de datos y backend

El diseño completo del sistema está documentado en `docs/`. Los scripts en `database/` crean el esquema **PostgreSQL 16** con 13 tablas, 12 claves foráneas, 10 permisos, 17 asignaciones rol-permiso y datos iniciales alineados con la maqueta (cómo ejecutarlos: [Puesta en marcha](#1-base-de-datos)). La API REST en `backend/` usa **PHP 8.6**, PDO y autenticación **JWT**: el esqueleto (`Core`, `Config`, front controller) está listo y verificado; el resto de capas y endpoints están pendientes — estado real en [`docs/estado.md`](docs/estado.md) y contrato en [`docs/api-contract.md`](docs/api-contract.md).

## Estructura del repositorio

```text
CamperLog/
├── .gitignore
├── README.md
├── database/
│   ├── camperlog_bd.sql           # Esquema PostgreSQL 16 (13 tablas, 12 FKs, roles y permisos)
│   ├── camperlog_datos.sql        # Datos iniciales (seed)
│   ├── schema.sql · seed.sql · migrations.sql   # ⚠ placeholders vacíos (ver docs/estado.md)
│   └── migrations/
├── backend/
│   ├── .env.example               # Plantilla → copiar a .env (nunca se versiona .env)
│   ├── public/                    # Punto de entrada HTTP de la API
│   ├── src/
│   │   ├── Config/
│   │   ├── Auth/
│   │   ├── Middleware/
│   │   ├── Controllers/
│   │   ├── Services/
│   │   └── Repositories/
│   └── tests/
├── frontend/
│   ├── index.html
│   ├── login.html
│   ├── app.html
│   ├── package.json
│   ├── tests/                   # Pruebas de servicios y regresión
│   ├── assets/
│   │   └── icons.svg            # Sprite de iconos SVG
│   ├── css/
│   │   ├── tokens.css           # Variables de diseño y orden de capas
│   │   ├── base.css             # Reset, tipografía y utilidades
│   │   ├── components.css         # Botones, tarjetas, formularios, tablas, diálogos
│   │   ├── public.css             # Web pública y layouts compartidos
│   │   ├── auth.css               # Acceso y registro
│   │   └── app.css                # Shell privado, dashboard y páginas internas
│   └── js/
│       ├── main-public.js       # Entrada pública
│       ├── main-login.js        # Entrada de acceso
│       ├── main-app.js          # Entrada privada y rutas protegidas
│       ├── core/
│       │   ├── auth.js            # Sesión, login, registro pendiente y guard
│       │   ├── router.js          # Router por hash con rutas parametrizadas
│       │   ├── format.js          # Formatos es-ES, fechas y escape de HTML
│       │   ├── breakdowns.js      # Estados, orden, etiquetas y alertas de averías
│       │   ├── documents.js       # Vencimientos, estados, orden y alertas
│       │   ├── expenses.js        # Categorías y cálculos de gastos
│       │   ├── maintenance.js     # Estados, orden, vencimientos y alertas
│       │   ├── vehicle.js         # Campos de la ficha y etiquetas
│       │   ├── geo.js             # Fórmula de Haversine
│       │   ├── trips.js           # Estados, días y agrupación de rutas
│       │   ├── route-tracker.js   # GPS real con respaldo simulado
│       │   └── http.js            # Cliente HTTP preparado para la API REST
│       ├── data/
│       │   ├── mock.js            # Datos de ejemplo de toda la aplicación
│       │   └── services.js        # API de servicios y persistencia de módulos
│       ├── components/
│       │   ├── icon.js            # <cl-icon>
│       │   ├── kpi.js             # <cl-kpi>
│       │   ├── progress.js        # <cl-progress>
│       │   ├── field.js           # <cl-field>
│       │   ├── toast.js           # Avisos flotantes
│       │   └── domain/            # Tarjetas y formularios de viaje, ruta, gasto, avería, mantenimiento y documentos
│       ├── layout/
│       │   ├── public-nav.js      # <cl-public-nav>
│       │   ├── public-footer.js   # <cl-public-footer>
│       │   ├── app-sidebar.js     # <cl-app-sidebar>
│       │   └── mobile-nav.js      # <cl-mobile-nav>
│       └── pages/
│           ├── public/            # Portada, Acerca de y Registro
│           ├── auth/              # Login
│           └── app/               # Páginas privadas y detalle de viaje
└── docs/                        # Memoria y documentación del proyecto
```

## Decisiones de arquitectura

* **Componentes nativos con light DOM:** Los Web Components renderizan HTML normal, por lo que comparten las variables y estilos globales.
* **Servicios como frontera:** Las páginas solo llaman a `frontend/js/data/services.js`. Sustituir los mocks por `fetch` mediante `frontend/js/core/http.js` no requiere cambiar las páginas.
* **CSS por capas:** `@layer tokens, base, components, layout, pages, utilities` evita conflictos de especificidad y mantiene el orden de carga.
* **Estado mínimo:** Solo la sesión, los viajes, las rutas, los gastos, el mantenimiento, las averías y el vehículo se persisten en `localStorage`. El resto de datos de ejemplo son un clon mutable en memoria que se reinicia en cada recarga.
* **Configuración por entorno:** Las variables sensibles y de conexión a base de datos se gestionan mediante `.env` (plantilla en `.env.example`) y nunca se suben al repositorio.
* **Backend sin framework:** La API REST se construye a mano en PHP 8.6 sobre las capas `Config`, `Core`, `Auth`, `Middleware`, `Controllers`, `Services` y `Repositories`, con PDO y JWT propio (HS256, mediante `hash_hmac()`). Mantiene la filosofía *sin dependencias* del frontend y permite explicar cada capa en la memoria en lugar de ocultarlas detrás de un framework.