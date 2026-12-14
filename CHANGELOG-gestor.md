# Changelog del gestor

## 2026-09-28 — Fútbol Frontier: la preliminar es un único partido

La preliminar pasa de 6 equipos (3 partidos) a **2 equipos (1 partido)**:
con 21 clubes activos, 19 entran directos y el ganador ocupa la única plaza
«Ganador preliminar 1»; siguen siendo 4 grupos de 5. El sorteo genera 48
partidos (antes 50): preliminar en el índice 0, grupos 1-40, cuartos 41-44,
semis 45-46 y final 47. El número vive en `PRELIM_FF` de `gestor/js/core.js`
(con 6 volvería el formato anterior) y lo leen Sorteos y el reparto de grupos
de Copa. `formatoDefecto()` pasa a `equipos:21, preliminar:2`; los archivos
que ya traen `config.formatos.COPA` no se tocan. La web pública no necesitaba
cambios de lógica (resuelve cualquier número de plazas); solo se actualizó el
texto de la FAQ en los 10 idiomas (`_fuente/app.js`, `_fuente/faq-dict.js`).

## 2026-09-16 — Penalización de puntos y desempate por partidos jugados

**Penalización.** Campo nuevo opcional `equipos[].penalizacion` (entero ≥ 0,
puntos quitados por sanción), editable en la ficha del club → Clasificación.
`pts` sigue siendo lo que lee la web y **ya va descontado**: al cambiar la
penalización el gestor ajusta `pts` por la diferencia, y `tablaCalculada()`
parte de `-penalizacion`, así que no aparece como desajuste. Lo mismo hacen
`recalcularClasificacionDivision()` de `api/discord_update.php` (o el bot
borraría la sanción al recalcular), la gráfica de evolución y la tendencia
▲/▼ de `app.js`. Cerrar temporada elimina el campo: la sanción no se arrastra.
Sin el campo, todo se comporta como antes.

En la tabla pública, junto a los puntos de un equipo sancionado, aparece
`−N` (en naranja, con el número en texto y el motivo en el `title`, traducido
con la clave `clas.sancion` de `dict.js`). Mismo marcado en `sancionMarca()`
de `app.js` y `sf_sancionMarca()` de `cron/render.php`.

**Desempate.** A igualdad de puntos manda ahora tener **menos partidos
jugados**, antes que la diferencia de goles (antes era el 8.º criterio, justo
antes del alfabético). Quien ha jugado más ha tenido más ocasiones de marcar.
Cambiado idéntico en `orderStandings()` de `_fuente/app.js` y `gestor/js/core.js`
y en `sf_orderStandings()` de `cron/render.php`.

## 2026-09-14 (2) — Resultados abre en la primera jornada sin jugar

**Antes**, `initJornadas()` (`_fuente/app.js`) y su equivalente PHP
(`cron/render.php`, `sf_renderMatchesLastJornada()`) siempre abrían
Resultados en la **última** jornada que hubiera en el calendario, jugada o
no. **Ahora** abren en la **primera jornada con algún partido pendiente**:
empieza en la 1 y, en cuanto se completa (todos sus partidos
`FINALIZADO`), Resultados salta solo a la 2, y así sucesivamente. Si ya
está todo jugado (o no queda ninguna pendiente), se queda en la última,
que es el comportamiento de siempre. Aplica a Superliga y Ascenso, y por
construcción también a las eliminatorias de liga (Play-off/Play-in), que
comparten el mismo campo `jornada` como hueco técnico de continuación. La
navegación manual (flechas ‹ ›) no cambia: solo se toca el punto de
partida.

De paso, `sf_renderMatchesLastJornada()` tenía un aviso de PHP
(`Undefined array key "fase"`) en todo partido de jornada regular, porque
`$p['fase']` se leía sin `?? ''`. Con `display_errors` activo esto se
cuela dentro del HTML que la función escribe a fichero; se corrige a
`!empty($p['fase'])`.

Tests nuevos: `_fuente/test-jornada-defecto.js` (jsdom, contra el
`shell.html`/`app.js` reales) y `cron/test_jornada_defecto.php` — 4
casos cada uno (jornada 1 sin jugar, completada, a medias, todo jugado).

## 2026-09-14 — Temporada 4: Fútbol Frontier, Torneo Frontier y play-offs nuevos

Formato de la Temporada 4, ajustado a los equipos activos del archivo
(10 en Superliga y 13 en Ascenso, 23 en total).

**Superliga.** Play Off 1.º-3.º, Play In 4.º-5.º (desaparece el partido por
el Play In), semifinales 1.º-ganador del Play In y 2.º-3.º, y final. Del 6.º
al 10.º juegan el Torneo Frontier. Descienden 2. En la tabla manda el color de
descenso sobre el de Torneo: con 10 equipos el 9.º y el 10.º están en las dos.

**Ascenso.** Sube directo el 1.º. Play-off 2.º-5.º y 3.º-4.º, final, y el
ganador sube. La web pinta ahora el cuadro de play-off también en Ascenso.

