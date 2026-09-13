<?php
// dashboard/tests/test_registro.php
// Self-check del auto-registro de presidentes: quien entra se da de alta él
// mismo y elige su equipo.
//   /c/xampp/php/php.exe dashboard/tests/test_registro.php
//
// Lo que de verdad importa aquí no es que el formulario pinte: es que no se
// pueda colar un tercer presidente en un equipo, que no se repita un correo,
// y que la contraseña acabe hasheada y nunca en claro en usuarios.json.

require_once __DIR__ . '/arnes.php';
$GLOBALS['PL_DIR_DATOS'] = plArnesDirDatos();
require_once __DIR__ . '/../almacen.php';
require_once __DIR__ . '/../i18n.php';

$PANTALLA = __DIR__ . '/../registro.php';

plGuardarEquipos(['equipos' => [
    ['id' => 'eq_a', 'nombre' => 'Alfa',  'activo' => true],
    ['id' => 'eq_b', 'nombre' => 'Beta',  'activo' => true],
    ['id' => 'eq_z', 'nombre' => 'Zeta',  'activo' => false],
]]);

// Sesión sin usuario pero CON token: es el estado real de quien está viendo el
// formulario de registro, y es contra ese token contra el que se compara el
// 'csrf' que viaja en el POST.
$SESION   = ['pl_csrf' => 'tok'];
$alta     = static fn(array $post) => plArnesPeticion($GLOBALS['PANTALLA'], $GLOBALS['SESION'], [], $post + ['csrf' => 'tok']);
$usuarios = static fn(): array => plCargarUsuarios()['usuarios'];

// -- la pantalla ---------------------------------------------------------
$r = plArnesPeticion($PANTALLA, []);
$h = $r['html'] ?? '';
plVerificar('sin sesión se pinta el formulario de registro', $r['tipo'] === 'html' && str_contains($h, 'name="clave2"'));
plVerificar('con los equipos activos en el desplegable', str_contains($h, 'value="eq_a"') && str_contains($h, 'value="eq_b"'));
plVerificar('y SIN los archivados: nadie se registra en un equipo que ya no juega', !str_contains($h, 'value="eq_z"'));
plVerificar('el aviso de que el correo no tiene que ser real está a la vista',
    str_contains($h, plEsc(plT('registro.aviso_email'))));
plVerificar('y el aviso de elegir SOLO tu equipo también',
    str_contains($h, plEsc(plT('registro.aviso_equipo'))));
plVerificar('un solo h1', substr_count($h, '<h1') === 1);

// -- CSRF ----------------------------------------------------------------
// Con token en sesión pero sin enviarlo en el formulario: es el caso que de
// verdad importa, el de una página ajena enviando el alta en tu nombre.
$r = plArnesPeticion($PANTALLA, $SESION, [], ['nombre' => 'X', 'email' => 'x@x.es', 'clave' => 'clave12345', 'clave2' => 'clave12345', 'equipo' => 'eq_a']);
plVerificar('un POST sin token CSRF se corta con 403', $r['tipo'] === 'cortar' && $r['codigo'] === 403);
plVerificar('y no da de alta a nadie', $usuarios() === []);

// -- alta válida ---------------------------------------------------------
$r = $alta(['nombre' => '  Juan  ', 'email' => '  JUAN@Ejemplo.ES ', 'clave' => 'clave12345', 'clave2' => 'clave12345', 'equipo' => 'eq_a']);
plVerificar('un alta válida entra y redirige al dashboard', $r['tipo'] === 'redirigir' && $r['url'] === 'index.php');
plVerificar('y deja la sesión iniciada: no hay que volver a entrar', ($r['sesion']['pl_usuario_id'] ?? '') !== '');

$u = $usuarios();
plVerificar('queda un usuario', count($u) === 1);
plVerificar('con el nombre recortado', $u[0]['nombre'] === 'Juan');
plVerificar('el correo en minúsculas, para que no haya dos cuentas por la caja', $u[0]['email'] === 'juan@ejemplo.es');
plVerificar('nace activo', !empty($u[0]['activo']));
plVerificar('en el equipo que eligió', $u[0]['equipoId'] === 'eq_a');
plVerificar('la contraseña se guarda hasheada, NUNCA en claro',
    !str_contains(json_encode($u), 'clave12345') && password_verify('clave12345', $u[0]['hash']));

// -- el registro queda auditado -------------------------------------------
$ev = plCargarJson(plRutaDatos('registro.json'), ['eventos' => []])['eventos'];
plVerificar('el alta escribe un evento en el registro', count($ev) === 1 && $ev[0]['tipo'] === 'REGISTRO');
plVerificar('con el equipo elegido, que es lo que hace auditable el "elijo yo mi club"',
    ($ev[0]['detalle']['equipo'] ?? '') === 'eq_a');

