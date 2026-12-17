# Fixture: horario y cancha deben ser opcionales al generar

Corrección puntual a la validación de `match-fixture-preview` y `match-fixture-generate`. No es un endpoint nuevo — es un cambio de una regla de validación en los que ya existen.

---

## El problema, con evidencia

**Motivo real:** en una liga barrial, el horario y la cancha de cada partido no se conocen en el momento de armar el fixture. Se definen después, en una reunión presencial donde los representantes de cada equipo sortean los horarios. Pedirlos como obligatorios al generar bloquea el flujo real de trabajo.

El frontend ya se ajustó para reflejar esto: la pantalla de generación **ya no tiene** los campos de horario ni cancha — solo pide la fecha de la primera jornada y los días de la semana en que se juega.

**Pero el backend los sigue rechazando.** Con el campo directamente ausente del cuerpo de la petición, la respuesta sigue siendo:

```json
{ "error": "Datos inválidos", "detalles": { "playing_schedule_ids": ["Seleccione al menos un horario."] } }
```

Body real que se envía hoy desde el frontend (confirmado, sin el campo):

```json
{ "start_date": "2026-03-14", "match_days": [6] }
```

Esto descarta cualquier solución del lado del cliente: no hay forma de generar el fixture sin inventar valores falsos de horario y cancha, lo cual sería peor — se vería como si ya estuviera decidido algo que todavía no se decidió.

---

## El cambio necesario

En la validación de **`POST /match-fixture-preview/{championship_category_id}`** y **`POST /match-fixture-generate/{championship_category_id}`**, los campos `playing_schedule_ids` y `field_numbers` tienen que dejar de ser obligatorios incondicionalmente.

**Buscar algo como esto** (o el `FormRequest` equivalente):

```php
'playing_schedule_ids' => 'required|array|min:1',
'field_numbers'        => 'required|array|min:1',
```

**Y reemplazarlo por:**

```php
'playing_schedule_ids'   => 'sometimes|array|min:1',
'playing_schedule_ids.*' => 'integer|exists:playing_schedules,playing_schedule_id',
'field_numbers'          => 'sometimes|array|min:1',
'field_numbers.*'        => 'string',
```

`sometimes` hace que la regla solo se evalúe si la clave viene en la petición. Si el frontend no la manda (que es el caso ahora), no se valida nada — y si en el futuro alguien sí quiere fijar horarios desde ya, puede mandarla y ahí sí se valida que no venga vacía.

---

## Qué tiene que pasar en la generación cuando vienen vacíos

Con `playing_schedule_ids` y `field_numbers` ausentes, cada partido generado debe quedar con:

```json
{ "match_date": "2026-03-14", "playing_schedule_id": null, "field_number": null, "round_number": 1 }
```

Es decir: **se asigna la fecha del día según `match_days`, pero no se reparte horario ni cancha** — no hay nada que repartir. La validación de capacidad ("¿alcanzan los horarios y canchas para todos los partidos de la fecha?") solo debería correr si `playing_schedule_ids` y `field_numbers` vienen presentes; si no vienen, se omite por completo.

Después, cada partido se reprograma individualmente con `POST /match-update/{match_id}` — ese endpoint ya acepta `playing_schedule_id` y `field_number` de forma opcional, eso no cambia.

---

## Checklist

- [ ] `playing_schedule_ids`: de `required` a `sometimes` en `match-fixture-preview`
- [ ] `playing_schedule_ids`: de `required` a `sometimes` en `match-fixture-generate`
- [ ] `field_numbers`: de `required` a `sometimes` en `match-fixture-preview`
- [ ] `field_numbers`: de `required` a `sometimes` en `match-fixture-generate`
- [ ] La generación crea los partidos con `playing_schedule_id: null` y `field_number: null` cuando esas claves no vienen en la petición
- [ ] La validación de capacidad (horarios × canchas suficientes para los partidos por fecha) se salta cuando esas claves no vienen