**Fútbol Frontier** (antes «Copa Fútbol Frontier»). `partidos_copa` usa las
fases PRELIMINAR, FASE DE GRUPOS, CUARTOS DE FINAL, SEMIFINALES y FINAL. Los 50
partidos se generan de una vez desde Sorteos y en un orden fijo, porque
`origen_*` apunta por índice. El único sorteo es la preliminar; los grupos se
hacen **a mano** en Copa (se quita el botón «Repartir», decisión de la liga),
con tres plazas «Ganador preliminar N» que se arrastran como un club más. El
orden dentro del grupo es su número del 1 al 5 y fija el calendario de 5
jornadas (`jornada` 1-5 en los partidos de grupo). Campo nuevo
`origen_grupo_local`/`origen_grupo_visitante` ("1A", "2C") para los cuartos
fijos. Desempate de grupo: puntos, diferencia, goles a favor y nombre, el mismo
en `app.js`, `cron/render.php`, `core.js` y el endpoint del bot.

**Torneo Frontier.** Clave nueva `partidos_torneo`, aditiva: la web, el
renderizador PHP y el endpoint la tratan como vacía si no existe. Cuartos por
sorteo entre 8.º, 9.º y 10.º de Primera y 1.º de Segunda; el 6.º y el 7.º
esperan en semifinales, y su rival sale de un segundo sorteo («Sortear
semifinales» en Sorteos, una vez jugados los cuartos). Tiene su sección en la
web, en Resultados, en Goleadores, en el palmarés (`badge-torneo`,
`trofeos.TORNEO`) y su pestaña en el gestor.

**Los cruces encadenados llevan escrito su equipo.** Esto matiza una decisión
anterior: `resolveSide()` sigue sin escribir y sigue siendo la verdad, pero
`materializarCruces()` escribe en `local`/`visitante` el equipo en cuanto se
decide, y lo borra si deja de estarlo (un resultado corregido). Motivo: el bot
de Discord, que no se puede modificar, localiza los partidos por nombre, y un
semifinalista que solo existe como «ganador del #45» era un partido imposible
de reportar. Lo hacen igual el gestor (en cada cambio y al guardar) y
`api/discord_update.php` (antes de buscar y después de guardar). Los play-offs
de Superliga y Ascenso también se encadenan ya con `origen_*`.

**Bot (`api/discord_update.php`).**
- Además de SUPERLIGA/ASCENSO/COPA reconoce TORNEO, «Fútbol Frontier»,
  Primera y Segunda.
- Si el partido no casa por jornada, fase o grupo, acepta el único partido
  pendiente entre esos dos equipos: primero en la competición indicada y
  después en todas. Así funcionan las fases nuevas y los partidos del Torneo
  reportados como COPA. Con más de un candidato responde 404 en vez de adivinar.
- Las eliminatorias de liga ya no suman puntos a la clasificación; antes sí
  contaban.
- Los goles del Torneo cuentan en las estadísticas de jugador.
- `normalizarTexto()` quita las marcas que deja `iconv` ("'a") y recorta los
  espacios: con el iconv de XAMPP, «Águila» no casaba con «Aguila».
- Penaltis: el bot no los envía. Un empate en eliminatoria se queda sin
  ganador hasta anotar la tanda en el gestor; el siguiente reporte (o guardado)
  ya escribe el cruce siguiente.

**Sin tocar por los permisos del repo.**
- `_fuente/styles.css`: el CSS nuevo (color del Torneo y logos de competición)
  va en un `<style>` de `_fuente/shell.html`.
- `datos_oficiales.json`: su `config.formatos` sigue con el formato viejo, y el
  gestor avisa en Datos y en Configuración hasta que se cambie ahí.

**Logos.** Las secciones de Fútbol Frontier y Torneo Frontier van sin logo.
`assets/ff-icono.png`, que la web no usa, se sustituye por el icono nuevo y
se añade `assets/tf-icono.png`.

**Ajustes tras la primera revisión.**
- El Torneo Frontier no se marca en la clasificación ni en su leyenda.
- El Play-off de ascenso lleva un azul más claro (`.z-pa`, `#9DBDFF`) que el
  del ascenso directo.
- Grafía única en toda la web y el gestor: «Play-off» y «Play-in».
- El Torneo sí tiene pestaña en la barra superior.
- **Web cortada por la derecha en móviles estrechos (arreglo de un fallo que
  ya existía).** Por debajo de ~370px la página era más ancha que la pantalla:
  `.matches` pedía `minmax(330px,1fr)` y `.foot-grid` dos columnas `1fr` que no
  encogen por debajo de su contenido. `body{overflow-x:clip}` lo tapaba en
  Chrome, pero en navegadores sin `clip` (Safari de iOS anterior a la 16) la web
  se desplazaba de lado. Se corrige en el `<style>` de `shell.html` con
  `minmax(min(330px,100%),1fr)` y `repeat(2,minmax(0,1fr))`.
- **Portada: 4 competiciones.** Contador del hero, ficha de la Temporada 4,
  descripciones del JSON-LD y `faq.a1`/`a2`/`a5` de `i18n.js` en los 10
  idiomas. Las temporadas 2 y 3 siguen en 3: eran tres entonces.
- **Traducciones de lo nuevo.** Los nombres de Fútbol Frontier y Torneo
  Frontier en avisos y FAQ usan en cada idioma el mismo nombre que el título
  de su sección (antes: título «Frontier Tournament» y aviso «Torneo
  Frontier»). Claves nuevas `fase.grupos` (salía «FASE DE GRUPOS» sin
  traducir), `br.grupo1`/`br.grupo2` (las plazas pendientes salían «2.º Group
  C» con el ordinal español).
