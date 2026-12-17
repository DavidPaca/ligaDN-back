# Contrato de API — Workspace de Competencia

Complementa a [`CONTRATO-API-TORNEOS.md`](./CONTRATO-API-TORNEOS.md): ese contrato cubre desde el listado de torneos hasta la pantalla interna de la competencia (`GET /championship-category-detail/{id}`) y su `menu[]`. **Este documento arranca donde termina ese**: qué pasa dentro de cada opción del menú — Equipos, Fixture, Clasificación, Configuración — más lo que en el contrato base quedó anotado como pendiente (§6.3).

Mismas convenciones que el contrato base y no se repiten aquí: base `http://localhost:8001/api`, `Authorization: Bearer <token>`, formato de errores `422`/`404`/`500`, objetos de navegación `{action, label, ...ids}`.

**Alcance de este documento:** las secciones 1 a 5 son **Fase 1** — lo que se construye ahora, del lado admin. La sección 6 es **Fase 2** — la vista pública compartible por enlace, documentada para que el modelo de datos no tenga que romperse cuando se construya, pero **no entra en este ciclo**.

---

## 1. Dos decisiones de modelo que hay que cerrar antes de programar

No son de frontend: cambian tablas y columnas, así que conviene resolverlas antes de tocar código.

| Pregunta | Por qué bloquea | Lo que propone el frontend |
|---|---|---|
| ¿Los resultados (goles, tarjetas, sanciones) se cargan desde **Fixture** o desde **Vocalía**? | Decide si la pantalla de Fixture edita partidos o solo los genera y ordena. El sidebar global ya tiene un módulo Vocalía; si una liga barrial usa vocalía para arbitrar y registrar el acta, lo natural es que el resultado entre por ahí. | Si es por Vocalía: Fixture no necesita `match-update` para el marcador, solo para fecha/hora/cancha. Confirmar antes de construir 3.2. |
| ¿Cuántos equipos clasifican de la fase regular a la eliminatoria? | Cambia el tamaño del cuadro entero: 4 clasificados son semifinal + final (3 partidos), 8 son cuartos + semis + final (7). Con impares hay que definir quién pasa directo. | Que sea un campo de la competencia (`qualifiers_count`), no una constante en código — ver §2. |

---

## 2. Campos nuevos en `championship_categories`

| Campo | Tipo | Obligatorio | Notas |
|---|---|---|---|
| `two_legs` | `boolean`, default `false` | No | "Ida y vuelta". Si es `true`, la fase regular duplica los enfrentamientos (12 equipos → 132 partidos en vez de 66). Se pide en el mismo formulario que hoy pide fase y cupo (`championship-category-create` / `-update`). |
| `qualifiers_count` | `int`, nullable | Sí, **solo si** `tournament_phases_id` apunta a un formato con eliminatoria | Cuántos equipos de la tabla final pasan a la eliminatoria. Debe ser potencia de 2 (4, 8, 16) o el backend define la regla para los que pasan directo si no lo es. |

Los dos se agregan al `request` y a la `response` de `POST /championship-category-create` y `POST /championship-category-update/{id}`, y a la lectura de `GET /championship-category/{id}` y `GET /championship-category-detail/{id}`.

**Regla de validación nueva (422):**

```jsonc
// two_legs = true + con fixture ya generado
{ "error": "Datos inválidos",
  "detalles": { "two_legs": ["No puede cambiar ida y vuelta porque ya existen 2 partidos programados. Elimine el fixture primero."] } }

// qualifiers_count ausente con formato "+ Eliminatoria"
{ "error": "Datos inválidos",
  "detalles": { "qualifiers_count": ["Debe indicar cuántos equipos clasifican a la eliminatoria."] } }
```

### Una pregunta que el modelo actual ya responde

