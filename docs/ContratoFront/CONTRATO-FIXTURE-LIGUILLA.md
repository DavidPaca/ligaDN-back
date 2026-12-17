# Fixture: cuadro de eliminatoria (liguilla)

Complementa a `CONTRATO-FIXTURE.md` y a `FIXTURE-HORARIOS-CANCHAS-OPCIONALES.md`, que ya están implementados. Este documento es la parte que quedó explícitamente fuera de alcance en esos dos: generar y mostrar el cuadro de eliminación directa (cuartos, semis, final) — lo que en la liga se conoce como "liguilla".

No es un ajuste chico como el de horarios/canchas: son **endpoints nuevos** y **una dependencia real con Clasificación**, que hoy tampoco existe.

---

## 1. Antes de leer el resto: hay una dependencia bloqueante

**La liguilla no se puede generar sin la tabla de posiciones de la fase regular, filtrada por esta competencia.** Los cruces salen de ahí: 1º contra el último clasificado, 2º contra el anteúltimo, y así.

Hoy esa tabla **no existe como endpoint propio**. `view_posiciones` agrega sobre *todos* los partidos del sistema, sin distinguir campeonato ni categoría — es el mismo pendiente que ya está anotado en `contrato-api.md` (§6.3) y que mantiene bloqueada la sección "Clasificación" en el frontend.

**Orden real de trabajo, no opcional:**

```
1. GET /championship-category-standings/{id}   <- tiene que existir primero
2. Recién con eso: generar el cuadro de liguilla
```

Si se genera la liguilla contra `view_posiciones` tal como está hoy, los cruces van a salir mal apenas haya más de una categoría o más de un campeonato activo en la liga — mezclaría posiciones de competencias distintas.

---

## 2. Alcance

**Entra:**
- Un campo nuevo en `championship_categories` para saber cuántos equipos clasifican.
- Generar el cuadro desde la tabla de posiciones final de la fase regular.
- Consultar el cuadro ya generado.
- Que el frontend pueda dibujar "Ganador de Cuartos 3" en las rondas siguientes, sin inventar nada.

**No entra:**
- Cargar resultados de los partidos de la liguilla — eso sigue siendo de Vocalía, igual que en la fase regular.
- Reprogramar fecha/horario/cancha de un partido de liguilla — reusa `POST /match-update/{match_id}`, que ya existe y no distingue `stage`.
- Eliminatoria con formato de grupos u otra variante — esto es un cuadro de eliminación directa simple, ida única.

---

## 3. Campo nuevo en `championship_categories`

| Campo | Tipo | Obligatorio | Notas |
|---|---|---|---|
| `qualifiers_count` | `int`, nullable | Sí, **solo si** `tournament_phases_id` corresponde a un formato con eliminatoria | Cuántos equipos de la tabla final pasan al cuadro. Debe ser potencia de 2 (4, 8, 16). Si no lo es, `422` — no hay una regla implícita de "quién pasa directo" para números no exactos. |

Se agrega al request y a la response de `championship-category-create` / `-update`, y a la lectura de `championship-category-detail`.

**Validación nueva:**

```jsonc
// formato con eliminatoria, sin definir qualifiers_count
{ "error": "Datos inválidos",
  "detalles": { "qualifiers_count": ["Debe indicar cuántos equipos clasifican a la eliminatoria."] } }

// no es potencia de 2
{ "error": "Datos inválidos",
  "detalles": { "qualifiers_count": ["Debe ser 4, 8, 16 o 32."] } }
```

---

## 4. Endpoints nuevos

| Método | Ruta | Qué hace |
|---|---|---|
| `POST` | `/match-fixture-eliminatoria-generate/{championship_category_id}` | Genera el cuadro completo desde la tabla de posiciones |
| `GET` | `/match-eliminatoria/{championship_category_id}` | Devuelve el cuadro ya generado, por ronda |

Los partidos de la liguilla usan la misma tabla `matches` que ya existe, con `stage = 'EL'` (ya confirmado y probado en el backend). No hace falta ninguna tabla nueva para los partidos en sí.

### 4.1 `POST /match-fixture-eliminatoria-generate/{championship_category_id}`

**Cuerpo:** vacío. No hay nada que elegir — el cuadro sale entero de la tabla de posiciones y de `qualifiers_count`.

**Condiciones — todas `422` si no se cumplen:**