- **Rendimiento.**
  - La nav fija y la barra de pestañas pierden el `backdrop-filter:blur`, que
    se recalculaba en cada fotograma de scroll; sobre fondo negro, un negro
    casi opaco se ve igual.
  - `renderAll()` pinta por grupos en tareas separadas en vez de todo
    seguido, para no bloquear el hilo varios cientos de milisegundos justo
    cuando arrancan las animaciones de entrada. `prerender.js` espera a
    `window.__renderListo` en vez de a dos vueltas de `setTimeout`.
- **FAQ: pregunta larga del formato traducida.** «¿Cómo funciona el formato
  completo…?» no tenía clave en `faq-dict.js` y en los otros 9 idiomas la
  pasaba el traductor automático («Frontier Super League»). Ahora son
  `faq.q3.9`/`faq.a3.9`, escritas a mano con el formato de la Temporada 4.

**Pendiente, ajeno a este cambio.** `gestor/test-core.js` apunta a
`Gestor/datos_oficiales.json` (una carpeta por encima de `htdocs/`) y, aun
copiado a su sitio, falla en «esperaba decenas de partidos con textos
derivados» porque la Temporada 4 todavía no tiene partidos.

## 2026-09-13 — Escudos de Fandom sin proxy

**Los escudos de `static.wikia.nocookie.net` se cargan directos.** Fandom
empezó a devolver 403 al proxy `images.weserv.nl`, así que cualquier escudo
nuevo de la wiki (Shuriken, Northbright) salía roto; los antiguos solo
funcionaban porque weserv los tenía en caché. Se añade el host al `img-src`
del CSP en `.htaccess`, a `CSP_IMG_PERMITIDOS` en `_fuente/app.js` y a
`SF_CSP_IMG_PERMITIDOS` en `cron/render.php`. Fandom responde con
`Access-Control-Allow-Origin`, así que las tarjetas compartibles (canvas)
también pintan el escudo con la carga directa de `loadImg()`.

## 2026-09-09 — Palmarés inclinado, antigüedad real por temporadas, dos moderadores y peso de la página

**Fotos de trofeo inclinadas 35°.** Las fotos que se suben desde la sección
Palmarés del gestor se muestran giradas 35° a la derecha en los mosaicos de
la tira de honores (`.honour-tile img`), que es lo que se ve en el detalle de
presidente y en "Ver palmarés del club" de la ficha de equipo. La lista de
"ver campeones" (`.champ-trophy-foto`) se deja **sin inclinar**, a propósito.
La rotación va acompañada de `scale(1.6)` porque un rectángulo girado 35° no
cubre el mismo hueco: sin ella, con `object-fit:cover`, el mosaico enseñaba
el fondo por las esquinas. Los dos valores son variables CSS
(`--tilt`/`--tilt-fill`) en `.honour-tile`.

**Antigüedad de un jugador en un club: se cuenta por temporadas archivadas,
no por las etiquetas del historial.** Las 423 estancias de `historial[]` de
`datos_oficiales.json` traen etiquetas corridas de una importación antigua:
todas dicen "Temporada 1" o "2", ninguna dice 3, aunque `historial_temporadas`
ya tiene archivadas la Temporada 2 y la Temporada 3. Con eso, Raleigh
Greenstreet salía como "Temporada 1" y "1 temporada" en Zanark Domain cuando
lleva ahí la 2 y la 3.

Decisión: **la fuente de verdad de la antigüedad son los snapshots de
`historial_temporadas`**, que sí son copias de la plantilla real de cada
temporada cerrada. `temporadasEnClub(nombre, equipo_id)` en `_fuente/app.js`
cuenta en cuántos snapshots aparece ese jugador en ese club, y de ahí salen
tanto el rango ("Temporada 2 - 3") como el contador de temporadas. **La
temporada en curso no cuenta hasta que se cierre y se archive**, tal y como
lo cuenta la liga: un fichaje de esta temporada sale con 0.

- Cobertura sobre el archivo actual: 399 de 423 estancias resuelven por
  snapshot. Las 24 restantes son estancias **cerradas** de clubes que ya no
  existen; para esas se sigue usando la etiqueta del JSON como respaldo.
- **No se ha reescrito `datos_oficiales.json`.** Las etiquetas corridas se
  quedan como están y la web las ignora. Corregirlas en el archivo sería otro
  trabajo, con riesgo sobre 423 registros y sin ganancia visible.
- Limitación conocida: si un jugador se fuera y volviera al mismo club, sus
  dos estancias comparten `equipo_id` y saldrían con el mismo recuento. Hoy
  no le pasa a ningún jugador del archivo.
- Comprobación en `_fuente/test-palmares.js` (2 asserts nuevos).

