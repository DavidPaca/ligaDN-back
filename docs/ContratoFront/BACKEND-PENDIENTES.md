# Pendientes y arreglos para el Backend — Módulo Competencia

Respuesta a [`contrato-api.md`](./contrato-api.md) desde el frontend, después de **implementar contra la API real**. Todo lo que está acá salió de integrar de verdad, no de suponer: cada punto dice qué se intentó, con qué se chocó y qué hace hoy el frontend para compensar.

> Estado del frontend al 16 sep 2026, rama `devFrontendDavid`.
> Ya está construido y funcionando: workspace de competencia con sidebar propio, entrada por fila desde la tabla de categorías, inscripción de equipos y configuración.
> No se construyó: Fixture, Clasificación, Rankings y Eliminatoria — ver P0.

---

## Resumen por prioridad

| # | Qué | Impacto | Esfuerzo estimado |
|---|---|---|---|
| **P0** | `$fillable` en `matches` y `match_details` | Desbloquea 4 pantallas de una vez | 2 líneas |
| **P1** | 6 arreglos a endpoints que ya existen | Quita workarounds y cierra huecos de integridad | Bajo |
| **P2** | 2 campos nuevos en `championship_categories` | Habilita ida y vuelta + eliminatoria | 1 migración |
| **P3** | Endpoints nuevos de fixture, eliminatoria y clasificación | Construye la mitad que falta del módulo | Alto |
| **Fase 2** | Vista pública por enlace | Diferido, documentado para no romper el modelo | — |

---

## P0 — El bug que bloquea la mitad del módulo

El aviso #1 del propio `contrato-api.md` lo dice: a los modelos `matches` y `match_details` les falta `$fillable`, así que **toda escritura responde 500**.

```
POST /match-create          -> 500 siempre
POST /match-update/{id}     -> 500 siempre
POST /match-delete/{id}     -> 500 siempre
POST /match-detail-create   -> 500 siempre
POST /match-detail-update   -> 500 siempre
POST /match-detail-delete   -> 500 siempre
```

**Lo que bloquea en cadena:**

```
matches sin $fillable ──┬──> Fixture         (no se puede persistir ni un partido)
                        ├──> Eliminatoria    (depende de partidos jugados)
                        └──> Clasificación   (sin partidos, todo queda en cero)

match_details sin $fillable ──> Goles, tarjetas y sanciones
                                (da igual si entran por Vocalía o por Fixture:
                                 los dos caminos escriben en la misma tabla)
```

**Arreglo:**

```php
// app/Models/matches.php
protected $fillable = [
    'championship_category_id', 'local_team_id', 'visitor_team_id',
    'playing_schedule_id', 'vocalia_id', 'referee_id',
    'match_date', 'field_number', 'observations', 'status'
];

// app/Models/match_details.php
protected $fillable = [
    'match_id', 'player_id', 'equipo_id', 'referee_sanction_id',
    'event_type', 'minute', 'is_own_goal', 'status'
];
```

Es el mayor desbloqueo posible por el menor esfuerzo posible de todo este documento. **Hasta que esto no esté, P3 no se puede ni empezar.**

Mientras tanto el frontend muestra Fixture, Clasificación y Rankings en el sidebar como «en construcción», con el motivo a la vista, en vez de llevar a una pantalla que no podría guardar nada.

---

## P1 — Arreglos a endpoints que ya existen

Estos seis salieron de integrar la pantalla de inscripción de equipos. Todos tienen hoy un workaround en el frontend; ninguno debería seguir ahí.

### 1.1 `GET /championship-team` no acepta filtro por unidad

**Hoy:** devuelve **todas** las inscripciones del sistema en estado `A` o `I`. Para pintar los equipos de una sola competencia hay que traerse la liga entera y filtrar en el navegador.

**Workaround actual** — `src/services/ChampionshipTeamsService.js`:

```js
const getTeamsByUnit = async (championship_category_id) => {
    const inscripciones = await getChampionshipTeams();   // TODO el sistema
    const unitId = Number(championship_category_id);
    return inscripciones
        .filter(item => Number(item.championship_category_id) === unitId)
        .filter(item => ESTADOS_DENTRO.includes(item.status));
};
```

Con 3 campeonatos × 2 categorías × 12 equipos son 72 filas para pintar 12. Con un año de historia, miles.

**Pedido:**

```
GET /championship-team/{championship_category_id}
```

Mismo formato de respuesta que el actual, filtrado del lado del servidor. Idealmente con el equipo embebido completo (`nombre_completo`, `abrebiatura`, `imagen`) para no tener que cruzar contra `GET /equipo`.

---

### 1.2 `championship-team-create` no valida el cupo

**Hoy:** solo comprueba que los IDs existan. Se puede inscribir el equipo número 15 en una competencia con `max_teams = 12` y responde `201`.

**Workaround actual:** el panel de inscripción calcula `cuposLibres = max_teams − inscritos` y apaga la lista cuando se llena. Funciona para un usuario, **no para dos**: si dos administradores inscriben a la vez, los dos ven cupo libre y los dos guardan.

**Pedido — `422`:**

```json
{ "error": "Datos inválidos",
  "detalles": { "equipo_id": ["El cupo está completo: el máximo es 12 equipos."] } }
```

---

### 1.3 `championship-team-create` no valida duplicados

**Hoy:** nada impide inscribir dos veces el mismo `equipo_id` en la misma `championship_category_id`. Quedan dos filas y el equipo aparece duplicado en la tabla de posiciones.

**Workaround actual:** el frontend excluye de la columna izquierda los que ya están inscritos. No cubre la carrera entre dos usuarios ni una llamada directa a la API.

**Pedido — `422`:**

```json
{ "error": "Datos inválidos",
  "detalles": { "equipo_id": ["El equipo \"Real San Roque\" ya está inscrito en esta competencia."] } }
```

---

### 1.4 No hay forma de inscribir varios equipos de una vez

**Hoy:** `championship-team-create` acepta un equipo por llamada.

**Workaround actual** — `src/pages/competencia/equipos/PanelInscripcion.jsx`: la pantalla permite arrastrar varios equipos y confirmar de una, pero por debajo son **N POST secuenciales**. Al no haber transacción, si el tercero falla los dos primeros ya quedaron guardados, y el panel tiene que informar el éxito parcial — «se inscribieron 2 de 3, estos fallaron» — en vez de un simple éxito o error.

**Pedido:** que el mismo endpoint acepte también un arreglo, en una sola transacción.

```json
POST /championship-team-create
{ "championship_category_id": 2, "equipo_ids": [8, 11, 14] }
```

```json
201
{ "mensaje": "3 equipos inscritos con éxito",
  "data": { "enrolled": [8, 11, 14], "teams_count": 12, "slots_available": 0 } }
```

Con validación **todo o nada**: si un equipo de la lista rompe una regla, no se inscribe ninguno. Eso permite que el frontend devuelva la selección completa a la columna izquierda sin tener que reconciliar estados a medias.

---

### 1.5 Reinscribir un equipo retirado: comportamiento indefinido

**Hoy:** `championship-team-delete` no borra, cambia el `status` a `R` (retirado). Ese equipo deja de aparecer en `GET /championship-team` (que solo devuelve `A` e `I`), así que el frontend lo vuelve a ofrecer como disponible.

**Lo que no está definido:** si se lo vuelve a inscribir, ¿se crea una fila nueva y quedan dos, o se reactiva la existente pasándola a `A`?

**Pedido:** definirlo y documentarlo. La opción recomendada es **reactivar la fila existente**, para que un equipo tenga como máximo una inscripción por competencia y el historial no se multiplique.

---

### 1.6 Se puede retirar un equipo que ya tiene partidos programados

**Hoy:** `championship-team-delete` no revisa si el equipo tiene partidos en esa competencia. Al retirarlo, esos partidos quedan apuntando a un equipo que ya no participa.

