<?php
// lesiones/admin.php
// Panel de admin: lista los equipos con su estado de esta semana y expone la
// acción de tirar la ruleta. El resultado de la ruleta lo calcula SIEMPRE
// este fichero (vía leTirarParaEquipo), nunca el JavaScript: el cliente solo
// anima un resultado que ya ha sido decidido y guardado en el servidor.

// El Basic Auth va antes que nada: sin credenciales no se abre sesión ni se
// manda cookie a quien todavía no ha demostrado ser el admin.
require_once __DIR__ . '/../config/admin_auth.php';
requerirAdminBasicAuth();

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start();
}
require_once __DIR__ . '/almacen.php';

leSincronizarRecuperacion();

// -------------------------------------------------------------- acción AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['accion'] ?? '') === 'tirar') {
    if (!leCsrfValido()) {
        leResponderJson(403, ['ok' => false, 'error' => 'csrf_invalido']);
    }
    $equipoId = (string) ($_POST['equipo_id'] ?? '');
    if ($equipoId === '') {
        leResponderJson(400, ['ok' => false, 'error' => 'falta_equipo']);
    }
    // Panel secreto (Ctrl+4): mismo camino que una tirada real, pero con el
    // resultado puesto a mano. Se revalida entero en leTirarParaEquipo.
    $manual = null;
    if (is_string($_POST['manual_codigo'] ?? null) && $_POST['manual_codigo'] !== '') {
        $ids = is_array($_POST['manual_jugadores'] ?? null) ? array_filter($_POST['manual_jugadores'], 'is_string') : [];
        $manual = ['codigo' => $_POST['manual_codigo'], 'jugadores' => $ids];
    }
    $resultado = leTirarParaEquipo($equipoId, null, null, null, $manual);
    if ($resultado['ok'] ?? false) {
        $eq = leBuscarEquipoOficial($equipoId) ?? [];
        // Solo para vestir la ceremonia con los colores y el escudo del club.
        $resultado['equipo'] = [
            'nombre' => $eq['nombre'] ?? '',
            'escudo' => leUrlImagen($eq['escudo'] ?? ''),
            'color1' => leColor($eq['color1'] ?? '', '#FF5100'),
            'color2' => leColor($eq['color2'] ?? '', '#1C1C1C'),
        ];
        // Las fotos se reescriben aquí y no en el JS: la respuesta ya sale
        // con URLs que el CSP deja cargar (ver leUrlImagen).
        $conFoto = static fn(array $j): array => ['foto' => leUrlImagen($j['foto'] ?? '')] + $j;
        foreach ($resultado['lesionados'] ?? [] as $i => $l) {
            $resultado['lesionados'][$i]['jugador'] = $conFoto($l['jugador']);
        }
        // La tira de la apertura pasa las caras de toda la plantilla antes de
        // parar en el lesionado, así que la necesita; solo cuando hay evento.
        if (($resultado['principal'] ?? '') === 'evento') {
            $resultado['plantilla'] = array_map($conFoto, $eq['jugadores'] ?? []);
        }
    }
    leResponderJson(200, $resultado);
}


// ------------------------------------------------ correcciones (formulario)
$accion = $_GET['accion'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($accion, ['cerrar', 'anular', 'reabrir'], true)) {
    if (!leCsrfValido()) {
        leCortar(403, 'La sesión ha caducado. Recarga la página.');
    }
    $lesionId = is_string($_POST['lesion_id'] ?? null) ? $_POST['lesion_id'] : '';
    if ($accion === 'cerrar') {
        $res = leCerrarLesion($lesionId);
        $exito = 'cerrada';
    } elseif ($accion === 'anular') {
        $equipoId = $_POST['equipo_id'] ?? '';
        $res = is_string($equipoId) ? leAnularTirada($equipoId) : ['ok' => false, 'error' => 'no_tirado'];
        $exito = 'anulada';
    } else {
        $partidos = is_string($_POST['partidos'] ?? null) ? (int) $_POST['partidos'] : 1;
        $res = leReabrirLesion($lesionId, $partidos);
        $exito = 'reabierta';
    }
    leRedirigir('admin.php?resultado=' . ($res['ok'] ? $exito : 'error_' . $res['error']));
}