**Dos moderadores nuevos en la sección Staff:** Lulu (Instituto Zeus) y Jade
Beor (Oscuridad Ancestral), con `assets/lulu.webp` y `assets/jade.webp`. Los
dos clubes **sí existen** ya en `datos_oficiales.json`, así que
`renderStaffClubs()` les inyecta el escudo real sin tocar nada más. El texto
de entrada de la sección (`staff.lede` en `dict.js`, los 10 idiomas) pasa de
"Seis personas / Dos siguen compitiendo" a "Ocho personas / Cuatro siguen
compitiendo" — cuatro porque son los cuatro que tienen club puesto en su
tarjeta (D4rkRepulser, Totti Alcresise, Lulu y Jade Beor).

**Rendimiento.** La primera carga bajaba ~21 MB. Ahora baja ~3,5 MB (de los
cuales 2,5 MB son `datos_oficiales.json`, que gzip deja en ~235 KB en el
servidor real).

- Las 9 fotos de la web (staff, leyendas, hero) eran PNG sin redimensionar:
  `franshu.png` pesaba 5 MB a 3120×3120 px para un hueco de 340 px. Se han
  reencodado a WebP a 800 px (1600 px el hero) con ffmpeg: 20 MB → 640 KB.
  Los PNG originales **se conservan en `assets/`**, simplemente ya no se
  referencian.
- Las fotos de staff y leyendas llevan `loading="lazy"` + `decoding="async"`:
  están muy por debajo del pliegue y hasta ahora se bajaban antes de que
  nadie llegara a verlas.
- La música ambiente (`assets/web*.mp3`, 2,5 MB) se bajaba entera en **cada**
  carga, incluso con el sonido silenciado: se asignaba `audio.src` y se
  llamaba a `play()` al arrancar, y eso dispara la descarga aunque el
  navegador bloquee la reproducción automática (que la bloquea siempre sin un
  gesto previo). Ahora la pista se elige y se asigna dentro de `sonar()`, y al
  cargar solo se arma el listener del primer gesto — que es el camino por el
  que ya sonaba de hecho. Comportamiento visible: idéntico.
- **No hecho a propósito:** minificar `datos_oficiales.json` al guardar desde
  el gestor. Pasaría de 2,5 MB a 1,1 MB en disco, pero con gzip la diferencia
  real por cable es de 235 KB a 208 KB, y el archivo dejaría de poder leerse
  y editarse a mano. No compensa.
- **Fuentes CJK bajo demanda.** El `<link>` de Google Fonts pedía Noto Sans
  JP y KR a todos los visitantes: entre las dos declaran cientos de
  subconjuntos unicode y engordaban esa hoja hasta **641 KB**, también para
  quien lee en español. Ahora el `<link>` base sólo pide Inter, Teko,
  Fraunces y JetBrains Mono (**30 KB**), y `sfFuentesCJK()` en `i18n.js`
  inserta la hoja de Noto sólo al aplicar japonés o coreano. Como el
  pre-renderizado de `build.js` ejecuta esa misma función, `ja.html` y
  `ko.html` salen del build con su `<link>` ya en el HTML servido: no hay
  vuelta de red extra por depender de JS. Medido: español 641 → 30 KB,
  japonés 641 → 364 KB.

  **Hallazgo al hacerlo:** Noto Sans JP/KR **no está en ninguna
  `font-family`** del sitio — ni ahora ni antes. Se pedía la hoja pero el
  texto japonés y coreano siempre ha caído al tipo del sistema, así que
  ningún fichero `.woff2` de Noto se ha descargado nunca (verificado: 0
  ficheros de `fonts.gstatic.com/s/notosansjp` en una carga limpia de
  `ja.html`). Consecuencia: hoy esos 334 KB de CSS que bajan ja/ko son peso
  muerto. Se ha dejado el mecanismo montado en vez de borrar las familias
  porque estaban puestas a propósito y lo que falta es un solo paso.
  Quedan dos salidas, ambas de una línea, a elegir por Alejandro:
  1. **Activarlas de verdad:** añadir `'Noto Sans JP','Noto Sans KR'` detrás
     de `'Inter'` en `--f-sans` (`styles.css`). Japonés y coreano pasan a
     renderizar con Noto, a cambio de ~700 KB de subconjuntos woff2 en esos
     dos idiomas.
  2. **Quitarlas del todo:** borrar `SF_CJK`/`sfFuentesCJK()`. Nadie se baja
     nada y no cambia ni un píxel, porque hoy no se usan.

Tras estos cambios se reconstruyeron `index.html` y los 9 `*.html` de idioma
con `node _fuente/build.js`.

## 2026-09-09 — Arranque de la Temporada 4

La Temporada 3 ya estaba completa (71 partidos de Liga, 45 de Ascenso, 37 de
Copa, todos `FINALIZADO`) y archivada en `historial_temporadas[1]` (commit
`6f464ba`). Se hizo el flip real a Temporada 4 en `datos_oficiales.json`:

- `config.temporada`: `"3"` → `"4"`.
- `config.jornada_actual`: `"11"` (desincronizado, quedó atrás) → `"1"`.
- `config.grupos_copa` y `clasificacion_copa`: vaciados a `{}` — eran el
  sorteo/clasificación de la Copa de T3, no aplican a una Copa de T4 sin
  sortear todavía.
- `partidos_liga`, `partidos_ascenso`, `partidos_copa`: vaciados a `[]`. El
  detalle partido a partido de T3 sigue disponible en
  `historial_temporadas[1]`.