**Pedido — `422`,** en la misma línea que la regla que ya existe para `championship-category-delete`:

```json
{ "error": "Datos inválidos",
  "detalles": { "equipo_id": ["Independiente Cotocollao ya tiene 11 partidos programados. Elimine el fixture antes de retirarlo."] } }
```

Y, como ya se hace con `can_delete` en las unidades de competencia, exponer un `can_remove` en la respuesta de 1.1 para poder deshabilitar el botón antes de que el usuario lo intente.

---

### 1.7 Extra — `player-create` descarta `birthdate`

Está en el aviso #2 del contrato: el controller sobrescribe siempre con la fecha del servidor. El formulario de jugadores pide fecha de nacimiento y hoy ese dato se pierde. Es independiente de este módulo, pero conviene arreglarlo antes de que haya jugadores cargados con fecha incorrecta.

---

## P2 — Campos nuevos en `championship_categories`

Salieron de aclarar el modelo de fases. La confusión de origen era tratar «ida y vuelta» como si fuera una fase: **no lo es**, es una opción de la fase regular que duplica los partidos dentro de la misma etapa.

| Campo | Tipo | Obligatorio | Para qué |
|---|---|---|---|
| `two_legs` | `boolean`, default `false` | No | Ida y vuelta. Con 12 equipos: 66 partidos en 11 fechas si es `false`, 132 en 22 si es `true`. |
| `qualifiers_count` | `int`, nullable | Sí, **solo si** la fase incluye eliminatoria | Cuántos equipos de la tabla final pasan al cuadro. Cambia el tamaño entero: 4 son semifinal y final (3 partidos), 8 son cuartos, semis y final (7). |

Se agregan al request y a la respuesta de `championship-category-create` y `-update`, y a la lectura de `championship-category` y `championship-category-detail`.

**Validaciones nuevas — `422`:**

```jsonc
// qualifiers_count ausente con una fase que incluye eliminatoria
{ "detalles": { "qualifiers_count": ["Debe indicar cuántos equipos clasifican a la eliminatoria."] } }

// cambiar two_legs con fixture ya generado
{ "detalles": { "two_legs": ["No puede cambiar ida y vuelta porque ya existen 66 partidos programados. Elimine el fixture primero."] } }
```

### Una pregunta que el modelo actual ya resuelve

Se dudó de si el género de un equipo pertenece al equipo o a la inscripción. **Ninguna de las dos:** pertenece a la **categoría**. `championship_categories` ya expone `category_gender`, así que un club se inscribe en Senior-Masculino y hereda ese género para esa competencia, y puede tener otra inscripción en Senior-Femenino con otro plantel. No hace falta ninguna columna de género nueva. El frontend ya lo lee así y muestra «Se inscribirán como Masculino» antes de guardar.

---

## P3 — Endpoints nuevos

**Todos dependen de P0.** No tiene sentido empezarlos antes de que `matches` acepte escrituras.

### 3.1 Fixture

```
POST /championship-category-fixture-preview/{championship_category_id}
POST /championship-category-fixture-generate/{championship_category_id}
POST /championship-category-fixture-regenerate/{championship_category_id}
POST /championship-category-fixture-match/{championship_category_id}
GET  /championship-category-fixture/{championship_category_id}
```

**`-preview` calcula sin guardar nada.** Es la diferencia entre una acción confiable y una apuesta: generar el fixture es la operación menos reversible del sistema, y la pantalla tiene que poder decir «11 fechas, 66 partidos, del 5 de septiembre al 21 de noviembre» **antes** de escribir.

Request de `-preview` y `-generate`:

```json
{ "start_date": "2026-09-05", "match_days": ["saturday"],
  "courts": ["Cancha 1", "Cancha 2"], "time_slots": ["15:00", "17:00", "19:00"] }
```

`two_legs` no viaja en el body: se lee de la competencia (P2), porque ya se fijó al configurarla y la vista previa no debería poder contradecirla.

