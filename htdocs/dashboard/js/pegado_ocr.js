// dashboard/js/pegado_ocr.js
// Lógica pura de "líneas reconocidas por Tesseract -> filas Nombre;POS;TIER"
// para pegado.php. Vive en su propio fichero, sin nada de DOM ni de
// Tesseract.js, precisamente para poder probarla con un script de Node
// normal y corriente (dashboard/tests/test_pegado_ocr.js) — sin framework,
// sin npm, igual que _fuente/test-intl-equipos.js prueba lógica de la web
// pública. El fichero funciona igual cargado por <script> en el navegador
// (cuelga de window.PLPegadoOcr) que con require() en Node.

(function (definicion) {
    if (typeof module !== 'undefined' && module.exports) {
        module.exports = definicion();
    } else {
        window.PLPegadoOcr = definicion();
    }
})(function () {
    'use strict';

    // Sinónimos de posición: los códigos canónicos más las abreviaturas de
    // los diez idiomas (ver dashboard/i18n.php), para que una captura
    // tomada en cualquier idioma normalice al código que dominio.php
    // espera. No hace falta mantener esto sincronizado a mano con i18n.php:
    // si algún día cambian las siglas, lo peor que pasa es que esa palabra
    // concreta deja de reconocerse y la línea se descarta — nunca se cuela
    // nada mal etiquetado, porque el servidor vuelve a validar la posición
    // igual que con un pegado manual.
    var POSICIONES = {
        POR: 'POR', GK: 'POR', GR: 'POR', GB: 'POR', BR: 'POR', 'ВР': 'POR', 'ГОЛ': 'POR',
        DEF: 'DEF', DF: 'DEF', DIF: 'DEF', OBR: 'DEF', 'ЗАЩ': 'DEF', 'ОДБ': 'DEF',
        MED: 'MED', MF: 'MED', CEN: 'MED', MIL: 'MED', POM: 'MED', 'ПОЛ': 'MED', 'ВЕЗ': 'MED',
        ATA: 'ATA', FW: 'ATA', AV: 'ATA', ATT: 'ATA', NAP: 'ATA', 'НАП': 'ATA'
    };
    // Los diez tiers reales (dashboard/dominio.php, PL_TIERS_SEMILLA). Esto
    // es solo una ayuda para trocear el texto reconocido: la verdad la
    // decide igualmente plValidarAltaJugador() en el servidor al
    // previsualizar.
    var TIERS = ['S++', 'S+', 'S', 'A+', 'A', 'A-', 'B+', 'B', 'B-', 'C'];

    function normalizarPosicion(palabra) {
        return POSICIONES[String(palabra).trim().toUpperCase()] || null;
    }

    function normalizarTier(palabra) {
        var limpia = String(palabra).trim().toUpperCase().replace(/\s+/g, '');
        return TIERS.indexOf(limpia) !== -1 ? limpia : null;
    }

    // Dorsal, salario, edad... una columna numérica de más no es ni
    // posición ni tier: se descarta en vez de colarse dentro del nombre.
    function esRuidoNumerico(palabra) {
        return /^[0-9]+[€%mM]?$/.test(String(palabra).trim());
    }

    // Convierte las líneas que ya detecta Tesseract (agrupa palabras por su
    // propio análisis de maquetación de la imagen) en filas
    // "Nombre;POS;TIER". Una línea que no trae a la vez UNA posición Y UN
    // tier reconocibles se descarta entera: es la cabecera de la tabla, o
    // una columna que no interesa aquí — justo lo pedido: ignorar lo que no
    // sea nombre/posición/tier, no intentar adivinarlo.
    //
    // $lineas: [{ words: [{ text: 'Endou' }, { text: 'Mamoru' }, ...] }, ...]
    // — la misma forma que trae resultado.data.lines de Tesseract.js.
    function filasDesdeLineas(lineas) {
        var filas = [];
        for (var i = 0; i < lineas.length; i++) {
            var palabras = (lineas[i].words || [])
                .map(function (w) { return w.text; })
                .filter(function (t) { return String(t).trim() !== ''; });
            if (palabras.length < 2) { continue; }

            var tier = null, posicion = null, nombre = [];
            for (var j = 0; j < palabras.length; j++) {
                var p = palabras[j];
                if (esRuidoNumerico(p)) { continue; }
                if (!tier && normalizarTier(p)) { tier = normalizarTier(p); continue; }
                if (!posicion && normalizarPosicion(p)) { posicion = normalizarPosicion(p); continue; }
                nombre.push(p);
            }
            var nombreTexto = nombre.join(' ').trim();
            if (nombreTexto !== '' && posicion && tier) {
                filas.push(nombreTexto + ';' + posicion + ';' + tier);
            }
        }
        return filas;
    }

    return {
        normalizarPosicion: normalizarPosicion,
        normalizarTier: normalizarTier,
        esRuidoNumerico: esRuidoNumerico,
        filasDesdeLineas: filasDesdeLineas
    };
});