- Equipos **activos** (`archivado` distinto de `true`): `pj/g/e/p/gf/gc/pts`
  reseteados a 0. Los equipos archivados no se tocaron.
- Jugadores de equipos activos: `goles/asistencias/amarillas/rojas`
  reseteados a 0 tras acumular su valor de T3 en `*_totales` y, si existe una
  estancia abierta (`historial[].abierto===true`) en su club actual, también
  ahí. Patrón verificado contra jugadores que no cambiaron de club entre T2 y
  T3 (p. ej. Joaquine Downtown, Soji Okita) para replicarlo exactamente.

**Decisiones explícitas de Alejandro, no tocadas:**
- `division` de los equipos: no se recalculan ascensos/descensos
  automáticamente; los aplicará él a mano porque algunos equipos van a salir
  de la liga.
- Equipos nuevos y bajas de equipos: los añadirá/archivará él manualmente.

**Gap de datos preexistente, no corregido (fuera de alcance de este
cambio):** 227 jugadores de equipos activos no tienen `historial[]` en
absoluto (esquema legacy, nunca migrado) y otros 106 tienen `historial[]`
pero ninguna estancia abierta que coincida con su club actual (probablemente
traspasos que nunca abrieron una estancia nueva). En ambos casos solo se
resetearon sus estadísticas de temporada; no se les inventó estructura de
historial nueva.

**Bug de la web pública corregido de paso (necesario para que "Temporada 4"
se viera en algún sitio):** `renderAntiguedad()` — la función que pinta
"Temporada N · En juego" en el hero — nunca estaba en la lista de
`renderAll()` en `_fuente/app.js`, así que solo se ejecutaba una vez al
cargar la página, antes de que llegaran los datos reales por `fetch`. Se
quedaba pintado con el valor por defecto (`||3`) para siempre, tanto en el
navegador real como en el pre-renderizado de build (`_fuente/prerender.js`
ejecuta literalmente `app.js`). Se añadió `pasoRender(renderAntiguedad)` a
`renderAll()` y se actualizaron los defaults `||3`→`||4`. Se aprovechó para
cambiar el estado de la tarjeta "T.4" de la timeline de Historia, de "En
preparación" a "En juego" (clave `historia.t4.tag`/`historia.t4.f3` en
`dict.js`, en los 10 idiomas).

Tras estos cambios se reconstruyeron `index.html` y los 9 `*.html` de idioma
con `node _fuente/build.js`.

---

## Nombre de club en inglés (expansión internacional)

**Esquema (aditivo, retrocompatible):** `equipos[]` acepta dos claves nuevas,
`nombre_en` y `abreviatura_en`. Ambas opcionales; un club sin ellas se comporta
exactamente igual que antes.

**Por qué no se toca `nombre`:** los partidos (`local`/`visitante`), el
`historial[]` de cada jugador, `team()` y la resolución de goleadores
referencian al club por su nombre **español**, que sigue siendo la clave real
del dato. `nombre_en` es solo una etiqueta de presentación.

**Dónde se decide el idioma:** en `SFX()` (`_fuente/i18n.js`), que ya envolvía
todos los puntos de render de nombres propios vía `X()` en `app.js`. Se añadió
`sfEquipoIntl(nombre)`, que devuelve `{nombre, abreviatura}` del club según el
idioma activo. Al interceptar ahí, ni un solo punto de render de `app.js` ha
tenido que cambiar: clasificación, resultados, cuadro de Copa, play-off, fichas
de club y jugador, goleadores, buscador e imágenes para redes usan la versión
correcta solos.

**Regla:** español → `nombre`; los otros nueve idiomas → `nombre_en` si está
relleno, y si no, `nombre`. En búlgaro y serbio la transliteración a cirílico
se aplica **sobre el nombre inglés**, no sobre el español.

**Abreviaturas:** `abbr3()` (`_fuente/app.js`) usa `abreviatura_en` fuera del
español; si está vacía cae a `abreviatura`, y si tampoco hay, la deduce del
nombre inglés. Se mantiene sin transliterar, como hasta ahora.

**Traducción automática:** `sfNameSet()` registra también `nombre_en` y
`abreviatura_en` como nombres propios, para que el recorrido de traducción no
mande el nombre inglés a Google Translate (mismo bug que en su día convirtió
"Ројал Академи" en "Краљевска академија").

**Gestor:** dos campos nuevos en la ficha del club (`vista-equipos.js`),
"Nombre en inglés" y "Abreviatura en inglés", con el valor español como
placeholder para dejar claro qué se ve si se quedan vacíos. Usan el manejador
`equipos:campo` de siempre, así que no propagan renombrados (no deben: solo el
nombre español lo hace).

**Comprobación:** `node _fuente/test-intl-equipos.js` — carga los datos reales
en jsdom, traduce dos clubes en memoria y verifica las siete reglas (español
intacto, inglés, resto de idiomas, caídas de abreviatura y de nombre,
transliteración serbia desde el inglés, y texto que no es un club sin tocar).

**Fuera de alcance, no hecho:** `ciudad`, `estadio`, `entrenador` y `gerente`
siguen siendo únicos; solo se pidió el nombre del club.

---

## Clubes traducidos también fuera del JSON, y orden alfabético por idioma