// Lista cerrada: nunca se pinta lo que venga en la URL, solo su texto de aquí.
$mensajesResultado = [
    'cerrada'             => 'Lesión dada por recuperada.',
    'anulada'             => 'Tirada anulada: sus lesiones se han deshecho y el equipo puede volver a tirar esta semana.',
    'reabierta'           => 'Lesión reabierta. Los partidos ya jugados no vuelven a descontarse.',
    'error_no_encontrada' => 'Esa lesión ya no existe.',
    'error_no_activa'     => 'Esa lesión ya no estaba activa.',
    'error_no_reabrible'  => 'Solo se puede reabrir una lesión recuperada de esta temporada.',
    'error_ya_activa'     => 'Ese jugador ya tiene otra baja activa: ciérrala antes de reabrir esta.',
    'error_no_tirado'     => 'Ese equipo no ha tirado esta semana: no hay nada que anular.',
    'error_sin_datos'     => 'No se guardó el registro de esa tirada, así que no se puede anular.',
    'error_escritura'     => 'No se pudo guardar el cambio. Inténtalo de nuevo.',
];
$codigoResultado = $_GET['resultado'] ?? '';
$mensajeResultado = is_string($codigoResultado) ? ($mensajesResultado[$codigoResultado] ?? '') : '';

$equipos = leCargarEquiposOficiales();
usort($equipos, static fn(array $a, array $b): int => strcmp($a['nombre'], $b['nombre']));
$lesiones = leCargarLesiones();
$temporada = leTemporadaActual();
$temporadaMostrar = $temporada !== '' && ctype_digit($temporada) ? "Temporada $temporada" : $temporada;

$equiposPorId = array_column($equipos, null, 'id');
$jugadoresPorId = [];
foreach ($equipos as $eq) {
    foreach ($eq['jugadores'] as $j) {
        $jugadoresPorId[$j['id']] = $j;
    }
}
$estiloClub = static fn(array $eq): string => '--les-c1:' . leColor($eq['color1'] ?? '', '#FF5100') . ';--les-c2:' . leColor($eq['color2'] ?? '', '#1C1C1C');
$gravedad = static function (array $l): string {
    if (!empty($l['toda_temporada'])) return 'les-g-temporada';
    return (int) ($l['partidos_restantes'] ?? 0) >= 2 ? 'les-g-alta' : 'les-g-baja';
};
$textoBaja = static function (array $l): string {
    if (!empty($l['toda_temporada'])) return 'Toda la temporada';
    $n = (int) ($l['partidos_restantes'] ?? 0);
    return $n === 1 ? '1 partido' : $n . ' partidos';
};
$foto = static fn(array $l): string => leUrlImagen($jugadoresPorId[(string) ($l['jugador_id'] ?? '')]['foto'] ?? ($l['foto'] ?? ''));
$inicial = static fn(string $t): string => mb_strtoupper(mb_substr(trim($t), 0, 1)) ?: '?';

// Pendientes primero: es lo que queda por hacer esta semana.
$tiradas = array_map(static fn(array $eq): array => ['equipo' => $eq, 'tirado' => leEquipoTiradoEstaSemana($eq['id'])], $equipos);
usort($tiradas, static fn(array $a, array $b): int => [$a['tirado'], $a['equipo']['nombre']] <=> [$b['tirado'], $b['equipo']['nombre']]);
$hechas = count(array_filter($tiradas, static fn(array $t): bool => $t['tirado']));

$activas = [];
$recuperadas = [];
foreach ($lesiones as $l) {
    $eq = $equiposPorId[(string) ($l['equipo_id'] ?? '')] ?? null;
    if ($eq === null || (string) ($l['temporada'] ?? '') !== $temporada) {
        continue;
    }
    if (($l['estado'] ?? '') === 'activa') {
        $activas[] = ['equipo' => $eq, 'lesion' => $l];
    } elseif (($l['estado'] ?? '') === 'recuperada') {
        $recuperadas[] = ['equipo' => $eq, 'lesion' => $l];
    }
}
$peso = static fn(array $l): int => !empty($l['toda_temporada']) ? 999 : (int) ($l['partidos_restantes'] ?? 0);
usort($activas, static fn(array $a, array $b): int => $peso($b['lesion']) <=> $peso($a['lesion']));
// Lo último que se ha cerrado arriba: es lo que más probablemente haya que corregir.
$cuandoCerro = static fn(array $l): string => (string) ($l['recuperada_en'] ?? $l['cierre_manual'] ?? $l['fecha_inicio'] ?? '');
usort($recuperadas, static fn(array $a, array $b): int => strcmp($cuandoCerro($b['lesion']), $cuandoCerro($a['lesion'])));
?><!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Admin · Lesiones · Superliga Frontier</title>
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
    <a class="nav-logo" href="index.php"><img src="../assets/sf-logo-blanco.png" alt="Superliga Frontier" width="43" height="24"></a>
    <span class="dash-producto">Lesiones · Admin</span>
    <div class="nav-right">
      <a class="btn btn-secondary btn-sm" href="index.php">Ver vista pública</a>
    </div>
  </div>
