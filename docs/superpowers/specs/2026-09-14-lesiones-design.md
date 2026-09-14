# Sistema de lesiones — `lesiones/` — diseño

## Contexto

Existía un sistema de lesiones anterior (`htdocs/lesiones_superliga/`), borrado
del disco de trabajo pero presente en el historial de git (commit `a36c83c` y
anteriores). Usaba una rueda SVG tipo tragaperras, probabilidades distintas a
las pedidas ahora (15/85 en vez de 20/80), y un estilo visual propio (Rajdhani,
paleta roja) que no sigue el Design System v3 del resto del sitio.

Se reconstruye como `htdocs/lesiones/`, subproyecto hermano de `dashboard/` y
`supertecnicas/` (mismo precedente estructural), reutilizando la lógica de
datos ya probada del sistema anterior (bloqueo semanal por equipo, historial y
activas por equipo) pero con probabilidades nuevas, animación estilo apertura
de cajas de CS2 en vez de rueda, y el Design System v3 (`_fuente/styles.css`).

`config/admin_auth.php` ya define `requerirAdminBasicAuth()` con las claves
`admin_lesiones_user`/`admin_lesiones_pass_hash`, ya presentes en
`config/secrets.example.php`. No requiere ningún cambio de configuración.

## Alcance y no-alcance

- **Dentro:** todo `lesiones/` (nuevo). Lectura de `datos_oficiales.json`
  (equipos, jugadores, partidos_liga, partidos_ascenso, partidos_copa).
- **Fuera:** `dashboard/`, `_fuente/`, `api/`, `admin/`, `cron/`,
  `supertecnicas/`, cualquier `.html` de la web pública, y escritura en
  `datos_oficiales.json`. No se modifica nada de eso.

## 1. Estructura de ficheros

```
lesiones/
├── index.php           vista pública: activas, historial, ranking
├── admin.php            ruleta semanal por equipo, protegido
├── lib.php              JSON atómico (flock+rename), utilidades pl-style (prefijo `le`)
├── dominio.php           reglas puras: probabilidades, selección, acumulación (sin I/O)
├── almacen.php           estado_equipos.json, lesiones.json, sync de recuperación
├── css/lesiones.css      solo lo que falte sobre _fuente/styles.css
├── js/
│   ├── ruleta.js          ruleta principal (20/80) + secundaria (tabla de 7)
│   └── apertura.js        carrusel estilo CS2, secuencial por jugador
├── data/                  estado_equipos.json, lesiones.json (gitignored)
└── tests/                 scripts PHP directos (sin framework), como dashboard/tests
```

Cada pantalla enlaza `../_fuente/styles.css` y luego `css/lesiones.css`, igual
que `dashboard/` enlaza `_fuente/styles.css` + `dashboard/css/dashboard.css`.
JS vanilla, sin dependencias nuevas — la animación CS2 se hace con
`transform`/`transition` CSS puro, no con librerías.

Prefijo de función: `le` (`leCargarEquipos`, `leTirarPrincipal`,
`leSeleccionarJugadores`), paralelo al `pl` de `dashboard/` y al `st` de
`supertecnicas/`.

## 2. Modelo de datos

### `data/estado_equipos.json`
```json
{
  "<equipo_id>": {
    "ultima_semana_tirada": "2026-W38",
    "partidos_procesados": ["liga_123", "copa_45", "ascenso_9"]
  }
}
```
`partidos_procesados` guarda claves únicas `"<competicion>_<indice_o_id>"` de
los partidos ya usados para descontar recuperación — idempotencia: un mismo
partido FINALIZADO nunca descuenta dos veces aunque la sincronización se
ejecute en cada carga de página.

### `data/lesiones.json`
```json
[{
  "id": "uuid",
  "equipo_id": "...",
  "jugador_id": "...",
  "jugador_nombre": "...",
  "dorsal": "...",
  "foto": "...",
  "semana_inicio": "2026-W38",
  "fecha_inicio": "2026-09-14",
  "partidos_totales": 2,
  "partidos_restantes": 2,
  "toda_temporada": false,
  "estado": "activa"
}]
```

Los equipos con `archivado:true` en `datos_oficiales.json` se excluyen de
todo: no aparecen en la ruleta, ni en activas, ni en historial, ni en ranking
(mismo criterio que el sistema anterior, mismo criterio que el resto del
dashboard de gestión).

## 3. Reglas de negocio (`dominio.php`, puro, sin I/O)

**Ruleta principal:** 20% evento inesperado, 80% no ocurre nada.

**Ruleta secundaria** (solo si hay evento):

| Resultado | % |
|---|---|
| 1 jugador — 1 partido | 38 |
| 1 jugador — 2 partidos | 22 |
| 2 jugadores — 1 partido | 18 |
| 1 jugador — 3 partidos | 11 |
| 2 jugadores — 2 partidos | 7 |
| 2 jugadores — 3 partidos | 3,9 |
| Toda la temporada | 0,1 |

**Selección de jugadores:** aleatoria uniforme sobre `jugadores[]` del equipo
(titulares y suplentes indistintamente). Se permite seleccionar a un jugador
que ya tenga una lesión activa.

