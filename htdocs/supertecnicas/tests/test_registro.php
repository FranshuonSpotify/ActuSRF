<?php
// supertecnicas/tests/test_registro.php
// Self-check del auto-registro de supertecnicas: cada presidente se da de alta
// él mismo con correo y contraseña y elige su equipo, en vez de recibir un
// código y un PIN del admin.
//   php supertecnicas/tests/test_registro.php
//
// Las rutas de datos se fijan ANTES de incluir lib.php, así que todo esto
// trabaja sobre ficheros temporales: ni datos_oficiales.json ni las cuentas
// reales se tocan.

$tmp = sys_get_temp_dir() . '/st_test_' . uniqid();
mkdir($tmp, 0777, true);

define('ST_DATA_JSON', $tmp . '/datos_oficiales.json');
define('ST_USUARIOS_JSON', $tmp . '/usuarios.json');
define('ST_CODIGOS_JSON', $tmp . '/codigos_equipos.json');
define('ST_CONFIG_JSON', $tmp . '/config.json');

require_once __DIR__ . '/../lib.php';

file_put_contents(ST_DATA_JSON, json_encode(['equipos' => [
    ['id' => 'eq_a', 'nombre' => 'Alfa'],
    ['id' => 'eq_b', 'nombre' => 'Beta'],
    ['id' => 'eq_z', 'nombre' => 'Zeta', 'archivado' => true],
]], JSON_UNESCAPED_UNICODE));

$fallos = 0;

function verificar($descripcion, $condicion) {
    global $fallos;
    if ($condicion) {
        echo "OK   $descripcion\n";
    } else {
        echo "FAIL $descripcion\n";
        $fallos++;
    }
}

function usuarios() {
    return stCargarUsuarios()['usuarios'];
}

// -- alta válida -----------------------------------------------------------
$r = stRegistrarUsuario('  Juan  ', '  JUAN@Ejemplo.ES ', 'clave12345', 'clave12345', 'eq_a');
verificar('un alta válida se acepta', $r['ok'] === true && $r['id'] !== null);

$u = usuarios();
verificar('queda un usuario', count($u) === 1);
verificar('con el nombre recortado', $u[0]['nombre'] === 'Juan');
verificar('el correo en minúsculas, para que no haya dos cuentas por la caja', $u[0]['email'] === 'juan@ejemplo.es');
verificar('nace activo', !empty($u[0]['activo']));
verificar('en el equipo que eligió', $u[0]['equipoId'] === 'eq_a');
verificar('con la fecha de registro, que es lo que hace auditable el "elijo yo mi club"',
    !empty($u[0]['registrado']));
verificar('la contraseña se guarda hasheada, NUNCA en claro',
    strpos(json_encode($u), 'clave12345') === false && password_verify('clave12345', $u[0]['hash']));

// -- búsqueda y sesión -----------------------------------------------------
verificar('se encuentra por correo sin importar mayúsculas', stBuscarUsuarioPorEmail('Juan@Ejemplo.es') !== null);
verificar('un correo que no existe no encuentra nada', stBuscarUsuarioPorEmail('nadie@x.es') === null);

$_SESSION = ['st_usuario_id' => $u[0]['id']];
verificar('stUsuarioActual devuelve la cuenta de la sesión', (stUsuarioActual()['email'] ?? '') === 'juan@ejemplo.es');
$_SESSION = [];
verificar('sin sesión no devuelve nada', stUsuarioActual() === null);

// -- correo repetido -------------------------------------------------------
$r = stRegistrarUsuario('Otro', 'juan@ejemplo.es', 'otraclave1', 'otraclave1', 'eq_b');
verificar('un correo ya registrado se rechaza', $r['ok'] === false && $r['error'] === 'registro.error_email_duplicado');
verificar('y no crea un segundo usuario', count(usuarios()) === 1);

// -- validaciones ----------------------------------------------------------
$r = stRegistrarUsuario('', 'a@x.es', 'clave12345', 'clave12345', 'eq_b');
verificar('sin nombre se rechaza', $r['error'] === 'registro.error_nombre');

$r = stRegistrarUsuario('A', 'no-es-un-correo', 'clave12345', 'clave12345', 'eq_b');
verificar('un correo sin forma de correo se rechaza', $r['error'] === 'registro.error_email');

$r = stRegistrarUsuario('A', 'corto@x.es', 'corta', 'corta', 'eq_b');
verificar('una contraseña por debajo del mínimo se rechaza', $r['error'] === 'registro.error_clave_corta');
verificar('y dice cuál es el mínimo, para poder ponerlo en el mensaje',
    ($r['datos']['minimo'] ?? null) === ST_CLAVE_MINIMA);

$r = stRegistrarUsuario('A', 'distintas@x.es', 'clave12345', 'clave54321', 'eq_b');
verificar('dos contraseñas distintas se rechazan', $r['error'] === 'registro.error_claves_distintas');

$r = stRegistrarUsuario('A', 'archivado@x.es', 'clave12345', 'clave12345', 'eq_z');
verificar('registrarse en un equipo archivado se rechaza', $r['error'] === 'registro.error_equipo');

$r = stRegistrarUsuario('A', 'inventado@x.es', 'clave12345', 'clave12345', 'eq_inventado');
verificar('y en un equipo que no existe, también', $r['error'] === 'registro.error_equipo');
verificar('ninguna de las validaciones ha dado de alta a nadie', count(usuarios()) === 1);

// -- cupo de copresidentes -------------------------------------------------
$r = stRegistrarUsuario('Copre', 'copre@ejemplo.es', 'clave12345', 'clave12345', 'eq_a');
verificar('un segundo presidente del mismo equipo entra: son copresidentes', $r['ok'] === true);

$r = stRegistrarUsuario('Tercero', 'tercero@ejemplo.es', 'clave12345', 'clave12345', 'eq_a');
verificar('el tercero del mismo equipo se rechaza', $r['error'] === 'registro.error_equipo_lleno');
verificar('y dice cuál es el máximo', ($r['datos']['maximo'] ?? null) === ST_MAX_PRESIDENTES_POR_EQUIPO);
verificar('el equipo se queda con dos', count(usuarios()) === 2);

// Una plaza liberada vuelve a estar disponible: el cupo cuenta ACTIVOS.
$segundo = usuarios()[1];
verificar('desactivar una cuenta funciona', stCambiarActivoUsuario($segundo['id'], false) === true);

$_SESSION = ['st_usuario_id' => $segundo['id']];
verificar('una cuenta desactivada deja de entrar en el siguiente clic', stUsuarioActual() === null);
$_SESSION = [];

$r = stRegistrarUsuario('Relevo', 'relevo@ejemplo.es', 'clave12345', 'clave12345', 'eq_a');
verificar('si el admin desactiva a uno, su plaza vuelve a quedar libre', $r['ok'] === true);

verificar('reactivar también funciona', stCambiarActivoUsuario($segundo['id'], true) === true);
verificar('desactivar una cuenta que no existe no dice que sí', stCambiarActivoUsuario('u_inventado', false) === false);

// -- limpieza --------------------------------------------------------------
foreach (glob($tmp . '/*') as $f) { unlink($f); }
rmdir($tmp);

echo "\n";
if ($fallos > 0) {
    echo "$fallos comprobacion(es) fallida(s).\n";
    exit(1);
}
echo "Todas las comprobaciones pasan.\n";