**Bug corregido de lo anterior (importante):** la caché del mapa de clubes de
`sfEquipoIntl()` se invalidaba comparando la identidad de `window.bd`. Pero
`app.js` hace `bd = Object.assign(bd, d)`: el objeto es siempre el mismo y solo
cambia por dentro. El mapa se construía con los cero equipos del marcador de
posición inicial y no se reconstruía nunca, así que el nombre inglés no salía
en ningún sitio. Ahora se invalida por número de clubes, igual que ya hacía
`sfNameSet()`.

**Orden alfabético por idioma.** `cmpClub()` en `_fuente/app.js` compara por el
nombre que se está viendo (`X()`) y con las reglas del idioma activo
(`sfGetLang()`, exportado desde `i18n.js` para esto). Se usa en los dos únicos
sitios donde el nombre del club decide el orden: el desempate final de
`orderStandings()` y la rejilla de Equipos. La fórmula de clasificación no se
toca — el desempate ya era "alfabético"; lo único que cambia es en qué idioma.

**Clubes nombrados desde el marcado estático.** Staff, leyendas y la cronología
citan clubes desde `shell.html`, no desde el JSON, así que no pasaban por `X()`
y el traductor automático los traducía palabra por palabra: "Criaturas de la
Noche" salía como "Creatures of the Night" cuando el club se llama "Children of
the Night".

Se reutiliza la convención que ya existía para el escudo del staff: cualquier
elemento con `data-club="<nombre en español>"` recibe el nombre del idioma
activo. `renderStaffClubs()` pasa de `.staff-club[data-club]` a `[data-club]`,
escribe el último nodo de texto y sigue poniendo el escudo donde hay hueco.
`i18n.js` lo llama al cambiar de idioma.

Marcados: los cuatro clubes del equipo organizador, el club de la leyenda
D4rkRepulser, el Alpino de la cita de Payo, las Criaturas de la Noche de la bio
del fundador y de la nota de la cronología, y el Zanark Domain y el Épsilon de
la Temporada 3 (estos dos ya iban en `<strong>`: solo se les añadió el
atributo). Los que se llaman igual en los dos idiomas —Kirkwood, Ragnah,
Inazuma Kids FC— se dejaron sin marcar: marcarlos no cambiaría nada.

Las dos claves de `dict.js` que llevan el nombre dentro de la frase
(`historia.note`, `leyendas.payo.text`) llevan la marca en los diez idiomas. Al
ir por diccionario nunca pasan por el traductor automático, así que la marca
sobrevive. `.pn` no tiene ningún estilo asociado, así que insertar el `<span>`
en medio de un párrafo no cambia nada visualmente.

**Dato:** Lulu dirige el **Ultra Zeus**, no el "Instituto Zeus" — ese club no
existe en `datos_oficiales.json`, así que su ficha se quedaba sin escudo.

**Comprobación:** `node _fuente/test-intl-marcado.js` — carga la página en
español y en inglés con los datos reales y verifica los siete puntos (Lulu al
Ultra Zeus, español intacto, clubes de moderadores, club de la leyenda, bio del
fundador sin traducción literal, cronología y cita, y el vuelco del orden
alfabético al cambiar de idioma).

**Fuera de alcance:** los nombres de jugadores y de presidentes siguen
ordenándose con las reglas del español; solo se pidió para los equipos.

**Ficha de equipo — presidente y gerente.** En la sección "Dirección" del modal
de club aparecía el presidente donde tocaba el gerente. Ahora Dirección lista
los dos cargos del juego (entrenador y gerente, `e.gerente`) y el presidente
sube a la cabecera, junto a la abreviatura, con el icono `ph-user-circle` y un
`title` traducido (la clave `team.presidente` sigue en uso, no queda huérfana).
Recordatorio del esquema: el presidente vive en el campo `ciudad` — rareza
histórica que `presidenteDe()` ya encapsulaba. Se añadió `team.gerente` al
diccionario de `i18n.js` en los diez idiomas, para que no cayera al traductor
automático mientras sus vecinos van por diccionario.

---

## El traductor automático estaba muerto en producción

**Diagnóstico.** No era que faltaran traducciones: era que `translate_a/single?client=gtx`
dejó de mandar `Access-Control-Allow-Origin` a las peticiones **del navegador**
—desde `curl`, con la misma IP y el mismo `Origin`, sí lo manda—. En la web
real eso eran **194 peticiones fallidas por carga** y todo lo que no estuviera
en el diccionario se quedaba en español: bio del fundador, las cuatro
descripciones de Construyendo historia, las tres reseñas, el rol de
D4rkRepulser y los cuerpos de noticia. Lo que sí tiene traducción curada
(133 de las 139 claves) funcionaba, y por eso parecía un problema de claves
sueltas.

**Segundo fallo, el que lo hacía permanente.** Cuando el lote fallaba, el
respaldo llamaba a `sfATFetch()`, que devuelve el **texto original** al fallar,
y el guardado posterior lo metía en caché como si fuese la traducción. Las 40
entradas de caché en producción eran el original sin traducir. Una vez ahí, la
cadena quedaba congelada en español para siempre aunque el traductor volviera:
había acierto de caché y no se volvía a pedir. Ahora `_sfATRequest()` devuelve
`null` al fallar y el guardado ya ignora los nulos, así que un fallo se
reintenta en la carga siguiente en vez de fosilizarse.

