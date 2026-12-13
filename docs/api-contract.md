# Contrato de la API REST — CamperLog

Contrato **independiente del stack**: define URLs y JSON, no cómo se implementa.
Es la referencia única al construir el backend y al conectar `frontend/js/core/http.js`.

> Vuelco del §4 original de `AGENTS.md`. Ver también `docs/estado.md`.

---

## 1. Convención de rutas

- Prefijo fijo: **`/api`**. Recursos en **plural**, en inglés: `/api/trips`, `/api/expenses`.
- Sin verbos en la URL salvo acciones explícitas: `POST /api/trips/{id}/finalize`.
- Identificadores numéricos en la BD; el frontend puede usar ids de string en modo maqueta.
- Filtrado por query string: `GET /api/expenses?tripId=12`.

## 2. Formato de respuesta

```jsonc
// Éxito (200 / 201 / 204)
{ "data": [ … ] }        // colección
{ "data": { … } }        // objeto único
// 204 → cuerpo vacío

// Error (400 / 401 / 403 / 404 / 405 / 409 / 500)
{
  "error": {
    "code": "VALIDATION_ERROR",     // SCREAMING_SNAKE_CASE
    "message": "El correo ya existe.", // legible para el usuario, en español
    "fields": { "email": "Correo ya registrado." }  // opcional, por campo
  }
}
```

| Status | Código | Cuándo |
| --- | --- | --- |
| 400 | `VALIDATION_ERROR` | Falta un campo o no cumple el CHECK de la BD |
| 401 | `UNAUTHENTICATED` | Sin token o token expirado |
| 403 | `FORBIDDEN` | Token válido pero el rol no tiene el permiso |
| 404 | `NOT_FOUND` | Recurso inexistente o de otro usuario |
| 405 | `METHOD_NOT_ALLOWED` | La ruta existe pero no admite ese método HTTP |
| 409 | `CONFLICT` | Violación de unicidad (email, matrícula) |
| 500 | `INTERNAL_ERROR` | Fallo inesperado — **sin filtrar stack trace al cliente** |

## 3. Autenticación (JWT)

- `POST /api/auth/login` con `{ email, password }` → `{ data: { token, user } }`.
- Peticiones autenticadas: cabecera `Authorization: Bearer <token>`.
- `GET /api/auth/me` → usuario del token (valida la sesión).
- **Logout es del cliente**: se descarta el token. No hay endpoint de invalidación.
- El token lleva `sub` (id de usuario) y `rol`. **Nunca** la contraseña.
- Contraseñas: `password_hash()` de PHP (bcrypt/argon2). **Nunca** en texto plano,
  nunca en logs, nunca en respuestas.

## 4. Recursos y mapeo con el frontend

Derivado de las **30 funciones** que el frontend ya importa de
`frontend/js/data/services.js` (11 archivos). El backend debe cubrir exactamente esto:

| Recurso | Endpoints | Servicios frontend |
| --- | --- | --- |
| **auth** | `POST /auth/login` · `GET /auth/me` | `findUserByEmail`, `login` |
| **users** | `GET /users` · `POST /users` · `PATCH /users/{id}` · `DELETE /users/{id}` | `createUser`, `updateUser`, `deleteUser`, `findUserByEmail`, `getAdminData` |
| **trips** | `GET /trips` · `POST /trips` · `GET /trips/{id}` · `PATCH /trips/{id}` · `DELETE /trips/{id}` · `POST /trips/{id}/finalize` | `getTrips`, `createTrip`, `getTripDetail`, `updateTrip`, `deleteTrip`, `finalizeTrip` |
| **routes** | `POST /trips/{id}/routes` · `DELETE /trips/{id}/routes/{rid}` | `addRoute`, `deleteRoute` |
| **expenses** | `GET /expenses` · `POST /expenses` · `PATCH /expenses/{id}` · `DELETE /expenses/{id}` · `GET /expenses/categories` | `getExpenses`, `addExpense`, `updateExpense`, `deleteExpense`, `getExpenseCategories` |
| **maintenance** | `GET /maintenance` · `POST /maintenance` · `PATCH /maintenance/{id}` · `DELETE /maintenance/{id}` | `getMaintenance`, `addMaintenance`, `updateMaintenance`, `deleteMaintenance`, `setMaintenanceEstado` |
| **breakdowns** | `GET /breakdowns` · `POST /breakdowns` · `PATCH /breakdowns/{id}` · `DELETE /breakdowns/{id}` | `getBreakdowns`, `addBreakdown`, `updateBreakdown`, `deleteBreakdown`, `setBreakdownEstado` |
| **vehicle** | `GET /vehicle` · `PATCH /vehicle` | `getVehicle`, `updateVehicle` |
| **documents** | `GET /vehicle/documents` · `POST /vehicle/documents` · `PATCH /vehicle/documents/{id}` · `DELETE /vehicle/documents/{id}` | `getDocuments`, `addDocument`, `updateDocument`, `deleteDocument` |
| **dashboard** | `GET /dashboard` · `GET /dashboard/alerts` · `GET /trips?recent=1` | `getDashboard`, `getAlerts`, `getRecentTrips` |
| **incidencias** | `GET /incidencias` · `POST /incidencias` · `PATCH /incidencias/{id}` | `createTicket`, `updateTicket` |

Notas:

- `setMaintenanceEstado` / `setBreakdownEstado` se resuelven con `PATCH {id}`
  enviando solo `{ estado }` — no hace falta endpoint aparte.
- **Naming `incidencias` vs `tickets`:** la BD usa `incidencias` (fuente de verdad ya
  construida) y el frontend llama a estas entidades *tickets*. **Se usa
  `/api/incidencias`** y `services.js` hace de traductor. No renombrar la tabla.
- `getExpenseCategories` es una lista cerrada y estática: puede resolverse en el
  cliente desde `core/expenses.js` sin petición de red.

## 5. Implementado hasta la fecha

Solo `GET /api/health` (devuelve `{data:{status,php,time}}`) — esqueleto en
`backend/src/Core/`. El resto de endpoints está **pendiente**; ver `docs/estado.md`.
