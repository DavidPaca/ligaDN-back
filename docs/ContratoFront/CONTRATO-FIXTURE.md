# Contrato de API — Fixture

Qué necesita el frontend del backend para construir la pantalla **Fixture** del workspace de competencia: generar la programación de una categoría, ver los partidos por fecha, reprogramarlos y agregar partidos a mano.

Escrito sobre [`contrato-api.md`](./contrato-api.md) y respetando sus convenciones y **sus columnas reales**. Donde algo no existe todavía, se dice explícitamente y se propone con la misma forma que el resto del proyecto.

> Rama `devFrontendDavid` · 16 sep 2026.
> Complementa a [`BACKEND-PENDIENTES.md`](./BACKEND-PENDIENTES.md), que lista todo el módulo. Este documento baja al detalle **solo** Fixture.

---

## Índice

1. [Alcance](#1-alcance)
2. [Convenciones que se respetan](#2-convenciones-que-se-respetan)
3. [Prerrequisito: el bug de `$fillable`](#3-prerrequisito-el-bug-de-fillable)
4. [Cambios en el modelo de datos](#4-cambios-en-el-modelo-de-datos)
5. [Reglas de generación](#5-reglas-de-generación)
6. [Endpoints](#6-endpoints)
7. [Cambios en endpoints que ya existen](#7-cambios-en-endpoints-que-ya-existen)
8. [Cómo lo consume el frontend](#8-cómo-lo-consume-el-frontend)
9. [Preguntas abiertas](#9-preguntas-abiertas)
10. [Checklist](#10-checklist)

---

## 1. Alcance

**Entra:**

- Generar el fixture de la **fase regular** (todos contra todos), solo ida o ida y vuelta.
- Vista previa **sin guardar** antes de generar.
- Listar los partidos de una categoría.
- Reprogramar un partido: fecha, horario, cancha.
- Agregar un partido a mano («Agregar fecha» en CopaFácil).
- Eliminar un partido o el fixture completo, mientras no haya resultados.

**No entra, y por qué:**

| Fuera de alcance | Motivo |
|---|---|
| Cargar goles, tarjetas y resultados | Van a `match_details`, que es el flujo de **Vocalía**. `matches` no tiene columnas de marcador: el resultado se calcula desde los eventos. Fixture solo **programa**. |
| Generar la eliminatoria | Depende de que la fase regular termine y de `qualifiers_count`. Se deja preparado el modelo (columna `stage`) para no migrar dos veces, pero sus endpoints van en otro contrato. |
| Vista pública del fixture | Fase 2. Va a reusar la misma respuesta de 6.1. |

---

## 2. Convenciones que se respetan

Todas salen de `contrato-api.md` y se aplican sin excepción en este documento:

| Convención | Cómo se aplica acá |
|---|---|
| Escrituras siempre `POST` con sufijo | `match-fixture-generate/{id}`, `match-fixture-delete/{id}` |
| Filtro por padre en la URL | `match-category/{championship_category_id}`, igual que `player-team/{equipo_id}` |
| Listas → arreglo JSON directo | `GET /match-category/{id}` devuelve `[...]` |
| Detalle / cálculo → `{ "data": {…} }` | La vista previa devuelve `{ "data": {…} }` |
| Crear / actualizar → `{ "mensaje", "data" }` | Con `next_step` cuando corresponde, igual que `championship-category-create` |
| Validación → `422 { "error", "detalles": { campo: [msg] } }` | Mensajes en español, listos para mostrar: el frontend no los reescribe |
| Borrado lógico `status = 'E'` | `matches.status` sigue siendo solo `V`/`E` |
| Estados de negocio en códigos cortos | Como `status_championship = 'AC'`: se agrega `status_match` con códigos de 2 letras |
| FK sin constraint | Columnas nuevas como `unsignedBigInteger` sueltas, igual que el resto de la base |

---

## 3. Prerrequisito: el bug de `$fillable`

Nada de este documento funciona hasta que `matches` acepte escrituras (aviso #1 del contrato). Hoy `match-create`, `match-update` y `match-delete` responden **500 siempre**.

`app/Models/matches.php` — incluye las columnas nuevas de la sección 4:

```php
protected $fillable = [
    'championship_category_id',
    'local_team_id',
    'visitor_team_id',
    'playing_schedule_id',
    'vocalia_id',
    'referee_id',
    'match_date',
    'field_number',
    'observations',
    // nuevas (sección 4)
    'round_number',
    'leg',
    'stage',
    'status_match',
    'status',
];
```

`match_details` tiene el mismo bug. No bloquea Fixture, pero sí el cálculo de marcadores de 6.1: sin eventos no hay goles que contar.

---

## 4. Cambios en el modelo de datos

### 4.1 Hoy

```
matches
├─ match_id                 PK
├─ championship_category_id FK*
├─ local_team_id            FK*
├─ visitor_team_id          FK*
├─ playing_schedule_id      FK*   -> horario
├─ vocalia_id               FK*
├─ referee_id               FK*
├─ match_date               date
├─ field_number             string -> cancha
├─ observations             string
└─ status                   V | E
```

Con eso **no se puede armar un fixture**: no hay forma de saber a qué fecha (jornada) pertenece un partido, si es de ida o de vuelta, si ya se jugó, ni si es de fase regular o de eliminatoria.

### 4.2 Columnas nuevas en `matches`

| Columna | Tipo | Default | Para qué |
|---|---|---|---|
| `round_number` | `unsignedInteger` | — | Número de fecha / jornada. Es lo que agrupa la pantalla: «Fecha 4 · sábado 29 de agosto». |
| `leg` | `unsignedTinyInteger` | `1` | `1` = ida, `2` = vuelta. Con `two_legs = false` siempre vale `1`. |
| `stage` | `char(2)` | `'RE'` | `RE` = fase regular, `EL` = eliminatoria. Se agrega ya para que la eliminatoria reuse la tabla sin otra migración. |
| `status_match` | `char(2)` | `'PR'` | Estado deportivo del partido. Distinto de `status`, que sigue siendo el borrado lógico. |

**Catálogo de `status_match`:**

| Código | Nombre | Quién lo pone |
|---|---|---|
| `PR` | Programado | Fixture, al generar o crear |
| `AP` | Aplazado | Fixture, al reprogramar sin fecha nueva |
| `SU` | Suspendido | Fixture o Vocalía |
| `JU` | Jugado | **Solo Vocalía**, al cerrar el acta |

> Igual que pasa con `equipos.estado` vs `championship_teams.status`, acá conviven dos columnas de nombre parecido con catálogos distintos: `status` (V/E, existe o fue borrado) y `status_match` (PR/AP/SU/JU, en qué va el partido). Conviene dejarlo comentado en el modelo.

### 4.3 Columna nueva en `championship_categories`

| Columna | Tipo | Default | Para qué |
|---|---|---|---|
| `two_legs` | `boolean` | `false` | Ida y vuelta. Se fija al configurar la categoría, no al generar: así la vista previa no puede contradecirla. |

**Ida y vuelta no es una fase.** Es una opción de la fase regular que duplica los partidos dentro de la misma etapa. Con 12 equipos: 66 partidos en 11 fechas, o 132 en 22.

### 4.4 Recomendado en `playing_schedules`

El catálogo de horarios hoy tiene `details` y `description` de texto libre, sin validación (aviso #4 del contrato). Para ordenar los partidos de una fecha por hora hace falta algo comparable:

| Columna | Tipo | Para qué |
|---|---|---|
| `start_time` | `time`, nullable | `15:00:00`. Ordena los partidos de una misma fecha y se muestra en la pantalla. Si es `null`, el frontend usa `details`. |

### 4.5 Migración

```php
// database/migrations/2026_09_16_000001_add_fixture_columns.php
Schema::table('matches', function (Blueprint $table) {
    $table->unsignedInteger('round_number')->nullable()->after('championship_category_id');
    $table->unsignedTinyInteger('leg')->default(1)->after('round_number');
    $table->char('stage', 2)->default('RE')->after('leg');
    $table->char('status_match', 2)->default('PR')->after('stage');

    $table->index(['championship_category_id', 'stage', 'round_number']);
});

Schema::table('championship_categories', function (Blueprint $table) {
    $table->boolean('two_legs')->default(false)->after('max_teams');
});

Schema::table('playing_schedules', function (Blueprint $table) {
    $table->time('start_time')->nullable()->after('details');
});
```

`round_number` va `nullable` solo para no romper el partido huérfano que ya existe (`match_id = 1`, contrato §6.4). Todo partido nuevo debe traerlo.

El índice compuesto cubre la consulta más frecuente de la pantalla: los partidos de una categoría, de una etapa, ordenados por fecha.

---

## 5. Reglas de generación

### 5.1 Cuántas fechas y partidos

Con `n` equipos inscritos en estado `A`:

| | `n` par | `n` impar |
|---|---|---|
| Fechas (solo ida) | `n − 1` | `n` |
| Partidos por fecha | `n / 2` | `(n − 1) / 2` |
| Equipos que descansan por fecha | 0 | 1 |
| Partidos totales (solo ida) | `n(n − 1) / 2` | `n(n − 1) / 2` |
| Con `two_legs = true` | × 2 fechas y × 2 partidos | × 2 fechas y × 2 partidos |

**Ejemplos que el frontend usa para verificar la respuesta:**

| Equipos | Ida y vuelta | Fechas | Partidos por fecha | Partidos | Descansa |
|---|---|---|---|---|---|
| 12 | no | 11 | 6 | 66 | — |
| 12 | sí | 22 | 6 | 132 | — |
| 5 | no | 5 | 2 | 10 | 1 por fecha |
| 2 | no | 1 | 1 | 1 | — |

### 5.2 Algoritmo de emparejamiento

**Método del círculo (Berger).** Es el estándar de round-robin y garantiza las tres condiciones que importan:

1. Cada par de equipos se enfrenta exactamente una vez por vuelta.
2. Ningún equipo juega dos veces en la misma fecha.
3. La localía se alterna — nadie juega todas las fechas de local.

Con `n` impar se agrega un equipo ficticio: quien lo enfrenta, **descansa** esa fecha. **No se guarda ninguna fila** para el descanso — ver pregunta abierta 9.2.

**Vuelta (`two_legs = true`):** las fechas `n` a `2(n − 1)` repiten los cruces de la ida en el mismo orden, con **local y visitante invertidos** y `leg = 2`.

**Orden de los equipos:** el orden inicial del círculo debe ser aleatorio, o todos los campeonatos de la liga tendrían la misma primera fecha. Si se quiere poder reproducir un fixture, aceptar un `seed` opcional.

### 5.3 Asignación de fechas, horarios y canchas

Para cada fecha `k`:

1. **`match_date`:** la primera fecha es el primer día de `match_days` a partir de `start_date`. Cada fecha siguiente avanza **una semana**.
2. Si `match_days` tiene más de un día (sábado y domingo), los partidos de esa fecha se reparten entre ellos: primero se llena el sábado, después el domingo.
3. Dentro de cada día, los partidos se asignan recorriendo **horario × cancha**: `15:00 Cancha 1`, `15:00 Cancha 2`, `17:00 Cancha 1`…

**Capacidad:**

```
huecos por fecha = cantidad de match_days × cantidad de horarios × cantidad de canchas
```

Si `huecos por fecha < partidos por fecha`, **no se puede generar**: `422`. Con 12 equipos hacen falta 6 huecos — por ejemplo, 1 día × 3 horarios × 2 canchas.

### 5.4 Condiciones para generar

| Condición | Si no se cumple |
|---|---|
| La categoría existe y `status = 'V'` | `404` |
| Hay al menos 2 equipos inscritos en estado `A` | `422` |
| No existe un fixture vigente de fase regular para la categoría | `422` — hay que eliminarlo primero (6.5) |
| `match_days`, `playing_schedule_ids` y `field_numbers` no vienen vacíos | `422` |
| Todos los `playing_schedule_ids` existen y están `V` | `422` |
| Alcanzan los huecos por fecha | `422` |
| La última fecha cae antes de `championships.end_date` | **Aviso** en `warnings`, no bloquea — `end_date` es opcional |

**Todo en una transacción.** Si falla el partido 40 de 66, no queda ninguno guardado.

---

## 6. Endpoints

| Método | Ruta | Qué hace | Estado hoy |
|---|---|---|---|
| `GET` | `/match-category/{championship_category_id}` | Partidos de una categoría | **Nuevo** |
| `POST` | `/match-fixture-preview/{championship_category_id}` | Calcula el fixture sin guardar | **Nuevo** |
| `POST` | `/match-fixture-generate/{championship_category_id}` | Genera y guarda | **Nuevo** |
| `POST` | `/match-create` | Agrega un partido a mano | Existe, roto |
| `POST` | `/match-update/{match_id}` | Reprograma un partido | Existe, roto |
| `POST` | `/match-delete/{match_id}` | Elimina un partido | Existe, roto |
| `POST` | `/match-fixture-delete/{championship_category_id}` | Elimina el fixture completo | **Nuevo** |

Rutas para `routes/api.php`, dentro del grupo `auth:sanctum` (ajustar el nombre del controller al existente de partidos):

```php
Route::get('/match-category/{championship_category_id}', [MatchController::class, 'byCategory']);
Route::post('/match-fixture-preview/{championship_category_id}', [MatchController::class, 'fixturePreview']);
Route::post('/match-fixture-generate/{championship_category_id}', [MatchController::class, 'fixtureGenerate']);
Route::post('/match-fixture-delete/{championship_category_id}', [MatchController::class, 'fixtureDelete']);
// match-create, match-update/{match_id} y match-delete/{match_id} ya están registradas
```

---

### 6.1 `GET /match-category/{championship_category_id}` — 🔒 token — NUEVO

Partidos vigentes (`status = 'V'`) de una categoría. Alimenta toda la pantalla de Fixture.

**Query params opcionales:**

| Param | Tipo | Default | Notas |
|---|---|---|---|
| `stage` | `'RE'` \| `'EL'` | `'RE'` | La pantalla de Fixture siempre pide `RE` |
| `equipo_id` | int | — | Filtro «solo mi equipo» |

**Orden:** `round_number`, `match_date`, `playing_schedules.start_time`, `field_number`.

Arreglo plano, igual que el resto de las listas del proyecto. **El agrupado por fecha lo hace el frontend.**

**200 OK**

```json
[
  {
    "match_id": 41,
    "championship_category_id": 2,
    "round_number": 3,
    "leg": 1,
    "stage": "RE",
    "status_match": "JU",
    "status_match_label": "Jugado",
    "match_date": "2026-08-22",
    "field_number": "Cancha 1",
    "observations": null,

    "playing_schedule": { "playing_schedule_id": 1, "details": "15:00", "start_time": "15:00:00" },

    "local_team":   { "equipo_id": 5, "nombre_completo": "Independiente Cotocollao",
                      "nombre_corto": "Ind. Cotocollao", "abrebiatura": "IC", "imagen": null },
    "visitor_team": { "equipo_id": 8, "nombre_completo": "Real San Roque",
                      "nombre_corto": "Real S. Roque", "abrebiatura": "RSR", "imagen": null },

    "local_goals": 3,
    "visitor_goals": 0,

    "is_complete": true,
    "can_edit": false,
    "can_delete": false
  },
  {
    "match_id": 44,
    "championship_category_id": 2,
    "round_number": 4,
    "leg": 1,
    "stage": "RE",
    "status_match": "PR",
    "status_match_label": "Programado",
    "match_date": "2026-08-29",
    "field_number": null,
    "observations": null,
    "playing_schedule": null,
    "local_team":   { "equipo_id": 7, "nombre_completo": "Unión Carcelén", "nombre_corto": "U. Carcelén", "abrebiatura": "UC", "imagen": null },
    "visitor_team": { "equipo_id": 6, "nombre_completo": "Deportivo Solanda", "nombre_corto": "Dep. Solanda", "abrebiatura": "DS", "imagen": null },
    "local_goals": null,
    "visitor_goals": null,
    "is_complete": false,
    "can_edit": true,
    "can_delete": true
  }
]
```

**Campos calculados — no son columnas:**

| Campo | Cómo se calcula |
|---|---|
| `local_goals` / `visitor_goals` | Conteo de `match_details` con `event_type = 'GOL'` y `status = 'V'` por equipo. Un gol con `is_own_goal = 1` suma al **rival**. `null` si `status_match != 'JU'`. |
| `is_complete` | `false` si falta `match_date`, `playing_schedule_id` o `field_number`. Es lo que la pantalla marca en color de aviso, para que no llegue así al enlace público. |
| `can_edit` | `false` si `status_match = 'JU'` |
| `can_delete` | `false` si `status_match = 'JU'` o si el partido tiene algún `match_details` vigente |
| `status_match_label` | Traducción del código, igual que `type_label` en campeonatos |

`local_team` y `visitor_team` van **embebidos**. Sin eso, el frontend tendría que cruzar contra `GET /equipo` para pintar cada nombre — el mismo problema que hoy tiene `championship-team` (ver `BACKEND-PENDIENTES.md` 1.1).

**Otras respuestas:** `404` si la categoría no existe o fue eliminada. **Una categoría sin fixture devuelve `[]`, no `404`** — es un estado normal, el frontend lo usa para mostrar el formulario de generación.

---

### 6.2 `POST /match-fixture-preview/{championship_category_id}` — 🔒 token — NUEVO

Calcula el fixture **sin escribir nada** en la base.

Generar el fixture es la acción menos reversible del sistema. Esta llamada permite que la pantalla diga «11 fechas, 66 partidos, del 5 de septiembre al 14 de noviembre» **antes** de guardar, y que el usuario vea los cruces de la primera fecha.

**Cuerpo de la petición**

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `start_date` | date | sí | Desde cuándo buscar el primer día de juego |
| `match_days` | int[] | sí | Días de la semana ISO: `1` lunes … `6` sábado, `7` domingo |
| `playing_schedule_ids` | int[] | sí | Horarios del catálogo `playing_schedules`, en el orden en que se llenan |
| `field_numbers` | string[] | sí | Canchas disponibles: `["Cancha 1", "Cancha 2"]` |
| `seed` | int | no | Para reproducir el mismo sorteo. Si no viene, aleatorio |

`two_legs` **no se envía**: se lee de la categoría (4.3).

```json
{
  "start_date": "2026-09-05",
  "match_days": [6],
  "playing_schedule_ids": [1, 2, 3],
  "field_numbers": ["Cancha 1", "Cancha 2"]
}
```

**200 OK**

```json
{
  "data": {
    "teams_count": 12,
    "two_legs": false,
    "rounds_count": 11,
    "matches_per_round": 6,
    "matches_count": 66,
    "slots_per_round": 6,
    "start_date": "2026-09-05",
    "end_date": "2026-11-14",
    "seed": 48213,
    "warnings": [],
    "rounds": [
      {
        "round_number": 1,
        "leg": 1,
        "bye_team": null,
        "matches": [
          { "match_date": "2026-09-05", "playing_schedule_id": 1, "schedule_details": "15:00",
            "field_number": "Cancha 1",
            "local_team":   { "equipo_id": 5, "nombre_corto": "Ind. Cotocollao" },
            "visitor_team": { "equipo_id": 8, "nombre_corto": "Real S. Roque" } }
        ]
      }
    ]
  }
}
```

**Por qué devuelve `seed`:** el orden de los equipos es aleatorio (5.2). El frontend reenvía el mismo `seed` a `match-fixture-generate`, así **lo que se guarda es exactamente lo que se vio** en la vista previa y no otro sorteo.

**`bye_team`** trae el equipo que descansa esa fecha cuando la cantidad es impar; `null` si es par.

**`warnings`** son avisos que no bloquean, en español:

```json
"warnings": ["La última fecha (14 nov 2026) cae después del cierre del campeonato (31 oct 2026)."]
```

**Otras respuestas:** `404` categoría inexistente · `422` según la tabla de 6.3.

---

### 6.3 `POST /match-fixture-generate/{championship_category_id}` — 🔒 token — NUEVO

Mismo cuerpo que 6.2, **más `seed`** tomado de la respuesta de la vista previa. Crea todos los partidos en una transacción, con `stage = 'RE'` y `status_match = 'PR'`.

```json
{
  "start_date": "2026-09-05",
  "match_days": [6],
  "playing_schedule_ids": [1, 2, 3],
  "field_numbers": ["Cancha 1", "Cancha 2"],
  "seed": 48213
}
```

**201 Created**

```json
{
  "mensaje": "Fixture generado con éxito: 66 partidos en 11 fechas",
  "data": {
    "championship_category_id": 2,
    "rounds_count": 11,
    "matches_count": 66,
    "start_date": "2026-09-05",
    "end_date": "2026-11-14"
  },
  "next_step": { "action": "go_fixture", "label": "Ver el fixture",
                 "championship_id": 1, "championship_category_id": 2 }
}
```

**Reglas de negocio — `422`** (aplican también a 6.2):

| Situación | `detalles` |
|---|---|
| Menos de 2 equipos inscritos en estado `A` | `{"championship_category_id": ["Inscriba al menos 2 equipos para generar el fixture."]}` |
| Ya existe un fixture vigente de fase regular | `{"championship_category_id": ["Esta categoría ya tiene un fixture de 66 partidos. Elimínelo antes de generar uno nuevo."]}` |
| `match_days` vacío o con valores fuera de 1–7 | `{"match_days": ["Seleccione al menos un día de juego."]}` |
| `playing_schedule_ids` vacío | `{"playing_schedule_ids": ["Seleccione al menos un horario."]}` |
| Un horario no existe o está eliminado | `{"playing_schedule_ids": ["El horario seleccionado no existe o fue eliminado."]}` |
| `field_numbers` vacío | `{"field_numbers": ["Indique al menos una cancha."]}` |
| No alcanzan los huecos | `{"field_numbers": ["Cada fecha tiene 6 partidos y solo hay 4 horarios disponibles (1 día × 2 horarios × 2 canchas). Agregue horarios o canchas."]}` |
| `start_date` inválida | `{"start_date": ["La fecha de inicio no es válida."]}` |

El mensaje de capacidad da la cuenta completa a propósito: el usuario sabe exactamente qué agregar para destrabarlo.

---

### 6.4 `POST /match-create` — 🔒 token — EXISTE, ROTO

Agrega **un** partido a mano. Es el camino «Agregar fecha» / «Agregar partido»: para armar el fixture sin generación automática, o para completar una fecha.

**Cuerpo de la petición**

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `championship_category_id` | int | sí | Debe existir y estar `V` |
| `round_number` | int | sí | ≥ 1 |
| `local_team_id` | int | sí | Inscrito en la categoría con estado `A` |
| `visitor_team_id` | int | sí | Inscrito en la categoría con estado `A`, distinto del local |
| `leg` | int | no | Default `1` |
| `match_date` | date | no | Puede quedar para después: el partido sale `is_complete = false` |
| `playing_schedule_id` | int | no | Debe existir y estar `V` |
| `field_number` | string | no | |
| `observations` | string | no | Máx. 500 |

`stage` y `status_match` **no se aceptan** en el cuerpo: el backend pone `RE` y `PR`.

```json
{
  "championship_category_id": 2,
  "round_number": 4,
  "local_team_id": 4,
  "visitor_team_id": 8,
  "match_date": "2026-08-29",
  "playing_schedule_id": 1,
  "field_number": "Cancha 2"
}
```

**201 Created** — `data` con la misma forma que un elemento de 6.1:

```json
{ "mensaje": "Partido agregado a la fecha 4", "data": { "match_id": 67, "round_number": 4, "…": "…" } }
```

**Reglas de negocio — `422`:**

| Situación | `detalles` |
|---|---|
| Local y visitante son el mismo equipo | `{"visitor_team_id": ["Un equipo no puede jugar contra sí mismo."]}` |
| Un equipo no está inscrito o no está activo | `{"local_team_id": ["Unión Carcelén no está inscrito en esta categoría."]}` |
| Un equipo ya juega en esa fecha | `{"local_team_id": ["Juventud Chillogallo ya tiene un partido en la fecha 4."]}` |
| El cruce ya existe en esa vuelta | `{"visitor_team_id": ["Juventud Chillogallo y Real San Roque ya se enfrentan en la fecha 7 de la ida."]}` |
| Misma fecha, horario y cancha ocupados | `{"field_number": ["Cancha 2 ya está ocupada el 29 ago a las 15:00."]}` |
| `round_number` < 1 | `{"round_number": ["La fecha debe ser 1 o mayor."]}` |

---

### 6.5 `POST /match-update/{match_id}` — 🔒 token — EXISTE, ROTO

**Reprograma** un partido. Es el ✎ de cada fila: cambiar la hora o la cancha es lo más común en una liga barrial.

**Cuerpo de la petición** — solo estos campos, el resto se ignora:

| Campo | Tipo | Oblig. | Notas |
|---|---|---|---|
| `match_date` | date | no | |
| `playing_schedule_id` | int \| null | no | |
| `field_number` | string \| null | no | |
| `observations` | string | no | Máx. 500. Se acepta también en partidos jugados |
| `status_match` | `'PR'` \| `'AP'` \| `'SU'` | no | **`JU` no se acepta**: lo pone Vocalía |

No se pueden cambiar `local_team_id`, `visitor_team_id`, `round_number`, `leg` ni `stage`. Para cambiar un cruce se elimina el partido (6.6) y se crea otro (6.4).

```json
{ "match_date": "2026-08-30", "playing_schedule_id": 2, "field_number": "Cancha 1" }
```

**200 OK** — `data` con la misma forma que un elemento de 6.1:

```json
{ "mensaje": "Partido reprogramado", "data": { "match_id": 44, "match_date": "2026-08-30", "…": "…" } }
```

**Reglas de negocio — `422`:**

| Situación | `detalles` |
|---|---|
| El partido ya se jugó y se intenta cambiar algo que no es `observations` | `{"match_id": ["El partido ya se jugó: solo se pueden editar las observaciones."]}` |
| Se envía `status_match = 'JU'` | `{"status_match": ["El resultado se registra desde Vocalía."]}` |
| Misma fecha, horario y cancha ocupados por otro partido | `{"field_number": ["Cancha 1 ya está ocupada el 30 ago a las 17:00."]}` |
| Un equipo del partido ya juega otro partido ese mismo día | `{"match_date": ["Unión Carcelén ya juega el 30 ago."]}` |

**Otras respuestas:** `404` si el partido no existe o fue eliminado.

---

### 6.6 `POST /match-delete/{match_id}` — 🔒 token — EXISTE, ROTO

Borrado lógico de un partido (`status = 'E'`). Sin cuerpo.

**200 OK**

```json
{ "status": "success", "mensaje": "Partido eliminado", "data": { "match_id": 44, "status": "E" } }
```

**Reglas de negocio — `422`:**

| Situación | `detalles` |
|---|---|
| El partido ya se jugó | `{"match_id": ["No se puede eliminar un partido jugado."]}` |
| Tiene eventos registrados | `{"match_id": ["El partido tiene goles o tarjetas registrados. Elimínelos desde Vocalía primero."]}` |

---

### 6.7 `POST /match-fixture-delete/{championship_category_id}` — 🔒 token — NUEVO

Borrado lógico de **todos** los partidos de fase regular de la categoría. Es la acción de la zona de peligro de Fixture, y el paso previo obligatorio para volver a generar (6.3).

Se eligió **eliminar + generar** en lugar de un «regenerar» en una sola llamada: son dos acciones que ya siguen la convención `-delete` / `-generate`, y obliga a que el usuario confirme la destrucción por separado.

**Cuerpo:** vacío.

**200 OK**

```json
{
  "status": "success",
  "mensaje": "Fixture eliminado: 66 partidos",
  "data": { "championship_category_id": 2, "deleted_count": 66 }
}
```

**Reglas de negocio — `422`:**

| Situación | `detalles` |
|---|---|
| Algún partido ya se jugó | `{"championship_category_id": ["No se puede eliminar el fixture: 4 partidos ya se jugaron."]}` |
| Algún partido tiene eventos | `{"championship_category_id": ["No se puede eliminar el fixture: hay partidos con goles o tarjetas registrados."]}` |
| No hay fixture | `{"championship_category_id": ["Esta categoría no tiene fixture."]}` |

---

## 7. Cambios en endpoints que ya existen

Para que el resto del workspace sepa que hay fixture sin tener que pedir la lista de partidos.

### 7.1 `GET /championship-category-detail/{championship_category_id}`

**Agregar** a `data`:

```json
{
  "two_legs": false,
  "fixture": {
    "generated": true,
    "rounds_count": 11,
    "matches_count": 66,
    "played_count": 18,
    "pending_count": 48,
    "incomplete_count": 2,
    "current_round": 4,
    "next_match_date": "2026-08-29"
  }
}
```

Sin fixture: `"fixture": { "generated": false }`.

**Regla del `menu`** para la opción `fixture` — la actual queda, se aclara:

| Situación | `enabled` | `disabled_reason` |
|---|---|---|
| Menos de 2 equipos | `false` | `"Inscriba al menos 2 equipos para generar el fixture."` |
| 2 o más equipos | `true` | `null` |

**Regla de `next_step`** — se agrega el caso con fixture:

| Situación | `next_step.action` | `label` |
|---|---|---|
| Menos de 2 equipos | `go_teams` | `Inscribir equipos` |
| 2+ equipos, sin fixture | `go_fixture` | `Generar el fixture` |
| Con fixture, partidos pendientes | `go_fixture` | `Ver la fecha 4` |
| Con fixture, todo jugado | `go_standings` | `Ver la clasificación` |

### 7.2 `GET /championship-category/{championship_id}`

`matches_count` ya existe. Solo confirmar que cuenta **únicamente** partidos con `status = 'V'` — hoy es lo que decide `can_delete`, y un partido eliminado no debería impedir desvincular la categoría.

### 7.3 `POST /championship-category-create` y `-update/{id}`

- Aceptar `two_legs` (boolean, opcional, default `false`).
- En `-update`, `422` si cambia `two_legs` con fixture vigente:

```json
{ "detalles": { "two_legs": ["No puede cambiar ida y vuelta porque ya existen 66 partidos programados. Elimine el fixture primero."] } }
```

### 7.4 `POST /championship-team-create` y `-delete/{id}`

Con fixture generado, inscribir o retirar un equipo deja el calendario inconsistente: el nuevo no tiene partidos, o el retirado deja partidos huérfanos.

```json
// create con fixture vigente
{ "detalles": { "championship_category_id": ["No puede inscribir equipos: la categoría ya tiene fixture. Elimínelo primero."] } }

// delete de un equipo con partidos programados
{ "detalles": { "equipo_id": ["Unión Carcelén tiene 11 partidos programados. Elimine el fixture antes de retirarlo."] } }
```

### 7.5 `GET /playing-schedule`

Devolver `start_time` (4.4) y **ordenar por `start_time`**. El selector de horarios de la pantalla de generación se muestra en ese orden, y ese orden es el que usa 5.3 para llenar la fecha.

---

## 8. Cómo lo consume el frontend

Para que el backend vea exactamente qué llamadas va a recibir y en qué orden.

### 8.1 Servicio

`src/services/MatchService.js`, con el mismo patrón que el resto de `src/services`:

```js
import apiRest from './ApiRest';

// Lista plana: el agrupado por fecha se hace en la pantalla
const getMatchesByCategory = async (championship_category_id, params = {}) => {
    try {
        const response = await apiRest.get(`/match-category/${championship_category_id}`, { params });
        return response.data;
    } catch (error) {
        console.error("Error al obtener los partidos:", error);
        throw error;
    }
};

// Calcula sin guardar. Devuelve { data } y se desenvuelve aquí.
const previewFixture = async (championship_category_id, data) => {
    try {
        const response = await apiRest.post(`/match-fixture-preview/${championship_category_id}`, data);
        return response.data.data;
    } catch (error) {
        console.error("Error al calcular el fixture:", error);
        throw error;
    }
};

const generateFixture = async (championship_category_id, data) => {
    try {
        const response = await apiRest.post(`/match-fixture-generate/${championship_category_id}`, data);
        return response.data;
    } catch (error) {
        console.error("Error al generar el fixture:", error);
        throw error;
    }
};

const deleteFixture = async (championship_category_id) => { /* POST /match-fixture-delete/{id} */ };
const createMatch   = async (data)                     => { /* POST /match-create */ };
const updateMatch   = async (match_id, data)           => { /* POST /match-update/{id} */ };
const deleteMatch   = async (match_id)                 => { /* POST /match-delete/{id} */ };

export { getMatchesByCategory, previewFixture, generateFixture,
         deleteFixture, createMatch, updateMatch, deleteMatch };
```

Los `422` se pasan a `manejarErrorApi` de `src/utils/apiErrors.js`, que pinta cada mensaje bajo su campo del formulario. Por eso **las claves de `detalles` tienen que coincidir con los nombres de los campos del request** — si llega un error en `match_days`, se pinta bajo el selector de días.

### 8.2 Flujo de la pantalla

```
Entrar a Fixture
  └─ GET /championship-category-detail/{id}        (ya cargado por CompetenciaLayout)
  └─ GET /match-category/{id}
       │
       ├─ []  → SIN FIXTURE
       │    ├─ GET /playing-schedule                (selector de horarios)
       │    ├─ formulario: inicio · días · horarios · canchas
       │    ├─ «Vista previa»   → POST /match-fixture-preview/{id}
       │    │     muestra: 11 fechas · 66 partidos · 5 sep → 14 nov · cruces de la fecha 1
       │    └─ «Generar»        → POST /match-fixture-generate/{id}   (con el seed de la vista previa)
       │          → recargar detalle + lista
       │
       │    alternativa: «Armar a mano» → POST /match-create  (uno por partido)
       │
       └─ [...] → CON FIXTURE
            ├─ partidos agrupados por round_number
            ├─ filtro «solo mi equipo»      → GET /match-category/{id}?equipo_id=4
            ├─ ✎ en un partido              → POST /match-update/{match_id}
            ├─ 🗑 en un partido              → POST /match-delete/{match_id}   (si can_delete)
            ├─ «Agregar partido»            → POST /match-create
            └─ zona de peligro «Eliminar fixture» → POST /match-fixture-delete/{id}
```

### 8.3 Lo que se desbloquea en el frontend

Cuando P0 y los endpoints de este documento estén en producción:

- Quitar `'fixture'` de `SIN_BACKEND` en `src/components/layout/competencia/CompetenciaSidebar.jsx`.
- Quitar `'go_fixture'` de `ACCIONES_EN_CONSTRUCCION` en `src/utils/navegacionTorneos.js`.
- Agregar la ruta `fixture` dentro del scope de competencia en `src/routes/AppRouter.jsx`.

---

## 9. Preguntas abiertas

### 9.1 ¿Quién marca un partido como jugado?

Este contrato asume que **`status_match = 'JU'` lo pone Vocalía** al cerrar el acta, y que Fixture nunca lo toca. Tiene sentido con el modelo: el marcador no está en `matches`, se calcula de `match_details`, que es la tabla de Vocalía.

**Confirmar**, porque cambia 6.5: si Fixture también pudiera cerrar partidos, habría que aceptar `JU` ahí.

### 9.2 ¿El descanso se guarda?

Con cantidad impar de equipos, uno descansa por fecha. La propuesta es **no guardar ninguna fila** para eso, porque `local_team_id` y `visitor_team_id` con uno en `null` complicaría todas las consultas de clasificación.

El frontend calcula quién descansa en cada fecha: equipos inscritos menos los que juegan. La vista previa sí lo devuelve (`bye_team`) porque ahí todavía no hay filas.

**Confirmar** si la liga necesita que el descanso figure en algún reporte o acta.

### 9.3 ¿Partido aplazado mantiene su fecha?

Un partido `AP` sigue perteneciendo a su `round_number` original aunque se juegue semanas después. Así la «fecha 4» sigue teniendo sus 6 partidos.

**Confirmar** que la clasificación por fecha (si alguna vez se necesita) debe respetar el `round_number` y no la `match_date` real.

### 9.4 ¿Dos categorías comparten canchas?

Las validaciones de choque de 6.4 y 6.5 miran solo **dentro de la categoría**. Si Senior-Masculino y Senior-Femenino juegan en la misma cancha el mismo sábado, este contrato **no lo detecta**.

**Confirmar** si las canchas son compartidas por toda la liga. Si lo son, la validación de choque tiene que mirar todo el campeonato, y conviene que la generación lo tenga en cuenta.

---

## 10. Checklist

**Desbloquear**
- [ ] `$fillable` en `matches`, incluidas las columnas nuevas (§3)
- [ ] `$fillable` en `match_details`, para poder calcular marcadores (§3)

**Modelo**
- [ ] Migración: `round_number`, `leg`, `stage`, `status_match` en `matches` (§4.2)
- [ ] Migración: `two_legs` en `championship_categories` (§4.3)
- [ ] Migración: `start_time` en `playing_schedules` (§4.4)
- [ ] Índice `championship_category_id, stage, round_number` (§4.5)

**Endpoints nuevos**
- [ ] `GET /match-category/{id}` con equipos embebidos y marcador calculado (§6.1)
- [ ] `POST /match-fixture-preview/{id}` sin escritura, devolviendo `seed` (§6.2)
- [ ] `POST /match-fixture-generate/{id}` en transacción, respetando `seed` (§6.3)
- [ ] `POST /match-fixture-delete/{id}` (§6.7)

**Endpoints existentes**
- [ ] `match-create` con las validaciones de §6.4
- [ ] `match-update` limitado a reprogramar, sin aceptar `JU` (§6.5)
- [ ] `match-delete` bloqueado si hay resultado o eventos (§6.6)
- [ ] `championship-category-detail` con `two_legs`, bloque `fixture` y `next_step` nuevo (§7.1)
- [ ] `championship-category-create` / `-update` con `two_legs` (§7.3)
- [ ] `championship-team-create` / `-delete` bloqueados con fixture vigente (§7.4)
- [ ] `playing-schedule` con `start_time` y ordenado (§7.5)

**Antes de empezar**
- [ ] Responder las 4 preguntas de §9
