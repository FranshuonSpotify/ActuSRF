// dashboard/tests/test_pegado_ocr.js
// Self-check de dashboard/js/pegado_ocr.js: la lógica de "líneas reconocidas
// por Tesseract -> filas Nombre;POS;TIER" del reconocimiento de capturas de
// pegado.php. Sin framework, sin npm — igual que _fuente/test-intl-equipos.js
// y compañía:
//   node dashboard/tests/test_pegado_ocr.js

const assert = require('assert');
const { normalizarPosicion, normalizarTier, esRuidoNumerico, filasDesdeLineas } = require('../js/pegado_ocr.js');

let fallos = 0;
function verificar(descripcion, condicion) {
    if (condicion) {
        console.log('OK   ' + descripcion);
    } else {
        console.log('FAIL ' + descripcion);
        fallos++;
    }
}

// Una línea de Tesseract se construye como { words: [{text:'..'}, ...] }.
const linea = (...palabras) => ({ words: palabras.map((t) => ({ text: t })) });

// -- normalizarPosicion: canónicas y sinónimos de los diez idiomas --------
verificar('POR ya es canónico', normalizarPosicion('POR') === 'POR');
verificar('minúsculas y espacios no importan', normalizarPosicion(' por ') === 'POR');
verificar('GK (inglés/japonés/coreano) normaliza a POR', normalizarPosicion('GK') === 'POR');
verificar('BR (polaco) normaliza a POR', normalizarPosicion('BR') === 'POR');
verificar('ВР (búlgaro) normaliza a POR', normalizarPosicion('ВР') === 'POR');
verificar('MF (inglés) normaliza a MED', normalizarPosicion('MF') === 'MED');
verificar('ATT (italiano/francés) normaliza a ATA', normalizarPosicion('ATT') === 'ATA');
verificar('una palabra que no es ninguna posición no normaliza a nada', normalizarPosicion('XYZ') === null);
verificar('un nombre de jugador tampoco cuela como posición', normalizarPosicion('Endou') === null);

// -- normalizarTier: los diez tiers exactos, nada más --------------------
for (const t of ['S++', 'S+', 'S', 'A+', 'A', 'A-', 'B+', 'B', 'B-', 'C']) {
    verificar(`el tier ${t} se reconoce`, normalizarTier(t) === t);
}
verificar('minúsculas también', normalizarTier('s++') === 'S++');
verificar('un tier inventado no normaliza', normalizarTier('D') === null);
verificar('"S" no es lo mismo que "S+": no hay coincidencia parcial', normalizarTier('S ') === 'S' && normalizarTier('S+') === 'S+');

// -- esRuidoNumerico: dorsal, salario... columnas a ignorar ---------------
verificar('un dorsal (número solo) es ruido', esRuidoNumerico('7'));
verificar('un salario con M es ruido', esRuidoNumerico('75M'));
verificar('un nombre no es ruido', !esRuidoNumerico('Endou'));
verificar('un tier no es ruido numérico (así no se pierde el propio tier)', !esRuidoNumerico('A+'));

// -- filasDesdeLineas: el caso completo -----------------------------------
const filas = filasDesdeLineas([
    linea('Jugador', 'Posición', 'Tier'),                 // cabecera: ni posición ni tier reconocibles -> se descarta
    linea('Endou', 'Mamoru', 'POR', 'S++'),                // nombre de dos palabras, orden conservado
    linea('7', 'Kazemaru', 'Ichirouta', 'DEF', 'S', '60M'),// dorsal y salario alrededor: se ignoran, no ensucian el nombre
    linea('Goenji', 'Shuuya', 'ATA'),                      // sin tier -> línea incompleta, se descarta entera
    linea('Kabeyama'),                                     // una sola palabra: ni siquiera se analiza
    linea('Kidou', 'Yuuto', 'GK', 'A+'),                   // posición en inglés (GK) -> normaliza a POR igualmente
]);

verificar('la cabecera se descarta (ni posición ni tier)', !filas.some((f) => f.startsWith('Jugador')));
verificar('Endou Mamoru entra con su nombre completo y en orden', filas.includes('Endou Mamoru;POR;S++'));
verificar('el dorsal y el salario no ensucian el nombre de Kazemaru', filas.includes('Kazemaru Ichirouta;DEF;S'));
verificar('Goenji se descarta entero por no traer tier', !filas.some((f) => f.startsWith('Goenji')));
verificar('Kabeyama (una sola palabra) no genera ninguna fila', !filas.some((f) => f.startsWith('Kabeyama')));
verificar('Kidou entra con GK normalizado a POR', filas.includes('Kidou Yuuto;POR;A+'));
verificar('solo las tres líneas válidas producen fila: exactamente 3', filas.length === 3);

// -- el módulo funciona igual cargado con require() que con <script> ------
verificar('exporta las cuatro funciones esperadas',
    typeof normalizarPosicion === 'function' && typeof normalizarTier === 'function'
    && typeof esRuidoNumerico === 'function' && typeof filasDesdeLineas === 'function');

console.log('');
if (fallos > 0) {
    console.log(fallos + ' comprobacion(es) fallida(s).');
    process.exit(1);
}
console.log('Todas las comprobaciones pasan.');