En la conversación con el equipo surgió la duda de si el género de un equipo pertenece al equipo o a la inscripción. **El contrato base ya lo resuelve**: `championship_categories` expone `category_gender` (§3.3 del contrato base — "M" para Senior-Masculino). Un equipo no tiene género propio; el género de su participación en esta competencia es el de la categoría a la que se inscribe. Un mismo club puede estar inscrito en Senior-Masculino y Senior-Femenino con dos planteles distintos, y no hace falta ninguna columna de género nueva en `teams` ni en el pivot de inscripción — se lee siempre desde la categoría.

---

## 3. Equipos de la competencia

### 3.1 `GET /championship-category-teams-available/{championship_category_id}` — NUEVO

Equipos que se pueden inscribir: activos (`status = 'V'`) y que **todavía no están** en esta unidad de competencia. Alimenta la columna izquierda del panel de inscripción.

```json
{ "data": [
    { "equipo_id": 8, "name": "Independiente Cotocollao", "logo_url": "https://…/8.png",
      "players_count": 16 },
    { "equipo_id": 11, "name": "Real San Roque", "logo_url": null, "players_count": 9 }
  ] }
```

`players_count` sirve para que el frontend pueda avisar "faltan jugadores" sin una llamada aparte.

### 3.2 `GET /championship-category-teams/{championship_category_id}` — NUEVO

Equipos ya inscritos en esta unidad. Es la fuente de la pantalla "Equipos · la lista".

```json
{ "data": [
    { "equipo_id": 3, "name": "Juventud Chillogallo", "logo_url": "https://…/3.png",
      "gender": "M", "players_count": 14, "enrolled_at": "2026-08-20T10:00:00.000000Z",
      "can_remove": true }
  ],
  "summary": { "teams_count": 9, "max_teams": 12, "slots_available": 3, "is_full": false } }
```

`gender` viaja copiado desde `category_gender` al momento de inscribir (ver §2), para no depender de un join extra en cada lectura. `can_remove` es `false` si el equipo ya tiene partidos programados en esta unidad — el mismo patrón que `can_delete` del contrato base.

### 3.3 `POST /championship-category-teams-enroll/{championship_category_id}` — NUEVO

Inscribe uno o varios equipos de una sola vez — el "Inscribir equipos" del panel con arrastre o casillas.

**Request:**
```json
{ "equipo_ids": [8, 11, 14] }
```

**`201`:**
```json
{ "mensaje": "3 equipos inscritos con éxito",
  "data": { "enrolled": [8, 11, 14], "teams_count": 12, "slots_available": 0, "is_full": true } }
```

**Reglas de negocio — todas `422`, y la operación es **todo o nada** (si un equipo de la lista falla, no se inscribe ninguno, para que el frontend pueda devolver la selección completa a la columna izquierda):**

| Situación | Mensaje |
|---|---|
| La lista supera el cupo libre | `"Solo quedan 3 cupos libres y se intentaron inscribir 5 equipos."` |
| Un equipo ya está inscrito en esta unidad | `"El equipo 'Real San Roque' ya está inscrito en esta competencia."` |
| Un equipo no está activo (`status != 'V'`) | `"El equipo 'Real San Roque' no está activo."` |
| `equipo_ids` vacío | `"Debe seleccionar al menos un equipo."` |

### 3.4 `POST /championship-category-teams-remove/{championship_category_id}/{equipo_id}` — NUEVO

Borrado lógico de la inscripción (no del equipo, que es global).

**`200`:**
```json
{ "mensaje": "Equipo retirado de la competencia", "data": { "teams_count": 8, "slots_available": 4 } }
```

**`422`** si el equipo tiene partidos programados en esta unidad:
```json
{ "error": "Datos inválidos",
  "detalles": { "equipo_id": ["Independiente Cotocollao ya tiene partidos programados en esta competencia. Elimine el fixture antes de retirarlo."] } }
```

---

## 4. Fixture

### 4.1 `POST /championship-category-fixture-preview/{championship_category_id}` — NUEVO

Calcula el fixture **sin guardar nada** — la pantalla "vista previa" antes de generar. Recibe los parámetros de armado y devuelve el resumen.

