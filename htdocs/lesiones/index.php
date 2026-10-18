<?php
// lesiones/index.php
// Vista pública, sin login: lesionados activos, historial de la temporada y
// ranking global de la liga. Cualquier visitante puede verla.

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start();
}
require_once __DIR__ . '/almacen.php';

leSincronizarRecuperacion();

// Se lee cada fichero una sola vez por petición y se reparte a las tres
// consultas: sin esto, listar equipos con lesionados releía lesiones.json y
// datos_oficiales.json una vez por equipo mostrado.
$equipos   = leCargarEquiposOficiales();
$lesiones  = leCargarLesiones();
$temporada = leTemporadaActual();
usort($equipos, static fn(array $a, array $b): int => strcmp($a['nombre'], $b['nombre']));

// is_string y no un cast: ?equipo[]=x llega como array y (string) avisaría
// "Array to string conversion" en una página que puede abrir cualquiera.
$equipoSeleccionado = is_string($_GET['equipo'] ?? null) ? $_GET['equipo'] : '';
if ($equipoSeleccionado !== '' && !in_array($equipoSeleccionado, array_column($equipos, 'id'), true)) {
    $equipoSeleccionado = '';
}

// Mismo motivo que $equipoSeleccionado: is_string(), no cast, para que
// ?division[]=x o ?q[]=x no avisen. leFiltrarEquiposVista() ya ignora
// cualquier $division que no sea SUPERLIGA/ASCENSO, así que aquí no hace
// falta validarla contra una lista.
$division = is_string($_GET['division'] ?? null) ? $_GET['division'] : '';
$q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 60) : '';

$ranking = leRankingGlobal($equipos, $lesiones, $temporada);

// En producción config.temporada es solo un número ("4"): sin la palabra
// delante se lee como una cifra suelta, no como el nombre de una temporada.
$temporadaMostrar = $temporada !== '' && ctype_digit($temporada) ? "Temporada $temporada" : $temporada;

$equiposAMostrar = $equipoSeleccionado !== '' ? array_filter($equipos, static fn(array $e): bool => $e['id'] === $equipoSeleccionado) : $equipos;
// Solo la temporada actual: una coincidencia de nombre en una lesión de una
// temporada ya cerrada no debe hacer aparecer un equipo en esta vista.
$lesionesTemporada = array_values(array_filter($lesiones, static fn(array $l): bool => (string) ($l['temporada'] ?? '') === $temporada));
$vista = leFiltrarEquiposVista($equiposAMostrar, $lesionesTemporada, $division, $q);

// La foto y la posición se toman de la plantilla de HOY: la que se guardó en
// la lesión es la del día de la tirada y puede haber cambiado desde entonces.
$jugadoresPorId = [];
foreach ($equipos as $eq) {
    foreach ($eq['jugadores'] as $j) {
        $jugadoresPorId[$j['id']] = $j;
    }
}
$equiposPorId = array_column($equipos, null, 'id');
$equiposPorNombre = array_column($equipos, null, 'nombre');

// Colores del club para el degradado; si faltan, el naranja corporativo.
$estiloClub = static function (array $eq): string {
    return '--les-c1:' . leColor($eq['color1'] ?? '', '#FF5100') . ';--les-c2:' . leColor($eq['color2'] ?? '', '#1C1C1C');
};
$gravedad = static function (array $l): string {
    if (!empty($l['toda_temporada'])) return 'les-g-temporada';
    return (int) ($l['partidos_restantes'] ?? 0) >= 2 ? 'les-g-alta' : 'les-g-baja';
};
$textoBaja = static function (array $l): string {
    if (!empty($l['toda_temporada'])) return 'Fuera toda la temporada';
    $n = (int) ($l['partidos_restantes'] ?? 0);
    return $n === 1 ? '1 partido de baja' : $n . ' partidos de baja';
};