// -- correo repetido -------------------------------------------------------
$r = $alta(['nombre' => 'Otro', 'email' => 'juan@ejemplo.es', 'clave' => 'otraclave1', 'clave2' => 'otraclave1', 'equipo' => 'eq_b']);
plVerificar('un correo ya registrado se rechaza', $r['tipo'] === 'html' && str_contains($r['html'], plEsc(plT('registro.error_email_duplicado'))));
plVerificar('y no crea un segundo usuario', count($usuarios()) === 1);

// -- validaciones ----------------------------------------------------------
$r = $alta(['nombre' => '', 'email' => 'a@x.es', 'clave' => 'clave12345', 'clave2' => 'clave12345', 'equipo' => 'eq_b']);
plVerificar('sin nombre se rechaza', $r['tipo'] === 'html' && str_contains($r['html'], plEsc(plT('error.nombre_vacio'))));

$r = $alta(['nombre' => 'A', 'email' => 'no-es-un-correo', 'clave' => 'clave12345', 'clave2' => 'clave12345', 'equipo' => 'eq_b']);
plVerificar('un correo sin forma de correo se rechaza', $r['tipo'] === 'html' && str_contains($r['html'], plEsc(plT('registro.error_email'))));

$r = $alta(['nombre' => 'A', 'email' => 'corto@x.es', 'clave' => 'corta', 'clave2' => 'corta', 'equipo' => 'eq_b']);
plVerificar('una contraseña por debajo del mínimo se rechaza',
    $r['tipo'] === 'html' && str_contains($r['html'], plEsc(plT('registro.error_clave_corta', ['minimo' => PL_CLAVE_MINIMA]))));

$r = $alta(['nombre' => 'A', 'email' => 'distintas@x.es', 'clave' => 'clave12345', 'clave2' => 'clave54321', 'equipo' => 'eq_b']);
plVerificar('dos contraseñas distintas se rechazan', $r['tipo'] === 'html' && str_contains($r['html'], plEsc(plT('registro.error_claves_distintas'))));

$r = $alta(['nombre' => 'A', 'email' => 'archivado@x.es', 'clave' => 'clave12345', 'clave2' => 'clave12345', 'equipo' => 'eq_z']);
plVerificar('registrarse en un equipo archivado se rechaza', $r['tipo'] === 'html' && str_contains($r['html'], plEsc(plT('registro.error_equipo'))));

$r = $alta(['nombre' => 'A', 'email' => 'inventado@x.es', 'clave' => 'clave12345', 'clave2' => 'clave12345', 'equipo' => 'eq_inventado']);
plVerificar('y en un equipo que no existe, también', $r['tipo'] === 'html' && str_contains($r['html'], plEsc(plT('registro.error_equipo'))));
plVerificar('ninguna de las validaciones ha dado de alta a nadie', count($usuarios()) === 1);

// -- cupo de copresidentes -------------------------------------------------
// El segundo del mismo equipo SÍ entra: dos copresidentes son legítimos.
$r = $alta(['nombre' => 'Copre', 'email' => 'copre@ejemplo.es', 'clave' => 'clave12345', 'clave2' => 'clave12345', 'equipo' => 'eq_a']);
plVerificar('un segundo presidente del mismo equipo entra: son copresidentes', $r['tipo'] === 'redirigir');
plVerificar('y ya son dos', count($usuarios()) === 2);

$r = $alta(['nombre' => 'Tercero', 'email' => 'tercero@ejemplo.es', 'clave' => 'clave12345', 'clave2' => 'clave12345', 'equipo' => 'eq_a']);
plVerificar('el tercero del mismo equipo se rechaza',
    $r['tipo'] === 'html' && str_contains($r['html'], plEsc(plT('registro.error_equipo_lleno', ['maximo' => PL_MAX_PRESIDENTES_POR_EQUIPO]))));
plVerificar('y el equipo se queda con dos', count($usuarios()) === 2);

// Una plaza liberada vuelve a estar disponible: el cupo cuenta ACTIVOS.
plCambiarActivoPresidente($usuarios()[1]['id'], false);
$r = $alta(['nombre' => 'Relevo', 'email' => 'relevo@ejemplo.es', 'clave' => 'clave12345', 'clave2' => 'clave12345', 'equipo' => 'eq_a']);
plVerificar('si el admin desactiva a uno, su plaza vuelve a quedar libre', $r['tipo'] === 'redirigir');

// -- con sesión ya iniciada ------------------------------------------------
$r = plArnesPeticion($PANTALLA, ['pl_usuario_id' => $usuarios()[0]['id'], 'pl_csrf' => 'tok']);
plVerificar('quien ya tiene sesión no ve el registro: se va a su dashboard',
    $r['tipo'] === 'redirigir' && $r['url'] === 'index.php');

plArnesLimpiar($GLOBALS['PL_DIR_DATOS']);
plSalirConResultado();