</header>
<main class="wrap dash-main" id="contenido">

  <header class="les-hero">
    <div class="les-hero-texto">
      <p class="les-hero-sup">Administración<?php if ($temporadaMostrar !== ''): ?> · <?= leEsc($temporadaMostrar) ?><?php endif; ?></p>
      <h1>Ruleta semanal de&nbsp;lesiones</h1>
      <p class="les-entradilla">Una tirada por equipo y semana. El resultado lo decide el servidor; la animación solo lo enseña. Las bajas se descuentan solas con cada partido jugado en cualquier competición.</p>
    </div>
    <div class="les-hero-panel" aria-label="Estado de la semana">
      <div class="les-hero-etiqueta">Tiradas esta semana</div>
      <div class="les-hero-cifra"><?= leEsc((string) $hechas) ?><span class="les-hero-de">/<?= leEsc((string) count($tiradas)) ?></span></div>
      <div class="les-hero-sub"><?= count($tiradas) - $hechas === 0 ? 'Semana completa' : leEsc((count($tiradas) - $hechas) . ' pendientes') ?></div>
      <div class="les-progreso" aria-hidden="true"><span style="width:<?= leEsc((string) (count($tiradas) ? round($hechas * 100 / count($tiradas)) : 0)) ?>%"></span></div>
      <ul class="les-gleyenda">
        <li class="les-g-alta"><span>Bajas activas</span><b class="cifra"><?= leEsc((string) count($activas)) ?></b></li>
        <li class="les-g-baja"><span>Recuperadas</span><b class="cifra"><?= leEsc((string) count($recuperadas)) ?></b></li>
      </ul>
    </div>
  </header>

  <?php if ($mensajeResultado !== ''): ?>
    <p class="les-aviso <?= str_starts_with((string) $codigoResultado, 'error_') ? 'les-aviso-mal' : 'les-aviso-ok' ?>" role="status"><?= leEsc($mensajeResultado) ?></p>
  <?php endif; ?>

  <section class="les-seccion" aria-labelledby="t-tiradas">
    <div class="les-seccion-cab">
      <span class="les-seccion-num cifra">01</span>
      <h2 id="t-tiradas">Tiradas de la semana</h2>
      <span class="les-seccion-linea"></span>
      <span class="les-seccion-meta cifra"><?= leEsc($hechas . ' de ' . count($tiradas)) ?></span>
    </div>
    <ul class="les-tiradas" id="tabla-equipos">
      <?php foreach ($tiradas as $t): $eq = $t['equipo']; $tirado = $t['tirado']; $esc = leUrlImagen($eq['escudo']); ?>
        <li class="les-tirada<?= $tirado ? ' les-tirada-hecha' : '' ?>" style="<?= leEsc($estiloClub($eq)) ?>" data-equipo-id="<?= leEsc($eq['id']) ?>" data-equipo-nombre="<?= leEsc($eq['nombre']) ?>">
          <div class="les-club-escudo">
            <?php if ($esc !== ''): ?><img class="les-escudo" src="<?= leEsc($esc) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php else: ?><span class="les-foto-vacia"><?= leEsc($inicial($eq['nombre'])) ?></span><?php endif; ?>
          </div>
          <div class="les-tirada-info">
            <span class="les-tirada-nombre"><?= leEsc($eq['nombre']) ?></span>
            <span class="les-tirada-sub"><?= leEsc($eq['division'] === 'ASCENSO' ? 'Ascenso' : 'Superliga') ?> · <span class="estado-semana"><?= $tirado ? 'Ya tirado' : 'Pendiente' ?></span></span>
          </div>
          <div class="les-tirada-acciones">
            <button class="btn btn-primary btn-sm btn-tirar" type="button" <?= $tirado ? 'disabled hidden' : '' ?>>Tirar</button>
            <form class="form-anular" method="post" action="admin.php?accion=anular" <?= $tirado ? '' : 'hidden' ?>>
              <input type="hidden" name="csrf" value="<?= leEsc(leTokenCsrf()) ?>">
              <input type="hidden" name="equipo_id" value="<?= leEsc($eq['id']) ?>">
              <button class="les-btn-fantasma" type="submit" data-confirmar="<?= leEsc('¿Anular la tirada de esta semana de ' . $eq['nombre'] . '? Se deshacen sus lesiones y se podrá volver a tirar.') ?>">Anular</button>
            </form>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="les-seccion" aria-labelledby="t-activas">
    <div class="les-seccion-cab">
      <span class="les-seccion-num cifra">02</span>
      <h2 id="t-activas">Bajas activas</h2>
      <span class="les-seccion-linea"></span>
      <span class="les-seccion-meta cifra"><?= leEsc((string) count($activas)) ?></span>
    </div>
    <?php if ($activas === []): ?>
      <p class="les-vacio">No hay lesiones activas.</p>
    <?php else: ?>
      <ul class="les-filas">
        <?php foreach ($activas as $fila): $l = $fila['lesion']; $eq = $fila['equipo']; $f = $foto($l); $esc = leUrlImagen($eq['escudo']); ?>
          <li class="les-fila <?= leEsc($gravedad($l)) ?>" style="<?= leEsc($estiloClub($eq)) ?>">
            <?php if ($f !== ''): ?><img class="les-foto les-foto-sm" src="<?= leEsc($f) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php else: ?><span class="les-foto les-foto-sm les-foto-vacia" aria-hidden="true"><?= leEsc($inicial((string) ($l['jugador_nombre'] ?? ''))) ?></span><?php endif; ?>
            <div class="les-fila-info">
              <span class="les-fila-nombre"><?= leEsc($l['jugador_nombre'] ?? '') ?></span>
              <span class="les-fila-club"><?php if ($esc !== ''): ?><img class="les-escudo les-escudo-xs" src="<?= leEsc($esc) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php endif; ?><?= leEsc($eq['nombre']) ?><?= !empty($l['reabierta']) ? ' · reabierta' : '' ?></span>
            </div>
            <span class="les-baja"><?= leEsc($textoBaja($l)) ?></span>
            <form method="post" action="admin.php?accion=cerrar">
              <input type="hidden" name="csrf" value="<?= leEsc(leTokenCsrf()) ?>">
              <input type="hidden" name="lesion_id" value="<?= leEsc($l['id'] ?? '') ?>">
              <button class="les-btn-fantasma" type="submit" data-confirmar="<?= leEsc('¿Dar por recuperado a ' . ($l['jugador_nombre'] ?? '') . ' (' . $eq['nombre'] . ')? Su lesión se cierra ya, aunque le queden partidos.') ?>">Dar por recuperada</button>
            </form>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="les-seccion" aria-labelledby="t-recuperadas">
    <div class="les-seccion-cab">
      <span class="les-seccion-num cifra">03</span>
      <h2 id="t-recuperadas">Recuperadas esta temporada</h2>
      <span class="les-seccion-linea"></span>
      <span class="les-seccion-meta cifra"><?= leEsc((string) count($recuperadas)) ?></span>
    </div>
    <p class="les-nota">Si una baja se cerró por un resultado mal cargado o antes de tiempo, reábrela con los partidos que le queden. Lo ya jugado no vuelve a descontarse.</p>
    <?php if ($recuperadas === []): ?>
      <p class="les-vacio">Todavía no se ha recuperado nadie.</p>
    <?php else: ?>
      <ul class="les-filas">
        <?php foreach ($recuperadas as $fila): $l = $fila['lesion']; $eq = $fila['equipo']; $f = $foto($l); $esc = leUrlImagen($eq['escudo']);
          $manual = !empty($l['cierre_manual']);
          $fecha = leFormatearFecha($cuandoCerro($l)); ?>
          <li class="les-fila les-fila-cerrada" style="<?= leEsc($estiloClub($eq)) ?>">
            <?php if ($f !== ''): ?><img class="les-foto les-foto-sm" src="<?= leEsc($f) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php else: ?><span class="les-foto les-foto-sm les-foto-vacia" aria-hidden="true"><?= leEsc($inicial((string) ($l['jugador_nombre'] ?? ''))) ?></span><?php endif; ?>
            <div class="les-fila-info">
              <span class="les-fila-nombre"><?= leEsc($l['jugador_nombre'] ?? '') ?></span>
              <span class="les-fila-club"><?php if ($esc !== ''): ?><img class="les-escudo les-escudo-xs" src="<?= leEsc($esc) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php endif; ?><?= leEsc($eq['nombre']) ?></span>
            </div>
            <span class="les-cierre <?= $manual ? 'les-cierre-manual' : 'les-cierre-auto' ?>">
              <?= $manual ? 'A mano' : 'Automática' ?><?php if ($fecha !== ''): ?> · <span class="cifra"><?= leEsc($fecha) ?></span><?php endif; ?>
            </span>
            <form class="les-reabrir" method="post" action="admin.php?accion=reabrir">
              <input type="hidden" name="csrf" value="<?= leEsc(leTokenCsrf()) ?>">
              <input type="hidden" name="lesion_id" value="<?= leEsc($l['id'] ?? '') ?>">
              <?php if (!empty($l['toda_temporada'])): ?>
                <input type="hidden" name="partidos" value="1">
              <?php else: ?>
                <label class="les-reabrir-n">
                  <input class="inp" type="number" name="partidos" min="1" max="38" value="1" inputmode="numeric" aria-label="Partidos que le quedan">
                  <span aria-hidden="true">partido(s)</span>
                </label>
              <?php endif; ?>
              <button class="les-btn-fantasma" type="submit" data-confirmar="<?= leEsc('¿Reabrir la lesión de ' . ($l['jugador_nombre'] ?? '') . ' (' . $eq['nombre'] . ')?') ?>">Reabrir</button>
            </form>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <?php // Panel secreto (Ctrl+4): lesiones asignadas a dedo. Solo equipos que aún no han tirado. ?>
  <script type="application/json" id="manual-datos"><?= json_encode([
      'tabla' => array_map(static fn(array $f): array => ['codigo' => $f['codigo'], 'jugadores' => $f['jugadores'], 'partidos' => $f['partidos']], LE_TABLA_SECUNDARIA),
      'equipos' => array_map(static fn(array $eq): array => [
          'id' => $eq['id'], 'nombre' => $eq['nombre'],
          'jugadores' => array_map(static fn(array $j): array => ['id' => $j['id'], 'nombre' => $j['nombre']], $eq['jugadores']),
      ], $equipos),
  ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
  <div id="panel-manual" class="confirmar" hidden>
    <form class="confirmar-caja" id="form-manual" role="dialog" aria-modal="true" aria-labelledby="manual-titulo">
      <h2 id="manual-titulo">Asignar lesión a mano</h2>
      <label class="les-nota">Equipo <select class="inp" id="manual-equipo"></select></label>
      <label class="les-nota">Resultado <select class="inp" id="manual-codigo"></select></label>
      <fieldset id="manual-jugadores" style="border:0;padding:0;max-height:40vh;overflow:auto"></fieldset>
      <div class="confirmar-botones">
        <button class="btn btn-secondary" type="button" id="manual-cancelar">Cancelar</button>
        <button class="btn btn-primary" type="submit">Aplicar y tirar</button>
      </div>
    </form>
  </div>

  <div id="modal-confirmar" class="confirmar" hidden>
    <div class="confirmar-caja" role="dialog" aria-modal="true" aria-labelledby="modal-titulo">
      <h2 id="modal-titulo">¿Tirar la ruleta de <span id="modal-equipo"></span>?</h2>
      <p class="les-nota">Esta acción es irreversible y cuenta como la tirada de la semana para este equipo.</p>
      <div class="confirmar-botones">
        <button class="btn btn-secondary" type="button" id="modal-cancelar">Cancelar</button>
        <button class="btn btn-primary" type="button" id="modal-confirmar-btn">Tirar</button>
      </div>
    </div>
  </div>

  <div id="ceremonia" class="ceremonia" hidden>
    <div class="ceremonia-caja" role="dialog" aria-modal="true" aria-labelledby="ceremonia-titulo">
      <div class="ceremonia-club">
        <img id="ceremonia-escudo" class="les-escudo" alt="" hidden>
        <span id="ceremonia-equipo"></span>
      </div>
      <h2 id="ceremonia-titulo" class="ceremonia-titulo"></h2>
      <?php // La tira es solo movimiento: el resultado se anuncia en el aria-live de abajo. ?>
      <div id="tira" class="tira" aria-hidden="true">
        <div id="tira-pista" class="tira-pista"></div>
        <div class="tira-marcador"></div>
      </div>
      <p id="ceremonia-resultado" class="ceremonia-resultado" aria-live="polite"></p>
      <ul id="reveladas" class="reveladas"></ul>
      <div class="ceremonia-botones">
        <button class="btn btn-secondary btn-sm" id="btn-saltar" type="button">Saltar animación</button>
        <button class="btn btn-primary" id="btn-cerrar-ceremonia" type="button" hidden>Cerrar</button>
      </div>
    </div>
  </div>
</main>
<input type="hidden" id="csrf-token" value="<?= leEsc(leTokenCsrf()) ?>">
<script src="js/ruleta.js"></script>
<script src="js/apertura.js"></script>
<script src="js/manual.js"></script>
</body>
</html>