**El arreglo.** `translate_a/t?client=dict-chrome-ex`, que es el **mismo host**
—no hay que tocar la CSP—, responde con CORS y acepta varios `&q=` en una
llamada devolviendo un array con una traducción por entrada. Eso sustituye al
truco de unir por saltos de línea y volver a partir, que era lo que podía
descuadrar un lote entero. Verificado en los diez idiomas. De 194 peticiones
fallidas se pasa a 3 correctas, y la consola queda limpia.

`sl=auto` y no `sl=es`: casi todo el origen es el español del DOM, pero
`sfATApply(forzar)` traduce texto libre de idioma desconocido —el nombre de una
supertécnica lo puede haber escrito un presidente en francés o en japonés— y
con `sl=es` fijo eso volvía sin tocar. La respuesta cambia de forma según `sl`
(`[[texto, idioma]]` con `auto`, `[texto]` con idioma fijo), así que
`_sfATTextos()` acepta las dos.

`SF_CACHE_V` sube a `v3` para tirar la caché envenenada del navegador de todo
el mundo; si no, el arreglo no se notaría en quien ya hubiera visitado la web.

## Términos y privacidad, en los diez idiomas

La página era un HTML suelto sin nada de JavaScript. Ahora carga el motor de
idiomas, que recorre el `<body>` traduciendo cualquier nodo de texto: no le
hacen falta claves `data-i18n` propias. Se traduce sola al idioma que el
visitante eligiera en la portada (va en `localStorage`) o al de `?lang=`, y
lleva su propio selector de idioma en la barra.

- El motor se **inlinea** en el build, no se enlaza con `src`: el despliegue
  sube solo los `.html`, así que un `<script src="_fuente/i18n.js">` serviría
  la copia que hubiera en el hosting, congelada desde la última subida manual.
  Los marcadores `<!-- SF-I18N -->` sobreviven al reemplazo, así que el build
  es idempotente (comprobado: dos builds seguidos dan el mismo tamaño).
- `data-sf-meta="off"` en el `<html>`: `SF_META` es el título y la descripción
  **de la portada**, y aplicarlos aquí dejaba la pestaña con el título
  equivocado. En su lugar se traduce el título y la descripción propios de la
  página, recordando el original para poder volver al español sin recargar.
- `hreflang` para los diez idiomas apuntando a `terminos.html?lang=xx`.

**Anchura.** `.lg-sections` tenía `max-width:78ch`, que dejaba media pantalla
vacía a la derecha en escritorio. Se quita el tope: quien manda es la rejilla
de `.lg-body`, que ya limita el conjunto a 1480px.

**Comprobación:** `node _fuente/test-traductor.js` — carga la página en inglés
saliendo de verdad a la red y verifica que la bio del fundador, la cronología y
las reseñas acaban traducidas, y que la caché no guarda originales sin traducir.
Si no hay conexión, avisa y no falla: prueba el camino del código, no que
Google esté disponible.

## Supertécnicas: no se traducen si ya están en el idioma de la web

El traductor (`sl=auto`) ya devolvía el idioma detectado de cada texto, pero se
ignoraba: una supertécnica escrita en francés con la web en francés pasaba por
una "traducción" fr→fr que cambiaba mayúsculas o reescribía palabras.
`_sfATTextos()` compara ahora el idioma detectado con el de la web y, si
coinciden, devuelve el original intacto; si no, la traducción. Vale para
nombre y descripción de supertécnica y para cualquier otro texto que pase por
el traductor, en los diez idiomas. `SF_CACHE_V` sube a `v4` para tirar las
entradas de caché que guardaban esas reescrituras.

**Comprobación:** `node _fuente/test-idioma-origen.js` (sin red).

**Ampliación — idioma detectado por equipo.** Detectar el idioma de cada
nombre suelto no basta: son demasiado cortos. "Grandius" (Mark Evans) salía
como latín y se "traducía" a "Más grande"; "Mano Celestial", como inglés. Ahora
la ficha de jugador junta todas las técnicas del equipo (las escribe su
presidente) y detecta el idioma una vez (`sfDetectarIdioma()`, en caché). Con
ese origen, `sfATApply(el, texto, true, origen)` no toca el texto si coincide
con el idioma de la web y, si no, traduce con `sl=<origen>` en vez de `sl=auto`.
Si la detección falla, se vuelve a la detección suelta de antes. Comprobado con
los 13 equipos: todos salen `es` salvo Academia IA (`en`), que es correcto.

## Historial de clubes: división real y temporada en curso

- **División.** El campo `division` de cada etapa del historial es la del día
  del fichaje y no se actualiza, así que un jugador que subió con su club
  (Raleigh Greenstreet, Zanark Domain) seguía saliendo en "Ascenso Frontier".
  Ahora la etapa abierta muestra la división actual del club, y la cerrada la
  del último snapshot de `historial_temporadas` en que jugó ahí
  (`divisionEnClub()`). El campo del JSON queda solo como último recurso.