**Request:**
```json
{ "start_date": "2026-09-05", "match_days": ["saturday"],
  "courts": ["Cancha 1", "Cancha 2"], "time_slots": ["15:00", "17:00", "19:00"] }
```

**`200`:**
```json
{ "data": { "rounds_count": 11, "matches_count": 66,
            "start_date": "2026-09-05", "end_date": "2026-11-21",
            "matches_per_round": 6, "warnings": [] } }
```

`two_legs` no se envía en el body: se lee de `championship_categories.two_legs`, porque ya se fijó al configurar la competencia y no tiene sentido que la vista previa pueda contradecirlo. Si `courts.length * time_slots.length` no alcanza para los partidos de la fecha más cargada, `warnings` lo dice en texto en vez de fallar en silencio.

**`422`** si hay menos de 2 equipos inscritos:
```json
{ "error": "Datos inválidos", "detalles": { "teams": ["Inscriba al menos 2 equipos para generar el fixture."] } }
```

### 4.2 `POST /championship-category-fixture-generate/{championship_category_id}` — NUEVO

Mismo body que 4.1, pero persiste los partidos. Idempotente hacia atrás: si ya existe un fixture para la fase regular de esta unidad, responde `422` en vez de duplicar.

**`422`** si ya hay fixture:
```json
{ "error": "Datos inválidos",
  "detalles": { "championship_category_id": ["Esta competencia ya tiene un fixture de 66 partidos. Use 'Regenerar' para reemplazarlo."] } }
```

### 4.3 `POST /championship-category-fixture-regenerate/{championship_category_id}` — NUEVO

Borra el fixture de la fase regular (borrado lógico) y genera uno nuevo con el body de 4.1. **Bloqueado si algún partido de la ronda ya tiene resultado cargado** — es la acción irreversible de la "zona de peligro" de Fixture.

**`422`:**
```json
{ "error": "Datos inválidos",
  "detalles": { "championship_category_id": ["No se puede regenerar: 4 partidos ya tienen resultado cargado."] } }
```

### 4.4 `POST /championship-category-fixture-match/{championship_category_id}` — NUEVO

Agrega **un** partido a mano — el camino "Agregar fecha" para cuando no se quiere el armado automático, o para completar una fecha existente.

**Request:**
```json
{ "round": 4, "home_team_id": 3, "away_team_id": 11,
  "match_date": "2026-08-29", "match_time": "15:00", "court": "Cancha 2" }
```

**`201`:** `{ "mensaje": "Partido agregado", "data": { "match_id": 67, "…": "…" } }`

**`422`:** un equipo ya juega ese `round` (`"Juventud Chillogallo ya tiene un partido programado en la fecha 4."`), o `home_team_id === away_team_id`.

### 4.5 `POST /match-update/{match_id}` — NUEVO

Edita fecha, hora, cancha o resultado de un partido puntual — el ✎ de cada fila en la pantalla de Fixture. Si la decisión de §1 es que el resultado entra por Vocalía, este endpoint acepta solo `match_date` / `match_time` / `court` y el marcador queda de solo lectura acá.

**Request:** `{ "match_date": "2026-08-29", "match_time": "17:00", "court": "Cancha 1" }`

**`200`:** `{ "mensaje": "Partido actualizado", "data": { "match_id": 41, "…": "…" } }`

### 4.6 `GET /championship-category-fixture/{championship_category_id}` — NUEVO

Lista los partidos de la fase regular agrupados por fecha. Alimenta la pantalla de Fixture y, con los mismos campos, la vista pública de calendario cuando llegue la Fase 2.

