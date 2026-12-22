# Contrato de API — LigaDN Backend

Referencia de los endpoints disponibles hoy: método, autenticación, cuerpo de la petición y forma exacta de la respuesta — leída directamente del código de los controllers (`app/Http/Controllers`), los modelos (`app/Models`) y `routes/api.php`.

> Actualizado el 17 sep 2026, rama `devBackendDavid`, adoptando [`ContratoFront/CONTRATO-FIXTURE.md`](./ContratoFront/CONTRATO-FIXTURE.md) (Opción A: el backend adopta sus nombres — `round_number`, `leg`, `stage` RE/EL, `status_match`, `local_team`/`visitor_team`, `local_goals`/`visitor_goals`). Antes respondía a [`BACKEND-PENDIENTES.md`](./ContratoFront/BACKEND-PENDIENTES.md). Si el backend cambia, este documento puede quedar desactualizado — ante la duda, el código manda.

## Convenciones generales

| | |
|---|---|
| **Base URL** | `http://<host>/api` |
| **Autenticación** | `Authorization: Bearer <token>` (Sanctum) |
| **Escrituras** | Siempre `POST` — no hay verbos `PUT`/`DELETE` reales. Crear/actualizar/eliminar son todos `POST` con distinto sufijo en la URL (`-create`, `-update/{id}`, `-delete/{id}`) |
| **Listas (GET índice)** | Devuelven un **arreglo JSON directo**, nunca envuelto en `{ data }` |
| **Detalle de un recurso** | Se envuelve como `{ "data": {…} }` |
| **Crear / Actualizar** | Responden `{ "mensaje", "data" }` (201 / 200) |
| **Eliminar** | La forma varía por controller — revisa cada endpoint, no asumas una estructura única |
| **Borrado lógico** | La mayoría usa `status`/`estado` con `'V'` = vigente, `'E'` = eliminado. `equipos` usa `estado`; `championship_teams` usa `A/I/E/D/R` (ver [Modelo de datos](#modelo-de-datos)) |
| **Errores típicos** | `404` no encontrado · `422` validación · `500` con `{ "error", "detalles" }` (mensaje crudo de la excepción) |

## Qué cambió en esta versión (adopción de `CONTRATO-FIXTURE.md`, Opción A)

Cambio de nombres, no solo de agregados — rompe con la versión anterior de este documento:

| Antes | Ahora |
|---|---|
| `round` | `round_number` |
| `stage`: `'regular'` \| `'playoff'` | `stage`: `'RE'` \| `'EL'` |
| `is_played` (bool) | `status_match`: `'PR'` \| `'AP'` \| `'SU'` \| `'JU'` |
| `home_team_id`/`away_team_id`, `home_team`/`away_team` | `local_team_id`/`visitor_team_id` (ya eran así en la BD), `local_team`/`visitor_team` embebidos completos |
| `home_score`/`away_score` | `local_goals`/`visitor_goals` |
| `match_time` (columna propia) | eliminada: la hora sale de `playing_schedule_id` → `playing_schedule.start_time` |
| `court` (alias de `field_number`) | eliminado: se usa `field_number` directo |
| `/championship-category-fixture*` | `/match-category`, `/match-fixture-preview`, `/match-fixture-generate`, `/match-fixture-delete` |
| `-fixture-regenerate` (una llamada) | `-fixture-delete` + `-fixture-generate` (dos llamadas, cada una con su confirmación) |
| Capacidad insuficiente → `warnings`, genera partidos "incompletos" | Capacidad insuficiente → **`422`, no genera nada** |
| Nueva: `leg` (1=ida, 2=vuelta) | columna nueva en `matches` |
| Nueva: `seed` en preview/generate | sorteo de equipos reproducible — el mismo `seed` da el mismo fixture |
| Nueva: `match-close` / `match-reopen` | **no estaban en el contrato del frontend** — resuelven la pregunta 9.1 (nadie podía cerrar un partido). Vocalía los usa para el acta; `match-update` ya no cierra partidos. |

| Pendiente | Estado |
|---|---|
| **P0** `$fillable` en `matches` y `match_details` | ✅ Resuelto. Las escrituras de Partidos y Detalle ya funcionan. |
| **1.1** `GET /championship-team/{championship_category_id}` | ✅ Nuevo, con equipo embebido, `matches_count` y `can_remove`. |
| **1.2** Validar cupo | ✅ `422`. Con bloqueo de fila: dos administradores a la vez no pueden pasarse del cupo. |
| **1.3** Validar duplicados | ✅ `422`. |
| **1.4** Inscribir varios en una transacción | ✅ `championship-team-create` acepta `equipo_ids[]`, todo o nada. |
| **1.5** Reinscribir un equipo retirado | ✅ Reactiva la fila existente, no crea otra. |
| **1.6** Bloquear retiro con partidos | ✅ `422`, en `-delete` y también en `-update` si se pasa a E/D/R. |
| **1.7** `player-create` descartaba `birthdate` | ✅ Resuelto. |
| **P2** `two_legs` y `qualifiers_count` | ✅ En create/update de la unidad (y en `championship-create` para torneos únicos) y en su lectura. |
| **P3** Fixture, Eliminatoria, Clasificación, Ajustes | ✅ Todos los endpoints de §3.1–3.4. |
| **Penales** en eliminatoria | ✅ `home_penalties`/`away_penalties` en `match-update`. Un cruce empatado se define por penales. |
| Validación de `match-detail-*` | ✅ Partido vigente y abierto, equipo del partido, jugador del equipo, sanción vigente. |
| Validación de catálogos | ✅ `category`, `rol`, `vocalia`, `playing-schedule` y `referee-sanction`. |
| Fecha de vocalía | ✅ Se guardaba en una columna mal escrita y se perdía; ahora queda en `date_vacalia`. |
| Inscripciones duplicadas (competencia 4) | ✅ Limpiadas: 4 inscripciones vigentes en vez de 12. Las copias quedaron en `status = 'E'`. |
| Fases de torneo duplicadas | ✅ Las 3 copias sin uso quedaron en `status = 'E'`: `GET /tournament-phase` devuelve 3. |
| Catálogos duplicados | ✅ Roles, vocalías, horarios y sanciones tenían 2 filas idénticas; la copia (id 2) quedó en `status = 'E'`. |
| Competencia 1 bloqueada | ✅ Sus 2 partidos de prueba del seeder (equipos inexistentes) y sus 6 eventos quedaron en `status = 'E'`: ya puede generar su fixture. |

**Tres errores que no estaban en la lista y que salieron al probar**, también resueltos:

- `GET /championship-team`, `GET /match` y `GET /match-detail` respondían **500**: usaban relaciones que no existían en los modelos. La versión anterior de este documento decía que `/match` y `/match-detail` funcionaban; no era cierto.
- `GET /view-posiciones`, `/view-goleadores` y `/view-sanciones` respondían **500**: la ruta apuntaba a una clase interna de Laravel con el mismo nombre (`ViewController`) en vez de al controller del proyecto.
- Las rutas estaban cacheadas (`route:cache`), así que ningún cambio en `routes/api.php` tenía efecto. Se limpió la caché. **Si alguien vuelve a correr `php artisan route:cache`, hay que repetirlo después de cada cambio de rutas.**

## Decisiones sobre las preguntas abiertas

Confirmadas por el backend el 16 sep 2026.

| # | Pregunta | Decisión |
|---|---|---|
| 1 | ¿Resultados por Fixture o por Vocalía? | **Por Vocalía.** Los goles son eventos `GOL` en `match_details` y el marcador se **calcula**, no se guarda. `match-update` (Fixture) solo toca fecha, horario, cancha, observaciones y `status_match` PR/AP/SU. Cerrar el partido (`status_match = 'JU'`) es un endpoint aparte, `match-close`, para que Fixture nunca lo haga sin querer. |
| 2 | ¿Clasificados que no son potencia de 2? | Se permite. El cuadro se completa a la siguiente potencia de 2 y **los mejores sembrados pasan directo** a la ronda siguiente. Con 6 clasificados: 1º y 2º esperan en semis. |
| 3 | ¿Un equipo retirado puede volver? | Sí, **reactivando su fila** (la opción recomendada por el frontend). Un equipo tiene como máximo una inscripción por competencia. |
| 4 | ¿Qué pasa con los partidos de un equipo retirado a mitad de campeonato? | No puede pasar: por 1.6, un equipo con partidos en la competencia **no se puede retirar**. Hay que eliminar o regenerar el fixture primero. |
| 5 | ¿Cómo se define un cruce de eliminatoria empatado? | **Por penales**, registrados en el partido (`home_penalties`/`away_penalties`), no como eventos de jugador. |
| 6 (CONTRATO-FIXTURE §9.1) | ¿Quién marca un partido como jugado? | **Vocalía, con `match-close`** (no existía en el contrato del frontend — lo creamos). `match-update` (Fixture) rechaza `status_match = 'JU'`. |
| 7 (§9.2) | ¿El descanso con equipos impares se guarda? | No se guarda fila. La vista previa lo muestra en `bye_team`; una vez generado, se calcula como "inscritos menos los que juegan esa fecha". |
| 8 (§9.3) | ¿Un partido aplazado mantiene su `round_number`? | Sí. `match-update` con `status_match: 'AP'` no cambia `round_number`: la fecha 4 sigue siendo la fecha 4 aunque se juegue semanas después. |
| 9 (§9.4) | ¿Dos categorías comparten cancha? | Sí, se asume que sí: los choques de cancha y de "equipo ya juega ese día" (`match-create`/`match-update`) miran **toda la liga**, no solo la categoría. |

## ⚠️ Antes de integrar

1. **[SOLO LECTURA]** Fases de Torneo (`tournament_phases`) no tiene `create`/`update`/`delete` expuestos — solo `GET /tournament-phase`. Las fases se cargan hoy por seeder.
2. **[FORMATO]** No existe verbo `DELETE` ni `PUT`: todo lo que no es `GET` se manda por `POST`, incluyendo actualizar y eliminar.
3. **[PARTIDO CERRADO]** Con `status_match = 'JU'` no se pueden registrar, corregir ni eliminar eventos, ni corregir penales, ni reprogramar (salvo `observations`): primero se reabre con `POST /match-reopen/{match_id}`.
4. **[ESTADÍSTICAS GLOBALES]** `/view-posiciones`, `/view-goleadores` y `/view-sanciones` suman todo el sistema, sin distinguir competencia. Para una competencia usa `GET /championship-category-standings/{id}`.

## Índice

- [Autenticación](#autenticación)
- [Equipos](#equipos)
- [Jugadores](#jugadores)
- [Campeonatos](#campeonatos)
- [Categorías de Campeonato](#categorías-de-campeonato)
- [Equipos por Campeonato](#equipos-por-campeonato)
- [Fixture](#fixture)
- [Eliminatoria](#eliminatoria)
- [Clasificación](#clasificación)
- [Partidos](#partidos)
- [Detalle de Partidos](#detalle-de-partidos)
- [Categorías](#categorías)
- [Fases de Torneo](#fases-de-torneo)
- [Horarios de Juego](#horarios-de-juego)
- [Sanciones a Árbitros](#sanciones-a-árbitros)
- [Vocalías](#vocalías)
- [Roles](#roles)
- [Estadísticas Públicas](#estadísticas-públicas)
- [Modelo de datos](#modelo-de-datos)

---

## Autenticación

Único grupo con rutas públicas. El token de `/login` es un Personal Access Token de Sanctum: mándalo en cada llamada protegida como `Authorization: Bearer <token>`.

### `POST /login` — 🌐 pública

Autentica con email + password y devuelve un token Sanctum (no expira salvo logout).

**Cuerpo de la petición**

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `email` | string | sí | formato email |
| `password` | string | sí | |

**200 OK**
```json
{
  "status": "success",
  "message": "¡Bienvenido al sistema!",
  "data": {
    "token": "1|Xh3k...",
    "user": { "id": 1, "nombre": "Liga Deportiva Barrial", "email": "..." }
  }
}
```
Otras respuestas: `404` email no registrado · `401` contraseña incorrecta · `422` faltan campos.

### `POST /logout` — 🔒 token

Revoca el token actual (el que se usó para autenticar esta llamada). Sin cuerpo.

**200 OK**
```json
{ "message": "Sesión cerrada correctamente" }
```

### `GET /user` — 🔒 token

Devuelve el usuario autenticado (según el token). `password` y `remember_token` vienen ocultos por el modelo.

**200 OK**
```json
{
  "id": 1, "ci": "0000000000", "name": "Liga Deportiva Barrial",
  "last_name": "Divino Niño", "email": "...", "rol": "Administrador", "...": "…"
}
```

---

## Equipos

Entidad global del equipo. El estado de participación en un campeonato concreto **no** vive aquí — vive en [Equipos por Campeonato](#equipos-por-campeonato).

### `GET /equipo` — 🔒 token

Lista equipos con `estado = 'V'`.

**200 OK**
```json
[
  { "equipo_id": 3, "nombre_completo": "Club Atlético Ciclón", "nombre_corto": "C.A. Ciclón",
    "abrebiatura": "AC", "genre": "M", "estado": "V", "...": "…" }
]
```

### `POST /equipo-create` — 🔒 token

Crea un equipo. Valida y rechaza con 422 si faltan datos.

**Cuerpo de la petición**

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `nombre_completo` | string | sí | máx 255 |
| `nombre_corto` | string | no | |
| `abrebiatura` | string | no | |
| `descripcion` | string | no | máx 500 |
| `imagen` | string (URL) | no | |
| `genre` | `'M'` \| `'F'` | no | |
| `estado` | string | no | default `'V'` |

**201 Created**
```json
{ "mensaje": "Equipo creado con éxito", "data": { "equipo_id": 9, "nombre_completo": "…", "estado": "V", "...": "…" } }
```
Otras respuestas: `422` falta `nombre_completo` o `genre` inválido · `500` error de BD.

### `POST /equipo-update/{equipo_id}` — 🔒 token

Actualiza cualquier campo permitido (protegido por `$fillable`: nombre_completo, nombre_corto, abrebiatura, descripcion, imagen, genre, estado).

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `genre` | `'M'` \| `'F'` | no | único campo validado |
| …otros | — | no | aceptados sin validar |

**200 OK**
```json
{ "mensaje": "Equipo actualizado con éxito", "data": { "equipo_id": 9, "...": "…" } }
```
Otras respuestas: `404` no existe · `422` genre inválido.

### `POST /equipo-delete/{equipo_id}` — 🔒 token

Borrado lógico: pone `estado = 'E'`. Sin cuerpo.

**200 OK**
```json
{ "status": "success", "mensaje": "Equipo eliminado correctamente (lógicamente)", "data": {"...":"…","estado":"E"} }
```
Otras respuestas: `404` no existe.

---

## Jugadores

### `GET /player` — 🔒 token

Lista jugadores con `status = 'V'`.

**200 OK**
```json
[ { "player_id": 1, "equipo_id": 3, "name": "…", "shirt_number": 10, "status": "V", "...": "…" } ]
```

### `GET /player-team/{equipo_id}` — 🔒 token

Lista los jugadores (`status='V'`) de un equipo concreto.

**200 OK**
```json
[ { "player_id": 1, "equipo_id": 3, "name": "…" } ]
```

### `POST /player-create` — 🔒 token

Crea un jugador. Rechaza duplicados por CI o por dorsal repetido dentro del mismo equipo.

**Cuerpo de la petición**

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `equipo_id` | int | no | no se valida que exista |
| `ci` | string | no | usado para chequear duplicado |
| `name` / `last_name` | string | no | |
| `birthdate` | date | no | se guarda tal como se envía |
| `shirt_number` | int | no | único por equipo |
| `player_position` | string | no | |
| `genre` | `'M'` \| `'F'` | no | |
| `is_captain` | bool | no | |

**201 Created**
```json
{ "mensaje": "Jugador creado", "data": { "player_id": 5, "birthdate": "1995-04-12", "...": "…" } }
```
Otras respuestas: `400` CI o dorsal duplicado · `422` genre inválido.

### `POST /player-update/{player_id}` — 🔒 token

Actualiza cualquier campo `$fillable` del jugador.

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `genre` | `'M'` \| `'F'` | no | único campo validado |

**200 OK**
```json
{ "mensaje": "Actualizado", "data": {"...":"…"} }
```
Otras respuestas: `404` no encontrado · `422` genre inválido.

### `POST /player-delete/{player_id}` — 🔒 token

Borrado lógico: `status = 'E'`. Sin cuerpo.

**200 OK**
```json
{ "mensaje": "Eliminado lógicamente" }
```
Otras respuestas: `404` no existe.

> ⚠️ A diferencia de casi todos los demás `delete`, esta respuesta **no** trae `data` con el registro actualizado.

---

## Campeonatos

Un campeonato es `type: 'unique'` (una sola competencia) o `'categories'` (varias, una por categoría). Crear uno `unique` crea también su unidad de competencia en la misma transacción.

### `GET /championship` — 🔒 token

Lista campeonatos (`status='V'`) con campos calculados: `type_label`, `total_categorias`, `is_configured`, `primary_action`.

**200 OK**
```json
[ { "championship_id": 1, "name": "Campeonato Apertura 2026", "type": "categories", "total_categorias": 3, "primary_action": {"action":"configure_categories","...":"…"} } ]
```

### `GET /championship-active` — 🔒 token

Igual que arriba, filtrado además por `status_championship = 'AC'` (en curso). Misma forma que `/championship`.

### `GET /championship-unique/{championship_id}` — 🔒 token

Igual filtro que arriba + `championship_id`.

> ⚠️ Sigue devolviendo un **arreglo** (de 0 o 1 elementos), no un objeto suelto — a pesar del nombre "unique".

### `GET /championship-context/{championship_id}` — 🔒 token

Cabecera de contexto para la pantalla interna: breadcrumb, unidades de competencia y siguiente paso sugerido.

**200 OK**
```json
{
  "data": {
    "championship_id": 1, "name": "…", "breadcrumb": [ {"label":"Torneos","...":"…"} ],
    "competition_units": [ {"...":"…"} ],
    "totals": { "categorias": 3, "equipos": 8, "partidos": 2 },
    "next_step": { "action": "configure_categories", "label": "…" }
  }
}
```
Otras respuestas: `404` no existe o fue eliminado.

### `POST /championship-create` — 🔒 token

`user_id` se toma del token, no se envía. Si `type=unique` exige fase y cupo y crea la unidad de competencia junto con el campeonato.

**Cuerpo de la petición**

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `name` | string | sí | máx 255 |
| `type` | `'unique'` \| `'categories'` | sí | |
| `start_date` / `end_date` | date | no | end ≥ start |
| `description` | string | no | máx 500 |
| `image` | string | no | sin validar formato |
| `tournament_phases_id` | int | si `type=unique` | debe existir |
| `max_teams` | int | si `type=unique` | mín 2 |
| `two_legs` | bool | no | solo `type=unique`. Default `false` |
| `qualifiers_count` | int | si `type=unique` y la fase es "Todos contra todos + Eliminatoria" | mín 2, ≤ `max_teams`. Se ignora (queda `null`) si la fase no tiene eliminatoria |

**201 Created**
```json
{
  "mensaje": "Campeonato creado con éxito",
  "data": { "championship_id": 5, "...": "…" },
  "competition_unit": { "championship_category_id": 9, "two_legs": false, "qualifiers_count": 4, "display_name": "Torneo Único" },
  "next_step": { "action": "go_competition_unit", "...": "…" }
}
```
Otras respuestas: `422` con `detalles` por campo.

### `POST /championship-update/{championship_id}` — 🔒 token

No permite cambiar `type`, `championship_id` ni `user_id`.

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `name` | string | no | |
| `start_date` / `end_date` | date | no | end ≥ start |
| `description` | string | no | máx 500 |

**200 OK**
```json
{ "message": "Actualizado correctamente", "mensaje": "Actualizado correctamente", "data": {"...":"…"} }
```
Otras respuestas: `404` · `422`.

> ⚠️ La respuesta trae `message` **y** `mensaje` a la vez (duplicado, no es error tuyo) — usa el que te convenga.

### `POST /championship-delete/{championship_id}` — 🔒 token

Pone `status = 'E'` y en cascada también elimina (lógicamente) todas sus unidades de competencia vigentes.

**200 OK**
```json
{ "message": "Campeonato eliminado (Lógico)", "mensaje": "Campeonato eliminado (Lógico)" }
```
Otras respuestas: `404`.

> ⚠️ Esta respuesta no incluye `data`.

---

## Categorías de Campeonato

"Unidad de competencia": una fila de `championship_categories`. En torneos por categorías hay varias; en torneos únicos hay exactamente una, con `category_id = null`.

**Formato de la fase.** Cada unidad expone de qué tipo es su fase, como dato y no como texto, para que el frontend no tenga que leer el nombre:

| `tournament_phase_has_round_robin` | `tournament_phase_has_elimination` | Fase | Pide `qualifiers_count` |
|---|---|---|---|
| `true` | `false` | Todos contra todos | No (se guarda `null`) |
| `true` | `true` | Todos contra todos + Eliminatoria | **Sí** |
| `false` | `true` | Eliminatoria | No (si falta, pasan todos los inscritos) |

### `GET /championship-category/{championship_id}` — 🔒 token

Unidades vigentes de un campeonato, con `teams_count`, `matches_count`, `slots_available`, `is_full`, `can_delete`, `two_legs`, `qualifiers_count` y el formato de la fase.

**200 OK**
```json
[ { "championship_category_id": 2, "display_name": "Senior - Masculino", "teams_count": 2, "max_teams": 8,
    "slots_available": 6, "is_full": false, "two_legs": false, "qualifiers_count": 4,
    "tournament_phase_has_round_robin": true, "tournament_phase_has_elimination": true } ]
```

### `GET /championship-category-detail/{championship_category_id}` — 🔒 token

Detalle de una unidad: breadcrumb, menú lateral contextual, bloque `fixture` (para que el resto del workspace sepa que hay fixture sin pedir la lista completa) y siguiente paso.

**200 OK**
```json
{ "data": { "championship_category_id": 2, "two_legs": false,
    "menu": [ {"key":"fixture","enabled":true,"disabled_reason":null} ],
    "fixture": { "generated": true, "rounds_count": 11, "matches_count": 66, "played_count": 18,
                 "pending_count": 48, "incomplete_count": 2, "current_round": 4, "next_match_date": "2026-08-29" },
    "next_step": {"...":"…"} } }
```
Sin fixture: `"fixture": { "generated": false }`.

| Situación | `next_step.action` | `label` |
|---|---|---|
| Menos de 2 equipos | `go_teams` | Inscribir equipos |
| 2+ equipos, sin fixture | `go_fixture` | Generar el fixture |
| Con fixture, partidos pendientes | `go_fixture` | Ver la fecha `{current_round}` |
| Con fixture, todo jugado | `go_standings` | Ver la clasificación |

Otras respuestas: `404` no existe o fue eliminada.

### `POST /championship-category-create` — 🔒 token

Reglas de negocio activas: el campeonato debe estar vigente; único no admite `category_id` ni más de una unidad; por-categorías exige `category_id` y no permite duplicarla.

**Cuerpo de la petición**

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `championship_id` | int | sí | debe existir y estar vigente |
| `category_id` | int | si no es único | prohibido si es único |
| `tournament_phases_id` | int | sí | debe existir |
| `max_teams` | int | sí | mín 2 |
| `two_legs` | bool | no | ida y vuelta. Default `false` |
| `qualifiers_count` | int | si la fase es "Todos contra todos + Eliminatoria" | mín 2, ≤ `max_teams` |

**201 Created**
```json
{ "mensaje": "Categoría asignada al campeonato con éxito", "data": {"...":"…"}, "next_step": {"...":"…"} }
```
Otras respuestas: `422` reglas de negocio (campeonato ya configurado, categoría duplicada, etc.) con `detalles` por campo, y:
```json
{ "error": "Datos inválidos", "detalles": { "qualifiers_count": ["Debe indicar cuántos equipos clasifican a la eliminatoria."] } }
```

### `POST /championship-category-update/{championship_category_id}` — 🔒 token

No permite mover la unidad de campeonato (`championship_id` se ignora). Bloquea reducir `max_teams` por debajo de los equipos ya inscritos y cambiar de fase si ya hay partidos.

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `category_id` | int | no | |
| `tournament_phases_id` | int | no | |
| `max_teams` | int | no | mín 2 |
| `two_legs` | bool | no | bloqueado si ya hay partidos |
| `qualifiers_count` | int | no | bloqueado si ya se generó el cuadro de eliminatoria |

**200 OK**
```json
{ "mensaje": "Configuración actualizada con éxito", "data": {"...":"…"} }
```
Otras respuestas: `404` · `422` con `detalles` (cupo insuficiente, fixture ya generado, categoría duplicada), y:
```json
{ "error": "Datos inválidos", "detalles": { "two_legs": ["No puede cambiar ida y vuelta porque ya existen 66 partidos programados. Elimine el fixture primero."] } }
{ "error": "Datos inválidos", "detalles": { "qualifiers_count": ["No puede cambiar los clasificados porque el cuadro de eliminatoria ya fue generado."] } }
```

### `POST /championship-category-delete/{championship_category_id}` — 🔒 token

Bloquea si ya hay partidos registrados, o si es la única unidad de un torneo único.

**200 OK**
```json
{ "status": "success", "mensaje": "Categoría desvinculada del campeonato correctamente", "data": {"...":"…","status":"E"} }
```
Otras respuestas: `404` · `422` si tiene partidos o es la unidad de un torneo único.

---

## Equipos por Campeonato

Tabla de inscripción (`championship_teams`). Cada fila liga un `equipo_id` a una unidad de competencia con su propio `status`: un mismo equipo puede estar **Activo** en un campeonato y **Retirado** en otro. Un equipo tiene **como máximo una fila** por unidad: retirarlo y volver a inscribirlo reactiva la misma fila.

| `status` | Significado | ¿Ocupa cupo? |
|---|---|---|
| `A` | Activo | Sí |
| `I` | Inactivo | Sí |
| `E` | Eliminado por resultado deportivo | No |
| `D` | Descalificado | No |
| `R` | Retirado | No |

### `GET /championship-team` — 🔒 token

Todas las inscripciones del sistema en `A` o `I`, con `equipo` y `championship_category` cargados. Para una sola competencia usa el endpoint siguiente.

### `GET /championship-team/{championship_category_id}` — 🔒 token

Inscripciones vigentes (`A`/`I`) de **una** unidad, en orden de inscripción, con el equipo embebido completo. `can_remove` es `false` si el equipo ya tiene partidos en esta unidad — sirve para deshabilitar el botón de retirar antes de que el usuario lo intente.

**200 OK**
```json
[
  { "championship_team_id": 4, "championship_category_id": 2, "equipo_id": 8, "status": "A",
    "created_at": "2026-09-16T10:00:00.000000Z", "updated_at": "…",
    "matches_count": 11, "can_remove": false,
    "equipo": { "equipo_id": 8, "nombre_completo": "Independiente Cotocollao", "nombre_corto": "…",
                "abrebiatura": "IC", "imagen": "…", "imagen_url": "http://…/storage/…", "genre": "M", "estado": "V" } }
]
```
Otras respuestas: `404` la unidad no existe o fue eliminada.

### `POST /championship-team-create` — 🔒 token

Inscribe **un** equipo (`equipo_id`) o **varios** (`equipo_ids`), en una sola transacción: si uno rompe una regla, no se inscribe ninguno.

**Cuerpo de la petición**

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `championship_category_id` | int | sí | debe existir y estar vigente |
| `equipo_id` | int | uno de los dos | inscripción individual |
| `equipo_ids` | int[] | uno de los dos | inscripción múltiple, sin repetidos |
| `status` | `'A'` \| `'I'` | no | default `'A'` |

```json
{ "championship_category_id": 2, "equipo_ids": [8, 11, 14] }
```

**201 Created** — con `equipo_ids`:
```json
{ "mensaje": "3 equipos inscritos con éxito",
  "data": { "enrolled": [8, 11, 14], "reactivated": [11], "teams_count": 12, "max_teams": 12,
            "slots_available": 0, "is_full": true } }
```
`reactivated` lista los que ya habían estado inscritos y salieron (E/D/R): se reactivó su fila en vez de crear otra.

**201 Created** — con `equipo_id` (mismo formato que antes):
```json
{ "mensaje": "Equipo inscrito en el campeonato con éxito", "data": { "championship_team_id": 4, "equipo_id": 8, "status": "A", "...": "…" } }
```
Si el equipo se estaba reinscribiendo, `mensaje` es `"Equipo reinscrito en la competencia"` y `data` es la fila reactivada.

**422 — reglas de negocio**, todas con `detalles.equipo_id` (salvo la lista vacía, que va en `equipo_ids`):

| Situación | Mensaje |
|---|---|
| Lista vacía | `"Debe seleccionar al menos un equipo."` |
| Cupo lleno | `"El cupo está completo: el máximo es 12 equipos."` |
| La lista supera el cupo libre | `"Solo quedan 3 cupos libres y se intentaron inscribir 5 equipos."` |
| Ya inscrito (A/I) | `"El equipo \"Real San Roque\" ya está inscrito en esta competencia."` |
| Equipo no activo | `"El equipo \"Real San Roque\" no está activo."` |
| Equipo inexistente | `"El equipo con id 99 no existe."` |
| La categoría ya tiene fixture | `championship_category_id`: `"No puede inscribir equipos: la categoría ya tiene fixture. Elimínelo primero."` |

### `POST /championship-team-update/{championship_team_id}` — 🔒 token

Solo se puede cambiar el `status` (p. ej. marcar `D` tras una sanción).

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `status` | `'A'\|'I'\|'E'\|'D'\|'R'` | no | pasar a `E`/`D`/`R` es un retiro: misma regla que `-delete` |

**200 OK**
```json
{ "mensaje": "Inscripción actualizada con éxito", "data": {"...":"…"} }
```
Otras respuestas: `404` · `422` status inválido, o equipo con partidos (ver `-delete`).

### `POST /championship-team-delete/{championship_team_id}` — 🔒 token

"Eliminar" es un cambio de estado, no un borrado. Por defecto es Retiro voluntario.

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `status` | `'E'\|'D'\|'R'` | no | default `'R'` (Retirado) — motivo real de salida |

**200 OK**
```json
{ "status": "success", "mensaje": "Equipo retirado del campeonato (R)", "data": {"...":"…","status":"R"} }
```

**422** si el equipo tiene partidos en esta unidad:
```json
{ "error": "Datos inválidos",
  "detalles": { "equipo_id": ["Independiente Cotocollao ya tiene 11 partidos programados. Elimine el fixture antes de retirarlo."] } }
```
Otras respuestas: `404` · `422` si envías un status que no es de salida.

---

## Fixture

Partidos de la **fase regular** (`stage = 'RE'`) de una categoría. Solo existe en fases con `tournament_phase_has_round_robin = true`; en "Eliminatoria" sola, estos endpoints responden `422`:

```json
{ "error": "Datos inválidos", "detalles": { "championship_category_id": ["El formato de esta competencia no tiene fase regular: use la generación de eliminatoria."] } }
```

**Cómo se arma.** Método del círculo (Berger): cada par de equipos se enfrenta exactamente una vez por vuelta, nadie juega dos veces la misma fecha, la localía queda repartida. Con equipos impares, uno descansa cada fecha (no se guarda fila para el descanso — el frontend lo calcula como "inscritos menos los que juegan"; la vista previa sí lo devuelve en `bye_team`, porque ahí todavía no hay filas). Con `two_legs = true` (de la categoría, no se envía en el body), la vuelta repite los cruces con local y visitante invertidos y `leg = 2`.

**Sorteo reproducible.** El orden inicial de los equipos es aleatorio. Se puede fijar con `seed`; sin `seed`, se genera uno al azar y **se devuelve en la respuesta**. El frontend reenvía ese mismo `seed` a `-generate` para que lo guardado sea exactamente lo que mostró la vista previa, no otro sorteo.

**Asignación de fecha, horario y cancha.** La primera fecha es el primer día de `match_days` desde `start_date`; cada fecha siguiente avanza una semana. Si `match_days` tiene más de un día, los partidos de esa fecha llenan primero el primero de la lista, después el siguiente. Dentro de cada día: horario × cancha, en el orden dado. Capacidad estricta — a diferencia de una versión anterior de este documento, **si no alcanzan los huecos, no se genera nada parcial: `422`**, no hay partidos "incompletos" por falta de cupo:

```
huecos por fecha = días de match_days × horarios × canchas
```

**Horarios y canchas son opcionales** (`FIXTURE-HORARIOS-CANCHAS-OPCIONALES.md`, reemplaza lo obligatorio de CONTRATO-FIXTURE.md §5.3/5.4). En la liga se sortean después, en reunión de dirigentes, y se cargan partido a partido con [`match-update`](#post-match-updatematch_id--token). Cada uno es independiente del otro:

| Se envía | Resultado |
|---|---|
| Ninguno de los dos | Cada partido queda con `playing_schedule_id: null` y `field_number: null`, solo con `match_date`. **No se valida capacidad.** Con varios `match_days`, los partidos de la fecha se reparten en bloques entre esos días, en el orden dado (6 partidos y `[6,7]` → 3 el sábado y 3 el domingo) |
| Solo `playing_schedule_ids` | Se asignan los horarios (rotando dentro del día); `field_number: null`. Sin validación de capacidad |
| Solo `field_numbers` | Se asignan las canchas (rotando); `playing_schedule_id: null`. Sin validación de capacidad |
| Los dos | Reparto completo día → horario → cancha, **con** validación de capacidad (`422` si no alcanzan) |

Un partido sin horario o sin cancha sale con `is_complete: false` y suma a `fixture.incomplete_count` del [detalle de la categoría](#get-championship-category-detailchampionship_category_id--token).

### Body de `-preview` y `-generate`

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `start_date` | date | sí | |
| `match_days` | int[] | sí | ISO-8601: `1` lunes … `6` sábado, `7` domingo |
| `playing_schedule_ids` | int[] | **no** | ids del catálogo `playing_schedule`, vigentes, en el orden en que se llenan. Ausente o `null` = sin horarios. Si se envía, no puede ir vacío |
| `field_numbers` | string[] | **no** | `["Cancha 1", "Cancha 2"]`. Ausente o `null` = sin canchas. Si se envía, no puede ir vacío |
| `seed` | int | no | para reproducir el mismo sorteo — lo devuelve `-preview` si no lo envías |

```json
{ "start_date": "2026-09-05", "match_days": [6] }
```
o, si ya se decidieron horarios y canchas:
```json
{ "start_date": "2026-09-05", "match_days": [6],
  "playing_schedule_ids": [1, 2, 3], "field_numbers": ["Cancha 1", "Cancha 2"] }
```

### `POST /match-fixture-preview/{championship_category_id}` — 🔒 token

Calcula **sin escribir nada**.

**200 OK**
```json
{ "data": {
    "teams_count": 12, "two_legs": false,
    "rounds_count": 11, "matches_per_round": 6, "matches_count": 66,
    "start_date": "2026-09-05", "end_date": "2026-11-14", "seed": 48213, "warnings": [],
    "rounds": [
      { "round_number": 1, "leg": 1, "bye_team": null, "matches": [
          { "match_date": "2026-09-05", "playing_schedule_id": 1, "schedule_details": "15:00", "field_number": "Cancha 1",
            "local_team": { "equipo_id": 5, "nombre_corto": "Ind. Cotocollao" },
            "visitor_team": { "equipo_id": 8, "nombre_corto": "Real S. Roque" } } ] } ] } }
```
`warnings` es informativo, no bloquea — hoy solo avisa si la última fecha cae después de `championships.end_date` (cuando el campeonato tiene fecha de cierre).

**422** — mismas reglas que `-generate` (tabla abajo), y `404` si la categoría no existe.

### `POST /match-fixture-generate/{championship_category_id}` — 🔒 token

Mismo body **+ `seed`** (el que devolvió `-preview`, para reproducir el mismo sorteo). Crea todos los partidos en una transacción: si falla uno, no queda ninguno.

**201 Created**
```json
{ "mensaje": "Fixture generado con éxito: 66 partidos en 11 fechas",
  "data": { "championship_category_id": 2, "rounds_count": 11, "matches_count": 66, "start_date": "2026-09-05", "end_date": "2026-11-14" },
  "next_step": { "action": "go_fixture", "label": "Ver el fixture", "championship_id": 1, "championship_category_id": 2 } }
```

**422:**

| Situación | Campo | Mensaje |
|---|---|---|
| Menos de 2 equipos inscritos | `championship_category_id` | `"Inscriba al menos 2 equipos para generar el fixture."` |
| Ya hay un fixture vigente | `championship_category_id` | `"Esta categoría ya tiene un fixture de 66 partidos. Elimínelo antes de generar uno nuevo."` |
| `match_days` vacío o fuera de 1–7 | `match_days` | `"Seleccione al menos un día de juego."` |
| `playing_schedule_ids` enviado pero vacío (`[]`) | `playing_schedule_ids` | `"Seleccione al menos un horario."` |
| Un horario no existe o está eliminado | `playing_schedule_ids` | `"El horario seleccionado no existe o fue eliminado."` |
| `field_numbers` enviado pero vacío (`[]`) | `field_numbers` | `"Indique al menos una cancha."` |
| No alcanzan los huecos (solo si se envían horarios **y** canchas) | `field_numbers` | `"Cada fecha tiene 6 partidos y solo hay 4 horarios disponibles (1 día × 2 horarios × 2 canchas). Agregue horarios o canchas."` |
| `start_date` inválida | `start_date` | `"La fecha de inicio no es válida."` |

### `POST /match-fixture-delete/{championship_category_id}` — 🔒 token

Borrado lógico de **todos** los partidos de fase regular de la categoría (`status = 'E'`). Zona de peligro: no hay "regenerar" en una sola llamada — eliminar y generar son dos acciones separadas, cada una con su propia confirmación. Sin cuerpo.

**200 OK**
```json
{ "status": "success", "mensaje": "Fixture eliminado: 66 partidos", "data": { "championship_category_id": 2, "deleted_count": 66 } }
```

**422:** `"No se puede eliminar el fixture: 4 partidos ya se jugaron."` · `"No se puede eliminar el fixture: hay partidos con goles o tarjetas registrados."` · `"Esta categoría no tiene fixture."`

### `GET /match-category/{championship_category_id}` — 🔒 token

Partidos vigentes de la categoría, lista plana (el agrupado por fecha lo hace el frontend). Reemplaza al viejo `GET /championship-category-fixture/{id}`, que ya no existe.

**Query params:** `stage` (`'RE'` default | `'EL'`) · `equipo_id` (filtro "solo mi equipo").

**Orden:** `round_number`, `match_date`, `playing_schedule_id`, `field_number`.

**200 OK**
```json
[ { "match_id": 41, "championship_category_id": 2, "round_number": 3, "leg": 1, "stage": "RE", "round_name": null,
    "status_match": "JU", "status_match_label": "Jugado",
    "match_date": "2026-08-22", "field_number": "Cancha 1", "observations": null,
    "playing_schedule": { "playing_schedule_id": 1, "details": "15:00", "start_time": "15:00:00" },
    "local_team":   { "equipo_id": 5, "nombre_completo": "Independiente Cotocollao", "nombre_corto": "Ind. Cotocollao", "abrebiatura": "IC", "imagen": null },
    "visitor_team": { "equipo_id": 8, "nombre_completo": "Real San Roque", "nombre_corto": "Real S. Roque", "abrebiatura": "RSR", "imagen": null },
    "home_from_match_id": null, "away_from_match_id": null,
    "local_goals": 3, "visitor_goals": 0,
    "home_penalties": null, "away_penalties": null, "winner_team_id": 5,
    "is_complete": true, "can_edit": false, "can_delete": false } ]
```

| Código `status_match` | Label | Quién lo pone |
|---|---|---|
| `PR` | Programado | Fixture, al generar o crear |
| `AP` | Aplazado | Fixture (`match-update`) |
| `SU` | Suspendido | Fixture (`match-update`) |
| `JU` | Jugado | **Solo Vocalía**, con `match-close` |

`local_goals`/`visitor_goals` solo traen número si `status_match = 'JU'`; se calculan de los `GOL` de `match_details` (un autogol suma para el rival). `is_complete` es `false` si falta `match_date`, `playing_schedule_id` o `field_number`. `can_edit`/`can_delete` son `false` si el partido ya está jugado; `can_delete` además exige que no tenga eventos registrados.

**Otras respuestas:** `404` la categoría no existe o fue eliminada · `422` `stage` inválido.

---

## Eliminatoria

Solo en fases con `tournament_phase_has_elimination = true` (`stage = 'EL'`); en las demás, `422` `"Esta competencia no tiene eliminatoria en su formato."`.

> Rutas según `CONTRATO-FIXTURE-LIGUILLA.md`. Las anteriores (`/championship-category-eliminatoria*`) **ya no existen**. `qualifiers_count` **no** exige potencia de 2 (decisión del backend, ver arriba: pase directo a los mejores sembrados). `match-eliminatoria-delete` no estaba en el contrato: se agregó porque "Elimínela antes de generar otra" no tenía salida.

**Siembra.** Con fase regular, los primeros `qualifiers_count` de la tabla final. En "Eliminatoria" sola, los inscritos en orden de inscripción. El cuadro se completa a la siguiente potencia de 2: **los mejores sembrados pasan directo** a la ronda siguiente. El 1º juega contra el último y 1º/2º solo se cruzan en la final. A partido único.

**Avance.** Al cerrar un partido (`match-close`), el ganador pasa solo al cruce siguiente. Reabrirlo (`match-reopen`) lo saca, salvo que el cruce siguiente ya se haya jugado.

### `POST /match-fixture-eliminatoria-generate/{championship_category_id}` — 🔒 token

Sin body.

**201 Created** — ejemplo con 3 clasificados (el 1º pasa directo a la final):
```json
{ "mensaje": "Eliminatoria generada: 2 partidos en 2 rondas",
  "data": { "rounds": [
      { "round_number": 1, "name": "Semifinales", "matches": [
          { "match_id": 67, "stage": "EL", "round_name": "Semifinales",
            "local_team": {"equipo_id": 9, "nombre_completo": "Deportivo Solanda", "...": "…"},
            "visitor_team": {"equipo_id": 5, "...": "…"},
            "home_from_match_id": null, "away_from_match_id": null, "status_match": "PR", "...": "…" } ] },
      { "round_number": 2, "name": "Final", "matches": [
          { "match_id": 68, "local_team": {"equipo_id": 3, "...": "…"}, "visitor_team": null,
            "home_from_match_id": null, "away_from_match_id": 67, "...": "…" } ] } ] } }
```
`away_from_match_id: 67` es lo que permite pintar "Ganador de C67". Los partidos nacen sin fecha, hora ni cancha: se asignan con `match-update`.

**422** (campo `championship_category_id`, salvo indicación):

| Situación | Mensaje |
|---|---|
| El formato no incluye eliminatoria | `"Esta competencia no tiene eliminatoria en su formato."` |
| Ya hay cuadro vigente | `"Esta competencia ya tiene una eliminatoria generada. Elimínela antes de generar otra."` |
| Fase regular sin fixture | `"Genere y juegue el fixture de la fase regular antes de armar la eliminatoria."` |
| Partidos de la fase regular sin jugar | `"Faltan 8 partidos por jugar en la fase regular para generar la eliminatoria."` (`"Falta 1 partido por jugar…"` en singular) |
| Sin `qualifiers_count` (campo `qualifiers_count`) | `"Defina cuántos equipos clasifican antes de generar la eliminatoria."` |
| Menos inscritos que clasificados (campo `qualifiers_count`) | `"Hay menos equipos inscritos (6) que clasificados definidos (8)."` |
| Menos de 2 equipos (campo `teams`) | `"Se necesitan al menos 2 equipos para armar la eliminatoria."` |

### `GET /match-eliminatoria/{championship_category_id}` — 🔒 token

Mismo `data` que `-generate`. **`404`** si no hay cuadro generado (`{ "status": "error", "error": "Eliminatoria no generada", "mensaje": "Esta competencia todavía no tiene eliminatoria generada" }`); `404` distinto (`"Competencia no encontrada"`) si la categoría no existe. Nombres de ronda: `Final` (2), `Semifinales` (4), `Cuartos de final` (8), `Octavos de final` (16), `Ronda de N` (más).

### `POST /match-eliminatoria-delete/{championship_category_id}` — 🔒 token

Borrado lógico de todo el cuadro (`stage='EL'`, `status='E'`); la fase regular no se toca. Sin body. Paso previo para volver a generar.

**200 OK**
```json
{ "status": "success", "mensaje": "Eliminatoria eliminada: 7 partidos", "data": { "championship_category_id": 2, "deleted_count": 7 } }
```

**422:** `"Esta competencia no tiene eliminatoria generada."` · `"No se puede eliminar la eliminatoria: 1 partidos ya se jugaron."` · `"No se puede eliminar la eliminatoria: hay partidos con goles o tarjetas registrados."`

---

## Clasificación

### `GET /championship-category-standings/{championship_category_id}` — 🔒 token

Tabla de la fase regular (`stage='RE'`) **de esta unidad** (a diferencia de `/view-posiciones`, que mezcla todas las competencias). Cuenta solo partidos con `status_match = 'JU'`. Victoria 3, empate 1.

**200 OK**
```json
{ "data": [
    { "position": 4, "equipo_id": 9, "name": "Deportivo Solanda", "logo_url": "http://…",
      "played": 3, "won": 1, "drawn": 1, "lost": 1,
      "goals_for": 4, "goals_against": 4, "goal_diff": 0,
      "adjustment": -3, "adjustment_reason": "No presentación en la fecha 1",
      "points": 1 } ],
  "meta": { "round": 3, "rounds_total": 11, "tie_break": "points,goal_diff,goals_for",
            "updated_at": "2026-08-22T18:05:00.000000Z" } }
```
`points` **ya incluye** `adjustment`. Desempate: `tie_break`, y por último orden alfabético.

### `POST /championship-category-standings-adjustment/{championship_category_id}` — 🔒 token

Suma o quita puntos con motivo; queda registrado quién lo aplicó. Para revertir, se aplica el ajuste contrario.

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `equipo_id` | int | sí | inscrito en la unidad |
| `points` | int | sí | distinto de 0; negativo quita |
| `reason` | string | sí | máx 255 |

**201 Created**
```json
{ "mensaje": "Ajuste aplicado",
  "data": { "adjustment_id": 4, "equipo_id": 9, "team_name": "Deportivo Solanda", "points": -3,
            "reason": "No presentación en la fecha 1", "applied_by": { "id": 1, "name": "…" }, "created_at": "…" } }
```
**422:** `"Un ajuste de 0 puntos no tiene efecto."` · `"Debe indicar el motivo del ajuste."` · `"El equipo no está inscrito en esta competencia."`

### `GET /championship-category-standings-adjustments/{championship_category_id}` — 🔒 token

Historial de ajustes, del más reciente al más antiguo.

---
## Partidos

Para el flujo de competencia usa [Fixture](#fixture) y [Eliminatoria](#eliminatoria). Estos endpoints editan un partido puntual — `match-create` es "Agregar fecha" (con validación), `match-update` reprograma, `match-close`/`match-reopen` son el cierre de acta de Vocalía.

### `GET /match` — 🔒 token

Lista partidos vigentes (todas las categorías) con `local_team`, `visitor_team` y `championship_category.category`.

### `POST /match-create` — 🔒 token

Agrega **un** partido a mano a la fase regular de una categoría.

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `championship_category_id` | int | sí | debe existir |
| `round_number` | int | sí | mín 1 |
| `local_team_id` | int | sí | inscrito en la categoría |
| `visitor_team_id` | int | sí | inscrito, distinto del local |
| `leg` | int | no | `1` o `2`. Default `1` |
| `match_date` | date | no | puede quedar para después (`is_complete: false`) |
| `playing_schedule_id` | int | no | debe existir y estar vigente |
| `field_number` | string | no | |
| `observations` | string | no | máx 500 |

`stage` y `status_match` no se aceptan: el backend pone `RE` y `PR`.

**201 Created** — `data` con la misma forma que un elemento de [`GET /match-category`](#get-match-categorychampionship_category_id--token):
```json
{ "mensaje": "Partido agregado a la fecha 4", "data": { "match_id": 67, "round_number": 4, "...": "…" } }
```

**422:**

| Situación | Campo | Mensaje |
|---|---|---|
| Local y visitante son el mismo equipo | `visitor_team_id` | `"Un equipo no puede jugar contra sí mismo."` |
| Un equipo no está inscrito | `local_team_id` / `visitor_team_id` | `"Unión Carcelén no está inscrito en esta categoría."` |
| Un equipo ya juega en esa fecha | `local_team_id` / `visitor_team_id` | `"Juventud Chillogallo ya tiene un partido en la fecha 4."` |
| El cruce ya existe en esa vuelta | `visitor_team_id` | `"Juventud Chillogallo y Real San Roque ya se enfrentan en la fecha 7 de la ida."` |
| Misma fecha, horario y cancha ocupados | `field_number` | `"Cancha 2 ya está ocupada el 29 ago a las 15:00."` (mira toda la liga, no solo la categoría) |

### `POST /match-update/{match_id}` — 🔒 token

**Reprograma.** Fecha, horario, cancha, observaciones, y `status_match` limitado a `PR`/`AP`/`SU` — **`JU` se rechaza, eso lo hace `match-close`**. No cambia equipos, `round_number`, `leg` ni `stage`; para eso se elimina el partido y se crea otro.

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `match_date` | date | no | |
| `playing_schedule_id` | int \| null | no | |
| `field_number` | string \| null | no | |
| `observations` | string | no | máx 500. Se acepta incluso en partidos jugados |
| `status_match` | `'PR'` \| `'AP'` \| `'SU'` | no | |

**200 OK** — misma forma que un elemento de `GET /match-category`:
```json
{ "mensaje": "Partido reprogramado", "data": { "match_id": 44, "match_date": "2026-08-30", "status_match": "AP", "...": "…" } }
```

**422:**

| Situación | Campo | Mensaje |
|---|---|---|
| Ya jugado, se cambia algo que no es `observations` | `match_id` | `"El partido ya se jugó: solo se pueden editar las observaciones."` |
| Se envía `status_match = 'JU'` | `status_match` | `"El resultado se registra desde Vocalía."` |
| Misma fecha, horario y cancha ocupados por otro | `field_number` | `"Cancha 1 ya está ocupada el 30 ago a las 17:00."` |
| Un equipo ya juega otro partido ese mismo día | `match_date` | `"Unión Carcelén ya juega el 30 ago."` |

**Otras respuestas:** `404` no existe o fue eliminado.

### `POST /match-close/{match_id}` — 🔒 token — Vocalía

Cierra el acta: `status_match = 'JU'`. **No estaba en CONTRATO-FIXTURE.md** — lo agregamos para resolver la pregunta abierta 9.1 (sin esto, nada puede cerrar un partido). El marcador sale de los goles ya cargados en `match_details`; en eliminatoria empatada, exige penales.

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `home_penalties` / `away_penalties` | int | si eliminatoria empatada | 0–99 |

**200 OK** — misma forma que un elemento de `GET /match-category`, ya con `status_match: "JU"` y el marcador calculado.

**422:** `"El partido ya está jugado."` · `"No se puede marcar como jugado un partido que todavía no tiene definidos sus dos equipos."` · en eliminatoria: `"El partido terminó empatado (1-1): indique el resultado de los penales para definir el cruce."` · `"Los penales no pueden terminar empatados (4-4)."` · `"Solo hay penales si el partido terminó empatado, y terminó 2-1."`

### `POST /match-reopen/{match_id}` — 🔒 token — Vocalía

Reabre un partido jugado (corrección de acta): `status_match` vuelve a `'PR'` y se limpian los penales. En eliminatoria, si el partido siguiente del cuadro ya se jugó con ese ganador, lo saca del cruce.

**200 OK** — misma forma, con `status_match: "PR"`.

**422:** `"El partido no está jugado."` · `"No se puede reabrir este partido: el cruce siguiente ya se jugó."`

### `POST /match-delete/{match_id}` — 🔒 token

Borrado lógico: `status = 'E'`. Sin cuerpo.

**200 OK**
```json
{ "status": "success", "mensaje": "Partido eliminado", "data": { "match_id": 44, "status": "E" } }
```

**422:** `"No se puede eliminar un partido jugado."` · `"El partido tiene goles o tarjetas registrados. Elimínelos desde Vocalía primero."`

---

## Detalle de Partidos

Goles, tarjetas y cambios — **es por donde entra el resultado**.

**Reglas al crear, corregir y eliminar un evento** (todas `422`):

| Regla | Campo | Mensaje |
|---|---|---|
| El partido existe y está vigente | `match_id` | `"El partido no existe o fue eliminado."` |
| El partido no está cerrado | `match_id` | `"El partido ya está cerrado: reábralo para registrar o corregir eventos."` |
| El partido tiene sus dos equipos | `match_id` | `"El partido todavía no tiene definidos sus dos equipos."` |
| `equipo_id` es el local o el visitante | `equipo_id` | `"Ese equipo no juega este partido."` |
| El jugador existe y está vigente | `player_id` | `"El jugador no existe o fue eliminado."` |
| El jugador es de `equipo_id` | `player_id` | `"Jugador Tres no pertenece a Real San Roque."` |
| Una sanción indica cuál | `referee_sanction_id` | `"Debe indicar la sanción aplicada."` |

### `GET /match-detail` — 🔒 token

Lista eventos vigentes con `player` y `equipo`.

### `POST /match-detail-create` — 🔒 token

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `match_id` | int | sí | |
| `player_id` | int | sí | |
| `equipo_id` | int | sí | el equipo **del jugador** |
| `event_type` | `'GOL'\|'SANCTION'\|'CAMBIO'` | sí | |
| `minute` | int | no | 0–150 |
| `period` | int | no | 1–4 |
| `is_own_goal` | bool | no | solo cuenta en `GOL`; suma para el rival de `equipo_id` |
| `referee_sanction_id` | int | si `SANCTION` | |

**201 Created:** `{ "mensaje": "Evento registrado (Gol/Tarjeta)", "data": {…} }`

### `POST /match-detail-update/{match_detail_id}` — 🔒 token

Mismos campos que `-create` (salvo `match_id`, no se puede mover de partido), todos opcionales. **200 OK:** `{ "mensaje": "Evento corregido", "data": {…} }`

### `POST /match-detail-delete/{match_detail_id}` — 🔒 token

Borrado lógico. Bloqueado si el partido está cerrado. **200 OK:** `{ "mensaje": "Evento eliminado" }`

---
## Categorías

Catálogo de categorías de jugadores (ej. Senior). No confundir con "Categorías de Campeonato".

**Convenciones de los 5 catálogos** (Categorías, Horarios, Sanciones, Vocalías, Roles):
- Crear y actualizar validan campos y responden `422` con `{ "error": "Datos inválidos", "detalles": { campo: [mensaje] } }`.
- En `-update` solo se valida lo que se envía, pero un campo obligatorio no se puede vaciar.
- Se ignoran los campos que no aparecen en la tabla del endpoint.
- `status` es opcional: `'V'` (default) o `'E'`.

### `GET /category` — 🔒 token

Lista con `status = 'V'`.

**200 OK**
```json
[ { "category_id": 1, "details": "Senior", "gender": "M", "description": "…", "status": "V" } ]
```

### `POST /category-create` — 🔒 token

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `details` | string | sí | nombre, máx 255 |
| `gender` | `'M'` \| `'F'` | no | |
| `description` | string | no | máx 500 |
| `status` | `'V'` \| `'E'` | no | default `'V'` |

**201 Created**
```json
{ "mensaje": "Category creado con éxito", "data": { "category_id": 9, "details": "Sub-20", "gender": "F", "status": "V" } }
```
**422:** `"Debe ingresar el nombre de la categoría."` · `"El género debe ser M (Masculino) o F (Femenino)."`

### `POST /category-update/{category_id}` — 🔒 token

Mismos campos que `-create`, todos opcionales.

**200 OK**
```json
{ "mensaje": "Category actualizado con éxito", "data": { "category_id": 9, "...": "…" } }
```
Otras respuestas: `404` no encontrado · `422`.

### `POST /category-delete/{category_id}` — 🔒 token

Borrado lógico: `status = 'E'`. Sin cuerpo.

**200 OK**
```json
{ "status": "success", "mensaje": "Category eliminado correctamente (lógicamente)", "data": {"...":"…","status":"E"} }
```
Otras respuestas: `404` no existe.

---

## Fases de Torneo

Catálogo de formatos de competencia. **Solo lectura por API** — no hay rutas de escritura registradas.

### `GET /tournament-phase` — 🔒 token

Lista fases con `status = 'V'`: hoy son 3 (las copias duplicadas se desactivaron).

**200 OK**
```json
[ { "tournament_phases_id": 2, "details": "Todos contra todos + Eliminatoria", "description": "…",
    "has_round_robin": true, "has_elimination": true, "status": "V" } ]
```

> ⚠️ No existen `tournament-phase-create/update/delete`. Para dar de alta una fase nueva hay que hacerlo en base de datos o por seeder, marcando `has_round_robin`/`has_elimination`.

---

## Horarios de Juego

Es el catálogo que usa [Fixture](#fixture) para asignar hora a cada partido (`playing_schedule_id`), por eso desde CONTRATO-FIXTURE.md tiene `start_time`.

### `GET /playing-schedule` — 🔒 token

Lista con `status = 'V'`, **ordenada por `start_time`** (los sin hora, al final) — es el orden que ve el selector de la pantalla de generación y el que usa Fixture para llenar horario × cancha.

**200 OK**
```json
[ { "playing_schedule_id": 1, "details": "15:00", "start_time": "15:00:00", "description": "…", "status": "V" } ]
```

### `POST /playing-schedule-create` — 🔒 token

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `details` | string | sí | máx 255 |
| `start_time` | string | no | `HH:MM`. Si falta, la respuesta trae `"start_time": null` (siempre presente, nunca se omite la clave) |
| `description` | string | no | máx 500 |
| `status` | `'V'` \| `'E'` | no | default `'V'` |

**201 Created**
```json
{ "mensaje": "Playing Schedule creado con éxito", "data": { "playing_schedule_id": 9, "start_time": "15:00:00", "status": "V" } }
```
**422:** `"Debe ingresar el horario."` · `"La hora debe tener el formato HH:MM."`

### `POST /playing-schedule-update/{playing_schedule_id}` — 🔒 token

Mismos campos que `-create`, todos opcionales.

**200 OK**
```json
{ "mensaje": "Playing Schedule actualizado con éxito", "data": { "playing_schedule_id": 9, "...": "…" } }
```
Otras respuestas: `404` no encontrado · `422`.

### `POST /playing-schedule-delete/{playing_schedule_id}` — 🔒 token

Borrado lógico: `status = 'E'`. Sin cuerpo.

**200 OK**
```json
{ "status": "success", "mensaje": "Playing Schedule eliminado correctamente (lógicamente)", "data": {"...":"…","status":"E"} }
```
Otras respuestas: `404` no existe.

---

## Sanciones a Árbitros

Catálogo de sanciones (tarjetas y multas). Es el que se referencia desde un evento `SANCTION` en [Detalle de Partidos](#detalle-de-partidos).

### `GET /referee-sanction` — 🔒 token

Lista con `status = 'V'`.

**200 OK**
```json
[ { "referee_sanction_id": 1, "details": "Tarjeta Amarilla", "date_sanction": "2025-08-31", "description": "…", "price": "0.50", "word_initials": "T.A.", "status": "V" } ]
```

### `POST /referee-sanction-create` — 🔒 token

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `details` | string | sí | máx 255 |
| `date_sanction` | date | no | |
| `description` | string | no | máx 500 |
| `price` | number | no | ≥ 0, hasta 2 decimales |
| `word_initials` | string | no | máx 10 |
| `status` | `'V'` \| `'E'` | no | default `'V'` |

**201 Created**
```json
{ "mensaje": "Referee Sanction creado con éxito", "data": { "referee_sanction_id": 9, "status": "V" } }
```
**422:** `"Debe ingresar el nombre de la sanción."` · `"El valor no puede ser negativo."` · `"El valor admite hasta 2 decimales."` · `"La fecha de la sanción no es válida."`

### `POST /referee-sanction-update/{referee_sanction_id}` — 🔒 token

Mismos campos que `-create`, todos opcionales.

**200 OK**
```json
{ "mensaje": "Referee Sanction actualizado con éxito", "data": { "referee_sanction_id": 9, "...": "…" } }
```
Otras respuestas: `404` no encontrado · `422`.

### `POST /referee-sanction-delete/{referee_sanction_id}` — 🔒 token

Borrado lógico: `status = 'E'`. Sin cuerpo. Una sanción eliminada ya no se puede usar en eventos nuevos.

**200 OK**
```json
{ "status": "success", "mensaje": "Referee Sanction eliminado correctamente (lógicamente)", "data": {"...":"…","status":"E"} }
```
Otras respuestas: `404` no existe.

---

## Vocalías

### `GET /vocalia` — 🔒 token

Lista con `status = 'V'`.

**200 OK**
```json
[ { "vocalia_id": 1, "details": "Vocalia Fecha Nro.01", "price": "10.00", "description": "…", "date_vacalia": "2025-08-31", "status": "V" } ]
```

### `POST /vocalia-create` — 🔒 token

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `details` | string | sí | máx 255 |
| `description` | string | no | máx 500 |
| `price` | number | no | ≥ 0, hasta 2 decimales |
| `date_vacalia` | date | no | si no se envía, se guarda la fecha de hoy. **Ojo al nombre**: `vacalia`, así está la columna |
| `status` | `'V'` \| `'E'` | no | default `'V'` |

**201 Created**
```json
{ "mensaje": "Vocalia creado con éxito", "data": { "vocalia_id": 9, "date_vacalia": "2026-09-16", "status": "V" } }
```
**422:** `"Debe ingresar el nombre de la vocalía."` · `"El valor no puede ser negativo."` · `"La fecha de la vocalía no es válida."`

### `POST /vocalia-update/{vocalia_id}` — 🔒 token

Mismos campos que `-create`, todos opcionales.

**200 OK**
```json
{ "mensaje": "Vocalia actualizado con éxito", "data": { "vocalia_id": 9, "...": "…" } }
```
Otras respuestas: `404` no encontrado · `422`.

### `POST /vocalia-delete/{vocalia_id}` — 🔒 token

Borrado lógico: `status = 'E'`. Sin cuerpo.

**200 OK**
```json
{ "status": "success", "mensaje": "Vocalia eliminado correctamente (lógicamente)", "data": {"...":"…","status":"E"} }
```
Otras respuestas: `404` no existe.

---

## Roles

### `GET /rol` — 🔒 token

Lista con `status = 'V'`.

**200 OK**
```json
[ { "rol_id": 1, "name": "Administrador", "description": "…", "status": "V" } ]
```

### `POST /rol-create` — 🔒 token

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `name` | string | sí | máx 255 |
| `description` | string | no | máx 500 |
| `status` | `'V'` \| `'E'` | no | default `'V'` |

**201 Created**
```json
{ "mensaje": "Rol creado con éxito", "data": { "rol_id": 9, "status": "V" } }
```
**422:** `"Debe ingresar el nombre del rol."`

### `POST /rol-update/{rol_id}` — 🔒 token

Mismos campos que `-create`, todos opcionales.

**200 OK**
```json
{ "mensaje": "Rol actualizado con éxito", "data": { "rol_id": 9, "...": "…" } }
```
Otras respuestas: `404` no encontrado · `422`.

### `POST /rol-delete/{rol_id}` — 🔒 token

Borrado lógico: `status = 'E'`. Sin cuerpo.

**200 OK**
```json
{ "status": "success", "mensaje": "Rol eliminado correctamente (lógicamente)", "data": {"...":"…","status":"E"} }
```
Otras respuestas: `404` no existe.

---

## Estadísticas Públicas

Las únicas rutas fuera de `auth:sanctum` además de `/login`. Leen directo de vistas SQL (`view_*`), de solo lectura.

> ⚠️ Estas vistas agregan sobre **todos** los partidos del sistema, sin distinguir competencia. Para la tabla de una competencia usa [`GET /championship-category-standings/{id}`](#clasificación). Se mantienen para la futura vista pública (Fase 2), que tendrá que filtrarlas por competencia.

### `GET /view-posiciones` — 🌐 pública

Tabla de posiciones por equipo.

**200 OK**
```json
[ { "equipo_id": 3, "nombre_equipo": "…", "PJ": 4, "PG": 3, "PE": 0, "PP": 1, "GF": 10, "GC": 4, "GD": 6, "PTS": 9 } ]
```

### `GET /view-goleadores` — 🌐 pública

Tabla de goleadores.

**200 OK**
```json
[ { "player_id": 1, "nombre": "…", "apellido": "…", "equipo": "…", "goles_totales": 5 } ]
```

### `GET /view-sanciones` — 🌐 pública

Sanciones acumuladas por jugador (tarjetas + deuda económica).

**200 OK**
```json
[ { "player_id": 2, "nombre": "…", "total_amarillas": 3, "total_rojas": 1, "total_deuda_economica": "45.00" } ]
```

---

## Hoja de vocalía (Fase 3)

Una hoja por partido, con número correlativo de toda la liga (`0153`). Generarla crea el cobro de vocalía de cada equipo (arbitraje + seguro + aporte + otros gastos, con las tarifas vigentes) y pasa a esa hoja lo que el equipo tenga pendiente (sanciones, multas). Generar otra vez el mismo partido devuelve la misma hoja; `regenerar=true` la rehace con el mismo número (solo si no está digitada ni tiene cobros pagados). El PDF es A4 vertical: cara (plantilla y cobro) + reverso (observaciones y penalización) por cada hoja, para imprimir a doble cara.

| Método y ruta | Permiso | Cuerpo / parámetros |
|---|---|---|
| `POST /match-vocal-team/{match_id}` | fixture.editar | `vocal_team_id` (null lo quita; no puede ser local ni visitante) |
| `POST /match-sheet-generate/{match_id}` | fixture.editar | `regenerar` (bool, opcional), `numero_inicial` (opcional, solo si es mayor al último número) |
| `POST /match-sheets-generate` | fixture.editar | `championship_category_id` + `round_number` (+ `stage` RE/EL), **o** `match_date` (todas las categorías de ese día); `regenerar`, `numero_inicial` opcionales. Devuelve `data` (hojas) y `omitidos` (con motivo) |
| `GET /match-sheet/{match_id}` | token | Datos de la hoja (vista previa). 404 si no está generada |
| `GET /match-sheet-pdf/{match_id}` | token | PDF de la hoja |
| `GET /match-sheets-pdf` | token | Mismos filtros que `match-sheets-generate`. PDF de las hojas ya generadas, en orden de hora y cancha |

`GET /match-category/...` ahora incluye en cada partido `vocal_team` y `sheet` (`numero`, `digitized`, `print_count`) o `null`.

Eliminar un partido, un fixture o una eliminatoria anula sus hojas y su cobro de vocalía; no se permite si alguna hoja ya está digitada o tiene cobros pagados.

Tablas nuevas: `match_sheets`, `match_sheet_teams` (plantilla impresa en JSON y total), `charges` (todo lo que un equipo debe; `status` PE pendiente · PA pagado · AN anulado). Columna nueva: `matches.vocal_team_id`.

---

## Modelo de datos

Las 22 tablas de `ligadn_db` (incluida `standings_adjustments`, nueva), tomado de `DESCRIBE`. Las vistas SQL (`view_*`) son de solo lectura por naturaleza.

| Tabla | Nota | Columnas clave | Enum / notas |
|---|---|---|---|
| `users` | usuarios/admins | id (PK), ci, name, last_name, email (UNI), rol, password | |
| `equipos` | equipos globales | equipo_id (PK), nombre_completo, nombre_corto, abrebiatura, genre (char1), estado | estado: V=Vigente, E=Eliminado |
| `players` | jugadores | player_id (PK), equipo_id (FK*), ci, name/last_name, shirt_number, genre, status | status: V=Vigente, E=Eliminado |
| `championships` | campeonatos | championship_id (PK), name, type (enum), start_date/end_date, status_championship, status, user_id (FK*) | type: unique \| categories · status: V/E · status_championship: AC=En curso |
| `championship_categories` | unidades de competencia | championship_category_id (PK), championship_id (FK*), category_id (FK*, null=único), max_teams, **two_legs**, **qualifiers_count**, tournament_phases_id (FK*), status | status: V=Vigente, E=Eliminado · two_legs: bool, default false |
| `championship_teams` | inscripción equipo↔campeonato | championship_team_id (PK), championship_category_id (FK*), equipo_id (FK*), status | status: A=Activo · I=Inactivo · E=Eliminado(resultado) · D=Descalificado · R=Retirado. Las copias limpiadas de la competencia 4 también quedaron en E |
| `categories` | catálogo categorías jugador | category_id (PK), details, gender, status | status: V/E |
| `tournament_phases` | fases de juego — solo lectura por API | tournament_phases_id (PK), details, description, **has_round_robin**, **has_elimination**, status | status: V/E · el formato de la fase ya no se lee del texto de `details` · ids 4–6 son copias desactivadas |
| `playing_schedules` | horarios de juego | playing_schedule_id (PK), details, **start_time**, description, status | status: V/E · start_time: time, nullable |
| `referee_sanctions` | sanciones a árbitros | referee_sanction_id (PK), details, date_sanction, price, word_initials, status | status: V/E |
| `vocalias` | vocalías de mesa/control | vocalia_id (PK), details, price, date_vacalia, status | status: V/E · nota: columna se llama `date_vacalia` (no vocalia) |
| `matches` | partidos | match_id (PK), championship_category_id (FK*), **round_number**, **leg**, **stage**, **status_match**, round_name, local_team_id/visitor_team_id (FK*), home_from_match_id/away_from_match_id (FK* a matches), playing_schedule_id/vocalia_id/referee_id (FK*), match_date, field_number (cancha), observations, home_penalties/away_penalties, status (default V) | `status` (V/E) = borrado lógico, `status_match` (PR/AP/SU/JU) = estado deportivo — dos catálogos distintos, no confundir · stage: RE=fase regular \| EL=eliminatoria · leg: 1=ida, 2=vuelta · sin columna de marcador ni de hora: el marcador se calcula de `match_details`, la hora sale de `playing_schedule_id` |
| `match_details` | goles/tarjetas/cambios | match_detail_id (PK), match_id/player_id/equipo_id (FK*), referee_sanction_id (FK* nullable), event_type, minute, period, is_own_goal, status (default V) | event_type: GOL/SANCTION/CAMBIO |
| `standings_adjustments` | ajustes de puntos (nueva) | standings_adjustment_id (PK), championship_category_id (FK*), equipo_id (FK*), points, reason, applied_by (FK* a users), status | status: V/E |
| `rols` | roles de usuario | rol_id (PK), name, description, status | status: V/E |
| `view_posiciones` | vista SQL — tabla de posiciones | equipo_id, nombre_equipo, PJ/PG/PE/PP, GF/GC/GD/PTS | |
| `view_goleadores` | vista SQL — goleadores | player_id, nombre/apellido, equipo, goles_totales | |
| `view_sanciones_jugadores` | vista SQL — sanciones | player_id, nombre/apellido, total_amarillas/total_rojas, total_deuda_economica | |

`FK*` = clave foránea sin constraint real en el motor (columnas `unsignedBigInteger` sueltas, sin `foreign()`); la integridad referencial la garantiza la aplicación, no MySQL.

---

*Generado a partir del código en `app/Http/Controllers`, `app/Models` y `routes/api.php`.*