// Por equipo, ya recortado al filtro; y la enfermería con todas las activas
// de lo que se ve, de más grave a más leve.
$bloques = [];
$enfermeria = [];
foreach ($vista as $item) {
    $eq = $item['equipo'];
    $activas = leLesionesActivasPorEquipo($eq['id'], $lesiones, $temporada);
    $historial = leHistorialPorEquipo($eq['id'], $lesiones, $temporada);
    if ($item['jugadores'] !== null) {
        $solo = $item['jugadores'];
        $activas = array_values(array_filter($activas, static fn(array $l): bool => in_array((string) ($l['jugador_id'] ?? ''), $solo, true)));
        $historial = array_values(array_filter($historial, static fn(array $l): bool => in_array((string) ($l['jugador_id'] ?? ''), $solo, true)));
    }
    $bloques[] = ['equipo' => $eq, 'activas' => $activas, 'historial' => $historial];
    foreach ($activas as $l) {
        $enfermeria[] = ['equipo' => $eq, 'lesion' => $l];
    }
}
$peso = static fn(array $l): int => !empty($l['toda_temporada']) ? 999 : (int) ($l['partidos_restantes'] ?? 0);
usort($enfermeria, static fn(array $a, array $b): int => $peso($b['lesion']) <=> $peso($a['lesion']));
// Primero los clubes con bajas: es lo que se viene a mirar.
usort($bloques, static fn(array $a, array $b): int => [count($b['activas']), count($b['historial']) > 0, $a['equipo']['nombre']] <=> [count($a['activas']), count($a['historial']) > 0, $b['equipo']['nombre']]);

$totalActivas = count(array_filter($lesionesTemporada, static fn(array $l): bool => ($l['estado'] ?? '') === 'activa' && isset($equiposPorId[(string) ($l['equipo_id'] ?? '')])));
$masGolpeado = $ranking['equipo_mas_golpeado'] !== null ? ($equiposPorNombre[$ranking['equipo_mas_golpeado']['equipo']] ?? null) : null;
$jugadorTopEq = $ranking['jugador_top'] !== null ? ($equiposPorNombre[$ranking['jugador_top']['equipo']] ?? null) : null;

$foto = static function (array $l) use ($jugadoresPorId): string {
    return leUrlImagen($jugadoresPorId[(string) ($l['jugador_id'] ?? '')]['foto'] ?? ($l['foto'] ?? ''));
};
$inicial = static fn(string $t): string => mb_strtoupper(mb_substr(trim($t), 0, 1)) ?: '?';

// Reparto por gravedad de las bajas visibles, para la barra de la portada.
$porGravedad = ['les-g-baja' => 0, 'les-g-alta' => 0, 'les-g-temporada' => 0];
foreach ($enfermeria as $fila) {
    $porGravedad[$gravedad($fila['lesion'])]++;
}
$maxHistorial = max(1, ...array_map(static fn(array $b): int => count($b['historial']), $bloques ?: [['historial' => []]]));
// Recuperación en puntos: uno por partido de la baja, apagados los ya cumplidos.
// Con bajas muy largas se recorta a 8 para que la ficha no crezca sin fin.
$pips = static function (array $l): string {
    $total = max(1, (int) ($l['partidos_totales'] ?? 1));
    $quedan = min($total, max(0, (int) ($l['partidos_restantes'] ?? 0)));
    $mostrar = min($total, 8);
    $llenos = (int) round($quedan * $mostrar / $total);
    return str_repeat('<i class="les-pip les-pip-on"></i>', $llenos) . str_repeat('<i class="les-pip"></i>', $mostrar - $llenos);
};
?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Lesiones · Superliga Frontier</title>
<meta name="description" content="Lesionados activos, historial y ranking de lesiones de la Superliga Frontier.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=Teko:wght@500;600;700&family=Fraunces:ital,opsz,wght@1,9..144,300;1,9..144,400&family=JetBrains+Mono:wght@400;500;600&display=swap">
<link rel="stylesheet" href="../_fuente/styles.css">
<link rel="stylesheet" href="../dashboard/css/dashboard.css">
<link rel="stylesheet" href="css/lesiones.css">
</head>
<body class="les-pagina">
<a class="skip-link" href="#contenido">Saltar al contenido</a>
<header class="nav stuck dash-nav-top">
  <div class="wrap nav-in">
    <a class="nav-logo" href="/"><img src="../assets/sf-logo-blanco.png" alt="Superliga Frontier" width="43" height="24"></a>
    <span class="dash-producto">Lesiones</span>
  </div>