- **Temporada en curso.** La etapa abierta suma la temporada actual
  (`config.temporada`) aunque no haya terminado, siempre que el club ya haya
  jugado algún partido en ella. Greenstreet pasa de "Temporada 2 - 3 · 2" a
  "Temporada 2 - 4 · 3". Una etapa cerrada sigue terminando en la última
  temporada archivada en que jugó: quien se fue este año sin llegar a jugar no
  suma la actual. De las 44 salidas de la Temporada 4, ninguna marcó con su
  ex-club, y no hay alineaciones por jugador (`pj=0` en todo el JSON) para
  afinar más.

## URLs limpias: sin .html ni .php

`.htaccess` redirige con 301 cualquier GET a `x.html`/`x.php` a `x`, y
`index.html`/`index.php` a su carpeta (la portada queda en
`superligafrontier.es/`). `/fr.html` y `/fr` van a `/?lang=fr`, que es la URL
que ya declaran hreflang y sitemap. Por dentro, `/terminos` sirve
`terminos.html` y `/supertecnicas/registro` sirve `registro.php`.

- Las redirecciones miran `THE_REQUEST` para no entrar en bucle con la
  reescritura interna, y solo actúan en GET: un 301 a un POST pierde el
  formulario, así que los `action="guardar.php"` siguen igual.
- Se quedan fuera `api/`, `cron/`, `config/`, `api_*.php`, `test_*.php` y el
  fichero de verificación de Google: los llaman programas que no tienen por
  qué seguir una redirección.
- `Options -MultiViews` para que Apache no negocie `/terminos` por su cuenta.
- Enlaces, canonical, hreflang y sitemap de `terminos` sin `.html`; los de
  `404.html` a `/`.
- Probado con un Apache 2.4 local sobre esta carpeta: 28 casos (portada,
  idiomas, términos, 404, supertécnicas GET/POST, dashboard, gestor, API,
  cron, verificación de Google).

**Ampliación — primera temporada en un club.** El historial de un jugador solo
gana una entrada con un traspaso, así que quien está en su primera temporada
en la liga (118 jugadores al empezar la Temporada 4) lo tenía vacío y la ficha
no enseñaba ningún club. Si el historial no incluye el club actual, la ficha
añade una etapa abierta en él, con el mismo cálculo que las demás: Jude Gordon
(Brain) sale como "Temporada 4 · 1 temporada · Ascenso Frontier". El JSON no
se toca.

## Temporada 5: 13 clubes, dos conferencias

- **T4 cerrada** en `historial_temporadas` con campeones apuntados a mano:
  Superliga y Fútbol Frontier, Instituto Stormridge (2-1 a Zanark Domain);
  Torneo Frontier, Alpino (Colegio Poderosa Fe 1-2). El campeón de Ascenso
  queda "por puntos" (Academia Alia). Copia previa: `_respaldo_datos_T4_antes_de_cerrar.json`.
  Temporada 5, jornada 1, calendario vacío, `config.formatos` con el nuevo formato.
- **Modelo:** una sola división `SUPERLIGA` con `equipo.conferencia` = `A`|`B`.
  Play-off en `partidos_liga` (con `fase`), Torneo en `partidos_torneo`,
  Conference Frontier en `partidos_conference` (clave nueva, opcional).
- **core.js:** bombos (`repartirConferencias`, `repartirGruposFF`), calendarios por
  conferencia (12 y 10 partidos), `generarPlayoffT5`, `generarTorneoT5`,
  `generarConferenceT5`, `generarFutbolFrontierT5` (4-3-3-3). Test: `node gestor/test-t5.js`.
- **Gestor:** campo Conferencia en el club, pestaña Conference, bloque «Temporada 5»
  en Sorteos (elegir 13 → bombos → calendarios → Europa → grupos de Copa).
- **Web:** pestañas Conferencia A/B, sección Conference Frontier, Resultados y
  Goleadores sin Ascenso; `cron/render.php` al día. `app.js` se toca por necesidad.
- **Logos:** nuevos SF/AF/FF/TF en `assets/`. Conference Frontier sin logo (morado provisional).
- Pendiente: lista de los 13 clubes y su reparto; archivar los sobrantes.

## Derbis manuales y trofeos nuevos
- `config.rivalidades` (lista de parejas de nombres): se edita en Sorteos → Derbis. `_fuente/app.js` la usa para la etiqueta «Derbi» (cambio imprescindible: antes la lista estaba fija en el código); si no existe, se mantiene la de siempre.
- Palmarés admite foto de trofeo de Torneo Frontier y Conference Frontier.
- `equipo.estrellas` (1-5, por defecto 3): nivel que solo usan los sorteos; la web no lo pinta.
- `config.rivalidades` admite un tercer elemento con el tipo (`historico`, `local`, `competitivo`); `app.js` solo mira los dos nombres.

- 2026-12-07: `app.js` ya no muestra la etiqueta «Derbi» (las rivalidades solo cuentan en los sorteos). `build.js` añade `?v=huella` a las imágenes de `assets/` para que la caché no sirva las antiguas. `og-preview.png` con el logo nuevo.

## Etapas repetidas en la ficha de jugador (2026-12-14)

`_fuente/app.js`: cuando un jugador vuelve a un club, cada etapa del historial cuenta solo las temporadas de su tramo (antes la vuelta salía como «3 - 5»). Cambio en la web pública justificado: el dato era correcto y el error estaba al pintarlo.