| Condición | Mensaje |
|---|---|
| La fase regular no terminó (quedan partidos `stage='RE'` sin `status_match='JU'`) | `"Faltan 8 partidos por jugar en la fase regular para generar la eliminatoria."` |
| El formato de la categoría no incluye eliminatoria | `"Esta competencia no tiene eliminatoria en su formato."` |
| `qualifiers_count` no está definido | `"Defina cuántos equipos clasifican antes de generar la eliminatoria."` |
| Ya existe un cuadro generado (`stage='EL'` con partidos vigentes) | `"Esta competencia ya tiene una eliminatoria generada. Elimínela antes de generar otra."` |
| Menos equipos inscritos que `qualifiers_count` | `"Hay menos equipos inscritos (6) que clasificados definidos (8)."` |

**201 Created:**

```json
{
  "mensaje": "Eliminatoria generada: 7 partidos en 3 rondas",
  "data": {
    "rounds": [
      {
        "name": "Cuartos de final",
        "matches": [
          { "match_id": 101, "local_team": { "equipo_id": 5, "nombre_corto": "Ind. Cotocollao" },
            "visitor_team": { "equipo_id": 9, "nombre_corto": "Unión Carcelén" } },
          { "match_id": 102, "local_team": { "equipo_id": 4, "nombre_corto": "Juv. Chillogallo" },
            "visitor_team": { "equipo_id": 6, "nombre_corto": "Real San Roque" } }
        ]
      },
      {
        "name": "Semifinales",
        "matches": [
          { "match_id": 105, "local_team": null, "visitor_team": null,
            "home_from_match_id": 101, "away_from_match_id": 102 }
        ]
      },
      {
        "name": "Final",
        "matches": [
          { "match_id": 107, "local_team": null, "visitor_team": null,
            "home_from_match_id": 105, "away_from_match_id": 106 }
        ]
      }
    ]
  }
}
```

**El campo clave es `home_from_match_id` / `away_from_match_id`.** En las rondas que todavía dependen de un resultado anterior, `local_team`/`visitor_team` van en `null`, y estos dos campos dicen de qué partido sale el rival. Es lo único que le permite al frontend pintar "Ganador de Cuartos 2" en vez de un hueco vacío — sin esto, un cuadro con rondas futuras no se puede mostrar de forma entendible.

**Cruces:** 1º vs último clasificado, 2º vs anteúltimo, así sucesivamente (`seed` estándar de bracket), tomando el orden de `GET /championship-category-standings/{id}` una vez que exista.

### 4.2 `GET /match-eliminatoria/{championship_category_id}`

Misma forma que la respuesta de 4.1, pero para cuando el cuadro ya existe. A medida que se juegan los partidos (vía Vocalía, con `status_match: 'JU'` y goles en `match_details`), los partidos de rondas siguientes dejan de tener `local_team: null` — pero eso corre por cuenta de quien cierre el partido anterior, no de este endpoint.

**`404`** si no hay eliminatoria generada para esta categoría (no confundir con `[]`: acá si no existe, es 404, porque a diferencia del fixture regular, no tiene sentido "consultar una eliminatoria vacía").

---

## 5. Qué falta para que el frontend pueda construir esto

En orden, porque cada uno depende del anterior:

1. **`GET /championship-category-standings/{id}`** — no es parte de este documento, pero es requisito. Sin esto, no hay de dónde sacar el 1º, 2º, 3º lugar.
2. **`qualifiers_count`** en `championship_categories` (sección 3).
3. **Los dos endpoints de la sección 4.**
4. Del lado del frontend: una pestaña o sección "Liguilla" dentro de Fixture, visible solo cuando el formato de la categoría incluye eliminatoria, con su propio estado vacío ("todavía no se puede generar, faltan N partidos de la fase regular") — mismo patrón que ya usamos para "a la espera del sorteo de horarios".

---

## 6. Checklist

- [ ] `GET /championship-category-standings/{id}` (prerrequisito, no es de este documento — repórtenlo si no está en el radar)
- [ ] Migración: `qualifiers_count` en `championship_categories`
- [ ] Validación: `qualifiers_count` obligatorio si el formato incluye eliminatoria, y debe ser potencia de 2
- [ ] `POST /match-fixture-eliminatoria-generate/{id}` con las 5 reglas de negocio de §4.1
- [ ] `GET /match-eliminatoria/{id}` con `home_from_match_id` / `away_from_match_id` en las rondas futuras
- [ ] Confirmar que `POST /match-update/{match_id}` ya funciona igual para partidos con `stage='EL'` (no debería requerir cambios, pero confirmarlo)