```json
{ "data": [
    { "round": 3, "match_date": "2026-08-22", "matches": [
        { "match_id": 41, "home_team": "Independiente Cotocollao", "away_team": "Real San Roque",
          "home_score": 3, "away_score": 0, "match_time": "15:00", "court": "Cancha 1",
          "status": "jugado" },
        { "match_id": 42, "home_team": "Juventud Chillogallo", "away_team": "Atlético La Magdalena",
          "home_score": 2, "away_score": 2, "match_time": "17:00", "court": "Cancha 2",
          "status": "jugado" } ] },
    { "round": 4, "match_date": "2026-08-29", "matches": [
        { "match_id": 43, "home_team": "Juventud Chillogallo", "away_team": "Real San Roque",
          "home_score": null, "away_score": null, "match_time": "15:00", "court": "Cancha 2",
          "status": "pendiente" },
        { "match_id": 44, "home_team": "Unión Carcelén", "away_team": "Deportivo Solanda",
          "home_score": null, "away_score": null, "match_time": null, "court": null,
          "status": "incompleto" } ] } ] }
```

`status: "incompleto"` es lo que en la pantalla de Fixture se marca en color de aviso — un partido sin cancha asignada no debería llegar así al enlace público.

---

## 5. Eliminatoria, clasificación y configuración

### 5.1 `POST /championship-category-eliminatoria-generate/{championship_category_id}` — NUEVO

Arma el cuadro desde la tabla final de la fase regular: 1º contra el último clasificado, 2º contra el anteúltimo, y así, usando `qualifiers_count` (§2).

**`422`** — la regla más importante de esta sección:
```json
{ "error": "Datos inválidos",
  "detalles": { "championship_category_id": ["Faltan 8 partidos por jugar en la fase regular para generar la eliminatoria."] } }
```

También `422` si el formato de la competencia no incluye eliminatoria, y si ya existe un cuadro generado (usar `-regenerate`, mismo patrón que 4.3).

**`201`:**
```json
{ "mensaje": "Cuadro de eliminatoria generado",
  "data": { "rounds": [
      { "name": "Cuartos de final", "matches": [
          { "match_id": 67, "home_team": "Independiente Cotocollao", "away_team": "Unión Carcelén" },
          { "match_id": 68, "home_team": "Juventud Chillogallo", "away_team": "Real San Roque" } ] },
      { "name": "Semifinales", "matches": [
          { "match_id": 71, "home_team": null, "away_team": null,
            "home_from_match_id": 67, "away_from_match_id": 68 } ] },
      { "name": "Final", "matches": [ { "match_id": 73, "home_team": null, "away_team": null } ] } ] } }
```

`home_from_match_id` es lo que permite pintar "Ganador C3" en vez de un hueco vacío, en los partidos cuyo rival todavía depende de una ronda anterior.

### 5.2 `GET /championship-category-eliminatoria/{championship_category_id}` — NUEVO

Igual forma que la respuesta de 5.1, para cuando el cuadro ya existe y solo se está consultando o siguiendo su avance.

### 5.3 `GET /championship-category-standings/{championship_category_id}` — NUEVO

Cierra el pendiente §6.3 del contrato base (`view_posiciones` agrega sobre toda la tabla `matches` sin distinguir competencia). Esta versión sí filtra por `championship_category_id`.

```json
{ "data": [
    { "position": 1, "equipo_id": 5, "name": "Independiente Cotocollao",
      "played": 3, "won": 3, "drawn": 0, "lost": 0,
      "goals_for": 9, "goals_against": 2, "goal_diff": 7,
      "adjustment": 0, "points": 9 },
    { "position": 4, "equipo_id": 9, "name": "Deportivo Solanda",
      "played": 3, "won": 1, "drawn": 1, "lost": 1,
      "goals_for": 4, "goals_against": 4, "goal_diff": 0,
      "adjustment": -3, "adjustment_reason": "No presentación en la fecha 1",
      "points": 1 } ],
  "meta": { "round": 3, "rounds_total": 11, "tie_break": "points,goal_diff,goals_for",
            "updated_at": "2026-08-22T18:05:00.000000Z" } }
```

`points` ya incluye `adjustment`; el frontend no vuelve a sumarlo. `tie_break` documentado en texto es lo que evita hardcodear el criterio de desempate en el componente de tabla — que además es el mismo componente que va a usar la vista pública de Fase 2.

### 5.4 `POST /championship-category-standings-adjustment/{championship_category_id}` — NUEVO