Respuesta de `-preview`:

```json
{ "data": { "rounds_count": 11, "matches_count": 66,
            "start_date": "2026-09-05", "end_date": "2026-11-21",
            "matches_per_round": 6, "warnings": [] } }
```

`warnings` en texto cuando las canchas y horarios no alcanzan para la fecha más cargada — mejor eso que fallar en silencio.

**`-regenerate`** borra y rehace, y debe **bloquearse si algún partido ya tiene resultado**:

```json
{ "detalles": { "championship_category_id": ["No se puede regenerar: 4 partidos ya tienen resultado cargado."] } }
```

**`-match`** agrega un partido suelto. Es el equivalente al «Agregar fecha» de CopaFácil y no es un lujo: en una liga barrial siempre hay un partido que se reprograma.

**`GET`** devuelve los partidos agrupados por fecha, con `status` por partido (`jugado` / `pendiente` / `incompleto`). `incompleto` es el que no tiene cancha u horario asignado — se marca en la pantalla para que no llegue así al enlace público.

> **Depende de la pregunta abierta #1:** si los resultados se cargan por Vocalía, `match-update` acá solo toca fecha, hora y cancha, y el marcador queda de solo lectura.

### 3.2 Eliminatoria

```
POST /championship-category-eliminatoria-generate/{championship_category_id}
GET  /championship-category-eliminatoria/{championship_category_id}
```

Arma el cuadro desde la tabla final usando `qualifiers_count`: 1º contra el último clasificado, 2º contra el anteúltimo, y así.

**La regla más importante de esta sección:** no se puede generar hasta que la fase regular termine, porque los cruces salen de la tabla final.

```json
{ "detalles": { "championship_category_id": ["Faltan 8 partidos por jugar en la fase regular para generar la eliminatoria."] } }
```

En la respuesta, los partidos cuyo rival todavía depende de una ronda anterior necesitan decir de dónde sale:

```json
{ "name": "Semifinales", "matches": [
    { "match_id": 71, "home_team": null, "away_team": null,
      "home_from_match_id": 67, "away_from_match_id": 68 } ] }
```

Eso es lo que permite pintar «Ganador C3» en vez de un hueco vacío. Un cuadro con huecos no se entiende; uno con referencias sí.

### 3.3 Clasificación por competencia

```
GET /championship-category-standings/{championship_category_id}
```

Cierra el pendiente que ya está anotado en el contrato base: `view_posiciones` agrega sobre **toda** la tabla `matches`, sin distinguir campeonato ni categoría, así que hoy mezcla competencias distintas en una sola tabla.

```json
{ "data": [
    { "position": 4, "equipo_id": 9, "name": "Deportivo Solanda",
      "played": 3, "won": 1, "drawn": 1, "lost": 1,
      "goals_for": 4, "goals_against": 4, "goal_diff": 0,
      "adjustment": -3, "adjustment_reason": "No presentación en la fecha 1",
      "points": 1 } ],
  "meta": { "round": 3, "rounds_total": 11,
            "tie_break": "points,goal_diff,goals_for",
            "updated_at": "2026-08-22T18:05:00.000000Z" } }
```

`points` ya incluye `adjustment`: el frontend no vuelve a sumarlo. `tie_break` documentado en la respuesta evita que el criterio de desempate quede escrito a mano en el componente — que además es el mismo componente que va a usar la vista pública de la Fase 2.

### 3.4 Ajuste de puntos

```
POST /championship-category-standings-adjustment/{championship_category_id}
GET  /championship-category-standings-adjustments/{championship_category_id}
```

Para la quita de puntos por sanción. Va en tabla propia con el motivo, no como una columna suelta: es lo que se lee debajo de la tabla para que nadie tenga que adivinar por qué un equipo tiene un punto.

```json
POST { "equipo_id": 9, "points": -3, "reason": "No presentación en la fecha 1" }
```

---

## Fase 2 — Vista pública (diferido)

No se construye en este ciclo. Se documenta para que el modelo no tenga que reabrirse después.