</header>
<main class="wrap dash-main" id="contenido">

  <header class="les-hero">
    <div class="les-hero-texto">
      <p class="les-hero-sup">Parte médico<?php if ($temporadaMostrar !== ''): ?> · <?= leEsc($temporadaMostrar) ?><?php endif; ?></p>
      <h1>Lesiones de la&nbsp;temporada</h1>
      <p class="les-entradilla">Quién está de baja, cuánto le queda y cómo va cada club.</p>
    </div>
    <div class="les-hero-panel" aria-label="Bajas activas">
      <div class="les-hero-etiqueta">De baja ahora</div>
      <div class="les-hero-cifra"><?= leEsc((string) $totalActivas) ?></div>
      <div class="les-hero-sub"><?= $totalActivas === 1 ? 'jugador lesionado' : 'jugadores lesionados' ?></div>
      <?php $sumaG = array_sum($porGravedad); ?>
      <div class="les-gbarra" aria-hidden="true">
        <?php foreach ($porGravedad as $clase => $n): if ($n === 0) continue; ?>
          <span class="<?= leEsc($clase) ?>" style="flex:<?= leEsc((string) $n) ?>"></span>
        <?php endforeach; ?>
        <?php if ($sumaG === 0): ?><span class="les-gbarra-vacia"></span><?php endif; ?>
      </div>
      <ul class="les-gleyenda">
        <li class="les-g-baja"><span>Leve</span><b class="cifra"><?= leEsc((string) $porGravedad['les-g-baja']) ?></b></li>
        <li class="les-g-alta"><span>2+ partidos</span><b class="cifra"><?= leEsc((string) $porGravedad['les-g-alta']) ?></b></li>
        <li class="les-g-temporada"><span>Temporada</span><b class="cifra"><?= leEsc((string) $porGravedad['les-g-temporada']) ?></b></li>
      </ul>
    </div>
  </header>

  <section class="les-tira-datos" aria-label="Resumen de la liga">
    <div class="les-dato">
      <div class="les-dato-titulo">Lesiones esta temporada</div>
      <div class="les-dato-valor cifra"><?= leEsc((string) $ranking['total_lesiones']) ?></div>
      <div class="les-dato-pie">en toda la liga</div>
    </div>
    <?php if ($ranking['equipo_mas_golpeado'] !== null): ?>
    <div class="les-dato les-dato-club" style="<?= leEsc($estiloClub($masGolpeado ?? [])) ?>">
      <div class="les-dato-titulo">Equipo más golpeado</div>
      <div class="les-dato-fila">
        <?php $esc = leUrlImagen($masGolpeado['escudo'] ?? ''); if ($esc !== ''): ?><img class="les-escudo" src="<?= leEsc($esc) ?>" alt="" referrerpolicy="no-referrer"><?php endif; ?>
        <span class="les-dato-nombre"><?= leEsc($ranking['equipo_mas_golpeado']['equipo']) ?></span>
      </div>
      <div class="les-dato-pie"><span class="cifra"><?= leEsc((string) $ranking['equipo_mas_golpeado']['partidos_perdidos']) ?></span> partidos-jugador perdidos</div>
    </div>
    <?php endif; ?>
    <?php if ($ranking['jugador_top'] !== null): ?>
    <div class="les-dato les-dato-club" style="<?= leEsc($estiloClub($jugadorTopEq ?? [])) ?>">
      <div class="les-dato-titulo">Jugador con más lesiones</div>
      <div class="les-dato-fila">
        <?php $esc = leUrlImagen($jugadorTopEq['escudo'] ?? ''); if ($esc !== ''): ?><img class="les-escudo" src="<?= leEsc($esc) ?>" alt="" referrerpolicy="no-referrer"><?php endif; ?>
        <span class="les-dato-nombre"><?= leEsc($ranking['jugador_top']['nombre']) ?></span>
      </div>
      <div class="les-dato-pie"><span class="cifra"><?= leEsc((string) $ranking['jugador_top']['cuenta']) ?></span> <?= $ranking['jugador_top']['cuenta'] === 1 ? 'lesión' : 'lesiones' ?> · <?= leEsc($ranking['jugador_top']['equipo']) ?></div>
    </div>
    <?php endif; ?>
  </section>

  <section class="les-filtros" aria-label="Filtrar">
    <form method="get" class="dash-form-fila">
      <label class="campo">
        <span>Equipo</span>
        <select class="inp" name="equipo">
          <option value="">Todos los equipos</option>
          <?php foreach ($equipos as $eq): ?>
            <option value="<?= leEsc($eq['id']) ?>" <?= leEsc($eq['id'] === $equipoSeleccionado ? 'selected' : '') ?>><?= leEsc($eq['nombre']) ?> (<?= leEsc($eq['division']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="campo">
        <span>División</span>
        <select class="inp" name="division">
          <option value="">Todas</option>
          <option value="SUPERLIGA" <?= leEsc($division === 'SUPERLIGA' ? 'selected' : '') ?>>Superliga</option>
          <option value="ASCENSO" <?= leEsc($division === 'ASCENSO' ? 'selected' : '') ?>>Ascenso</option>
        </select>
      </label>
      <label class="campo">
        <span>Buscar equipo o jugador</span>
        <input class="inp" type="search" name="q" value="<?= leEsc($q) ?>" placeholder="Nombre…">
      </label>
      <button class="btn btn-secondary" type="submit">Filtrar</button>
    </form>
  </section>

  <?php if ($vista === []): ?>
    <p class="les-vacio">No hay equipos que coincidan con el filtro.</p>
  <?php else: ?>

  <section class="les-seccion" aria-labelledby="t-enfermeria">
    <div class="les-seccion-cab">
      <span class="les-seccion-num cifra">01</span>
      <h2 id="t-enfermeria">Enfermería</h2>
      <span class="les-seccion-linea"></span>
      <span class="les-seccion-meta cifra"><?= leEsc((string) count($enfermeria)) ?> <?= count($enfermeria) === 1 ? 'baja' : 'bajas' ?></span>
    </div>
    <?php if ($enfermeria === []): ?>
      <p class="les-vacio">Nadie de baja ahora mismo. Todas las plantillas están disponibles.</p>
    <?php else: ?>
      <ul class="les-enfermeria">
        <?php foreach ($enfermeria as $i => $fila): $l = $fila['lesion']; $eq = $fila['equipo']; $j = $jugadoresPorId[(string) ($l['jugador_id'] ?? '')] ?? []; $f = $foto($l); $pos = strtolower((string) ($j['posicion'] ?? '')); $esc = leUrlImagen($eq['escudo']); ?>
          <li class="les-ficha <?= leEsc($gravedad($l)) ?>" style="<?= leEsc($estiloClub($eq) . ';--i:' . min($i, 12)) ?>">
            <?php if ($esc !== ''): ?><img class="les-ficha-marca" src="<?= leEsc($esc) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php endif; ?>
            <div class="les-ficha-retrato">
              <?php if ($f !== ''): ?>
                <img class="les-foto" src="<?= leEsc($f) ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
              <?php else: ?>
                <span class="les-foto les-foto-vacia" aria-hidden="true"><?= leEsc($inicial((string) ($l['jugador_nombre'] ?? ''))) ?></span>
              <?php endif; ?>
            </div>
            <div class="les-ficha-info">
              <div class="les-ficha-club">
                <?php if ($esc !== ''): ?><img class="les-escudo les-escudo-xs" src="<?= leEsc($esc) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php endif; ?>
                <span><?= leEsc($eq['nombre']) ?></span>
              </div>
              <div class="les-ficha-nombre"><?= leEsc($l['jugador_nombre'] ?? '') ?></div>
              <div class="les-ficha-meta">
                <?php if (in_array($pos, ['por', 'def', 'med', 'del'], true)): ?><span class="chip chip-<?= leEsc($pos) ?>"><?= leEsc(strtoupper($pos)) ?></span><?php endif; ?>
                <?php if (($l['dorsal'] ?? '') !== ''): ?><span class="cifra">#<?= leEsc((string) $l['dorsal']) ?></span><?php endif; ?>
              </div>
            </div>
            <div class="les-ficha-pie">
              <span class="les-baja"><?= leEsc($textoBaja($l)) ?></span>
              <?php if (empty($l['toda_temporada'])): ?>
                <span class="les-pips" title="<?= leEsc('Quedan ' . (int) ($l['partidos_restantes'] ?? 0) . ' de ' . (int) ($l['partidos_totales'] ?? 0)) ?>"><?= $pips($l) ?></span>
              <?php else: ?>
                <span class="les-pips les-pips-temporada"></span>
              <?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="les-seccion" aria-labelledby="t-clubes">
    <div class="les-seccion-cab">
      <span class="les-seccion-num cifra">02</span>
      <h2 id="t-clubes">Por equipo</h2>
      <span class="les-seccion-linea"></span>
      <span class="les-seccion-meta cifra"><?= leEsc((string) count($bloques)) ?> clubes</span>
    </div>
    <div class="les-clubes">
      <?php foreach ($bloques as $b): $eq = $b['equipo']; $activas = $b['activas']; $historial = $b['historial']; $esc = leUrlImagen($eq['escudo']); ?>
      <article class="les-club-card" style="<?= leEsc($estiloClub($eq)) ?>">
        <header class="les-club-cab">
          <div class="les-club-escudo">
            <?php if ($esc !== ''): ?><img class="les-escudo" src="<?= leEsc($esc) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php else: ?><span class="les-foto-vacia"><?= leEsc($inicial($eq['nombre'])) ?></span><?php endif; ?>
          </div>
          <div class="les-club-titulo">
            <h3><?= leEsc($eq['nombre']) ?></h3>
            <div class="les-club-sub">
              <span class="badge <?= $eq['division'] === 'ASCENSO' ? 'badge-ascenso' : 'badge-superliga' ?>"><?= leEsc($eq['division']) ?></span>
              <span class="cifra"><?= leEsc((string) count($historial)) ?></span> <?= count($historial) === 1 ? 'lesión' : 'lesiones' ?> esta temporada
            </div>
          </div>
          <span class="les-club-estado <?= $activas === [] ? 'les-ok' : 'les-mal' ?>">
            <?= $activas === [] ? 'Sin bajas' : leEsc(count($activas) === 1 ? '1 de baja' : count($activas) . ' de baja') ?>
          </span>
        </header>
        <div class="les-club-barra" aria-hidden="true"><span style="width:<?= leEsc((string) round(count($historial) * 100 / $maxHistorial)) ?>%"></span></div>

        <?php if ($activas !== []): ?>
          <ul class="les-activas">
            <?php foreach ($activas as $l): $f = $foto($l); ?>
              <li class="<?= leEsc($gravedad($l)) ?>">
                <?php if ($f !== ''): ?><img class="les-foto les-foto-sm" src="<?= leEsc($f) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php else: ?><span class="les-foto les-foto-sm les-foto-vacia" aria-hidden="true"><?= leEsc($inicial((string) ($l['jugador_nombre'] ?? ''))) ?></span><?php endif; ?>
                <span class="les-activa-nombre"><?= leEsc($l['jugador_nombre']) ?></span>
                <span class="les-baja"><?= leEsc($textoBaja($l)) ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>

        <?php if ($historial === []): ?>
          <p class="les-club-nota">Sin lesiones registradas esta temporada.</p>
        <?php else: ?>
          <details class="les-historial">
            <summary>Historial de la temporada</summary>
            <div class="tabla-scroll">
              <table class="tbl">
                <thead>
                  <tr><th scope="col">Fecha</th><th scope="col">Jugador</th><th scope="col">Duración</th><th scope="col">Estado</th></tr>
                </thead>
                <tbody>
                  <?php foreach ($historial as $l): ?>
                    <tr>
                      <td class="cifra"><?= leEsc(leFormatearFecha((string) ($l['fecha_inicio'] ?? ''))) ?></td>
                      <td><?= leEsc($l['jugador_nombre']) ?></td>
                      <td class="cifra"><?= !empty($l['toda_temporada']) ? 'Toda la temporada' : leEsc((string) $l['partidos_totales']) . ' partido(s)' ?></td>
                      <td><?= ($l['estado'] ?? '') === 'activa' ? '<span class="les-estado les-mal">Activa</span>' : '<span class="les-estado les-ok">Recuperada</span>' ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </details>
        <?php endif; ?>
      </article>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

</main>
<footer class="dash-pie">
  <div class="wrap dash-pie-in">
    <img src="../assets/sf-logo-blanco.png" alt="" width="43" height="24">
    <a href="/">superligafrontier.es</a>
  </div>
</footer>
</body>
</html>