**Acumulación:** una sola lesión activa por jugador.
- Si el jugador seleccionado no tiene lesión activa → se crea una nueva.
- Si ya tiene una lesión activa y ninguna de las dos (la existente ni la
  nueva) es "toda la temporada" → se **suman** `partidos_restantes` +
  `partidos_totales` del nuevo evento sobre la entrada existente.
- Si cualquiera de las dos es "toda la temporada" → la entrada queda marcada
  `toda_temporada:true` (domina; no se sigue contando en partidos).

**Recuperación automática (`almacen.php`, se ejecuta en cada carga de
`index.php`/`admin.php`, no hay cron):**
1. Lee `partidos_liga`, `partidos_ascenso` y `partidos_copa` de
   `datos_oficiales.json`.
2. Para cada equipo, encuentra sus partidos `estado:"FINALIZADO"` cuya clave
   no esté ya en `partidos_procesados`.
3. Por cada partido nuevo, descuenta 1 a `partidos_restantes` de cada lesión
   `activa` de ese equipo que no sea `toda_temporada`. Al llegar a 0 →
   `estado:"recuperada"`.
4. Marca el partido como procesado (aunque el equipo no tuviera lesiones
   activas en ese momento, para no reprocesarlo si luego sí las tiene).

Las lesiones `toda_temporada` solo se cierran manualmente (acción de admin) o
al archivar la temporada — no entran en el descuento automático.

**Bloqueo semanal:** un equipo solo puede tirarse una vez por semana ISO
(`getSemanaISO()`, formato `o-\WW` como el sistema anterior),
independientemente del resultado (evento o no evento).

## 4. Vista pública (`index.php`, sin login)

Tres bloques, todos visibles para cualquier visitante:

1. **Activas por equipo** — selector de equipo/división, tarjeta por jugador
   lesionado (foto, dorsal, nombre) con partidos restantes o badge "Fuera
   toda la temporada" si aplica. Reutiliza `.card`/`.badge`/`.chip`.
2. **Historial de la temporada por equipo** — tabla (fecha, jugador, duración,
   estado activa/recuperada), cifras en `JetBrains Mono`.
3. **Ranking global de la liga** — equipo con más partidos-jugador perdidos
   por lesión esta temporada, total de lesiones de la temporada, jugador con
   más lesiones acumuladas.

Filtro por división (Superliga/Ascenso) y buscador de equipo/jugador.

## 5. Admin (`admin.php`, protegido con `requerirAdminBasicAuth()`)

- Listado de equipos con estado "pendiente esta semana" / "ya tirado esta
  semana esta semana" según `ultima_semana_tirada`.
- Modal de confirmación explícita antes de tirar (acción irreversible sobre
  datos reales), mismo patrón que el resto de acciones administrativas del
  proyecto.
- **Ruleta principal** animada (20/80). Si no hay evento: mensaje "Sin
  novedad", se marca el equipo procesado, fin.
- Si hay evento: **ruleta secundaria** animada sobre la tabla de 7
  resultados.
- **Apertura estilo CS2:** por cada jugador lesionado, un carrusel horizontal
  con las fotos de toda la plantilla se desliza y frena (CSS
  `transform`/`transition`, sin librerías) hasta detenerse en el jugador
  seleccionado. Halo de color según gravedad: 1 partido = ámbar tenue, 2-3
  = `--accent`, toda la temporada = `--c-copa`. Si son 2 jugadores, el
  carrusel se repite una segunda vez.
- Botón "Saltar animación": resuelve al estado final ya guardado, sin dejar
  timers/listeners colgados si se pulsa varias veces seguidas.
- Respeta `prefers-reduced-motion`: sin carrusel, va directo al resultado
  final con el halo estático.

## 6. Testing

Scripts PHP directos (`lesiones/tests/test_*.php`, sin framework), cubriendo:
- Probabilidades: distribución de la ruleta secundaria sobre N tiradas se
  aproxima a la tabla (test estadístico con tolerancia, no exacto).
- Acumulación: segunda lesión sobre jugador ya lesionado suma partidos;
  colisión con `toda_temporada` domina correctamente.
- Idempotencia de recuperación: procesar el mismo partido dos veces no
  descuenta dos veces.
- Bloqueo semanal: segunda tirada del mismo equipo en la misma semana ISO se
  rechaza.
- Equipos archivados excluidos de ruleta, activas, historial y ranking.

## Decisiones cerradas con el usuario (no reabrir sin motivo)

- Ruleta principal 20/80 (no 30/70): con 3 partidos por semana, un 30% de
  frecuencia generaba solapes de recuperación poco realistas.
- Solo el super-admin del sitio tira la ruleta (no los presidentes de
  equipo).
- Recuperación en partidos jugados (no en días), sincronizada automáticamente
  contra liga + ascenso + copa.
- Se permite relesionar a un jugador ya lesionado; se acumulan los partidos
  restantes en una sola entrada activa por jugador.
- Carrusel CS2 secuencial (una apertura por jugador lesionado, no un único
  carrusel con varias paradas).