Aplica (o revierte) una quita o suma de puntos. Queda en una tabla propia para no perder el motivo con el tiempo — es lo que se lee debajo de la tabla en la pantalla de Clasificación.

**Request:** `{ "equipo_id": 9, "points": -3, "reason": "No presentación en la fecha 1" }`

**`201`:** `{ "mensaje": "Ajuste aplicado", "data": { "adjustment_id": 4, "equipo_id": 9, "points": -3, "reason": "…" } }`

`GET /championship-category-standings-adjustments/{championship_category_id}` lista el historial completo, por si se necesita auditar quién ajustó qué.

### 5.5 Configuración — ya cubierto, una sola adición

`POST /championship-category-update/{id}` y `POST /championship-category-delete/{id}` ya existen (contrato base §3.5–3.6) y no cambian. La única pieza nueva es de presentación, no de contrato: la pantalla de Configuración muestra la "zona de peligro" con los números reales antes de eliminar (*"Eliminar esta competencia borra sus 66 partidos, 9 inscripciones y la clasificación"*), y esos tres números **ya están disponibles** en `GET /championship-category-detail/{id}` (`matches_count`, `teams_count`) — no hace falta un endpoint nuevo para eso.

---

## 6. Fase 2 — Vista pública (futuro, no implementar ahora)

Se documenta para que el modelo de datos de la Fase 1 no tenga que reabrirse después. Nada de esta sección se construye en este ciclo.

### 6.1 Campos nuevos en `championships`

| Campo | Tipo | Notas |
|---|---|---|
| `slug` | `string`, único | No adivinable (`apertura-2026-lv8k`, no autoincremental). Se genera al crear el campeonato y no cambia — es lo único que rompe enlaces ya compartidos si se edita. |
| `is_public` | `boolean`, default `false` | El interruptor "Publicar" de la pantalla de Configuración. |

### 6.2 Endpoints públicos — sin `Authorization`, solo lectura

Todos bajo un prefijo propio para poder aplicarles CORS y caché distintos del resto de la API, y para que un middleware de auth nunca pueda colarse por error:

```
GET /public/championship/{slug}
GET /public/championship/{slug}/{category_slug}/standings
GET /public/championship/{slug}/{category_slug}/fixture
GET /public/championship/{slug}/{category_slug}/sanctions
GET /public/championship/{slug}/{category_slug}/scorers
GET /public/championship/{slug}/{category_slug}/team/{team_slug}
```

Las de `standings` y `fixture` devuelven el mismo `data` que 5.3 y 4.6 — son el mismo componente de tabla en el frontend, montado desde otra cáscara. La diferencia la marca el shape reducido: **sin cédula, teléfono ni fecha de nacimiento de ningún jugador**. `GET /public/championship/{slug}` responde `404` si `is_public = false`.

### 6.3 Nada de esto se resuelve con el `apiRest` actual

`src/services/ApiRest.js` adjunta el `Bearer` de `localStorage` en cada request. Las llamadas públicas necesitan una instancia sin ese interceptor — es una nota para el frontend, no para el backend, pero se deja escrita acá para que quede junto a los endpoints que la originan.

---

## 7. Checklist para backend

- [ ] Resolver §1: ¿resultado por Fixture o por Vocalía?
- [ ] Resolver §1: ¿regla para clasificados impares a la eliminatoria?
- [ ] Migración: `two_legs` y `qualifiers_count` en `championship_categories`
- [ ] Arreglar `GET /championship-team` (contrato base §6.2) — es la base natural de §3.1–3.2
- [ ] Endpoints de §3 (equipos), §4 (fixture) y §5.1–5.4 (eliminatoria y clasificación)
- [ ] Reemplazar `view_posiciones` / `view_goleadores` (contrato base §6.3) por 5.3, filtrado por unidad
- [ ] Tabla de auditoría para los ajustes de puntos (§5.4)
- [ ] Fase 2 queda anotada, sin trabajo pendiente todavía