**Campos en `championships`:**

| Campo | Tipo | Notas |
|---|---|---|
| `slug` | `string`, único | No adivinable (`apertura-2026-lv8k`, no el id). Es lo único que rompe enlaces ya compartidos si se edita. |
| `is_public` | `boolean`, default `false` | El interruptor «Publicar» de la pantalla de Configuración. |

**Endpoints públicos — sin `Authorization`,** bajo prefijo propio para poder darles CORS y caché distintos y que ningún middleware de auth se cuele por error:

```
GET /public/championship/{slug}
GET /public/championship/{slug}/{category_slug}/standings
GET /public/championship/{slug}/{category_slug}/fixture
GET /public/championship/{slug}/{category_slug}/sanctions
GET /public/championship/{slug}/{category_slug}/scorers
GET /public/championship/{slug}/{category_slug}/team/{team_slug}
```

`standings` y `fixture` devuelven el mismo `data` que 3.1 y 3.3 — es el mismo componente de tabla, montado desde otra cáscara. La diferencia es el shape reducido: **sin cédula, teléfono ni fecha de nacimiento de ningún jugador**. El error fácil acá es reusar el serializer del admin con un filtro; conviene que sea otro.

`GET /public/championship/{slug}` responde `404` si `is_public = false`.

> El patrón ya existe en el proyecto: `view-posiciones`, `view-goleadores` y `view-sanciones` hoy son públicas sin token. Lo que les falta es alcance por competencia y el recorte de datos personales.

---

## Preguntas abiertas

Ninguna es de frontend: cambian tablas o reglas, así que conviene cerrarlas antes de empezar P3.

| # | Pregunta | Por qué bloquea |
|---|---|---|
| 1 | ¿Los resultados (goles, tarjetas, sanciones) se cargan desde **Fixture** o desde **Vocalía**? | Decide si la pantalla de Fixture edita partidos o solo los genera y ordena. Hay un módulo Vocalía en el sidebar; si en la liga es la vocalía quien llena el acta, lo natural es que el resultado entre por ahí. |
| 2 | ¿Cuántos equipos clasifican a la eliminatoria, y qué pasa si no es potencia de 2? | Con 6 clasificados, dos pasan de ronda directo. Define el algoritmo de 3.2 y el valor de `qualifiers_count`. |
| 3 | ¿Un equipo retirado puede volver a inscribirse? | Ver 1.5. Determina si `championship-team-create` crea fila nueva o reactiva. |
| 4 | ¿Qué pasa con los partidos de un equipo retirado a mitad de campeonato? | ¿Se anulan, se dan por perdidos 3-0, se borran? Afecta a la clasificación y a 1.6. |

---

## Checklist

**Desbloquear**
- [ ] `$fillable` en `matches` y `match_details` (P0)

**Arreglar lo que existe**
- [ ] `GET /championship-team/{championship_category_id}` con filtro por unidad (1.1)
- [ ] Validar cupo en `championship-team-create` (1.2)
- [ ] Validar duplicados en `championship-team-create` (1.3)
- [ ] Aceptar `equipo_ids[]` en una transacción (1.4)
- [ ] Definir la reinscripción de un equipo retirado (1.5)
- [ ] Bloquear el retiro con partidos programados + exponer `can_remove` (1.6)
- [ ] `player-create` deja de descartar `birthdate` (1.7)

**Modelo**
- [ ] Migración: `two_legs` y `qualifiers_count` (P2)

**Construir**
- [ ] Fixture: preview, generate, regenerate, partido manual, listado (3.1)
- [ ] Eliminatoria: generar y consultar el cuadro (3.2)
- [ ] Clasificación filtrada por competencia, reemplazando `view_posiciones` (3.3)
- [ ] Ajustes de puntos con motivo, en tabla propia (3.4)

**Cerrar antes de P3**
- [ ] Las 4 preguntas abiertas

**Fase 2** — nada pendiente todavía, solo documentado.
