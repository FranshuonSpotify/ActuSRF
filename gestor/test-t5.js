/* Formato de la Temporada 5. Uso: node gestor/test-t5.js (no necesita datos reales). */
'use strict';
const assert = require('assert');
global.window = {};
require('./js/core.js');
const C = global.window.SFG.core;
const ok = (m) => console.log('  ok  ' + m);

/* -- T5: conferencias, europa y Fútbol Frontier de 13 ------------------ */
{
  const nom = Array.from({length:13}, (_, i) => 'Club' + (i + 1));
  const conf = C.repartirConferencias(nom, 7);
  assert.strictEqual(conf.A.length, 7); assert.strictEqual(conf.B.length, 6);
  // cada bombo de 2 aporta uno a cada conferencia
  for (let k = 0; k < 6; k++) assert.strictEqual(new Set([conf.A[k], conf.B[k]]).size, 2);
  const cal = (l) => C.generarCalendarioConferencia(l, {semilla: 3});
  const partidosDe = (cal(conf.A)), pB = cal(conf.B);
  const cuenta = (ms, n) => ms.filter(m => m.local === n || m.visitante === n).length;
  assert.ok(conf.A.every(n => cuenta(partidosDe, n) === 12), 'A: 12 partidos por club');
  assert.ok(conf.B.every(n => cuenta(pB, n) === 10), 'B: 10 partidos por club');
  const A = conf.A, B = conf.B;
  const po = C.generarPlayoffT5(A, B, 15, 100);
  assert.deepStrictEqual([po[0].local, po[0].visitante, po[1].local, po[1].visitante], [A[0], B[1], B[0], A[1]]);
  assert.deepStrictEqual([po[2].origen_local, po[2].origen_visitante], [100, 101]);
  const to = C.generarTorneoT5(A, B, 15);
  assert.deepStrictEqual([to[0].local, to[0].visitante], [A[2], B[3]]);
  const cf = C.generarConferenceT5([...A.slice(4), ...B.slice(4)].map((n, i) => ({nombre: n, pts: 10 - i, gf: 5, gc: 5})), 15);
  assert.strictEqual(cf.length, 4); assert.strictEqual(cf[0].fase, 'RONDA 1 (PREVIA)');
  assert.strictEqual(cf[1].origen_visitante, 0); assert.deepStrictEqual([cf[3].origen_local, cf[3].origen_visitante], [1, 2]);
  const gr = C.repartirGruposFF(nom, 1);
  assert.deepStrictEqual(['A','B','C','D'].map(g => gr[g].length), [4, 3, 3, 3]);
  const ff = C.generarFutbolFrontierT5(gr);
  assert.deepStrictEqual(ff.avisos, []);
  assert.strictEqual(ff.partidos.filter(p => p.fase === 'FASE DE GRUPOS').length, 6 + 3 + 3 + 3);
  assert.strictEqual(ff.partidos.length, 15 + 4 + 2 + 1);
  assert.ok(C.generarFutbolFrontierT5({A: [], B: [], C: [], D: []}).avisos.length);
  ok('T5: conferencias 7/6, calendarios 12/10, play-off, torneo, conference y copa 4-3-3-3');
}


/* -- sorteo con estrellas, derbis y huecos fijos ----------------------- */
{
  const nom = Array.from({length:13}, (_, i) => 'Club' + (i + 1));
  const estrellas = {}; nom.forEach((n, i) => { estrellas[n] = i < 4 ? 5 : i < 8 ? 3 : 1; });
  const derbis = [['Club1','Club2','local'], ['Club3','Club4','competitivo'], ['Club5','Club6','historico']];
  const junto = (g, a, b) => g.some(x => x.includes(a) && x.includes(b));
  const conf = C.sorteoEquilibrado(nom, [7,6], {estrellas, derbis, sorteo:'conferencia', fijos:{Club9:1}, semilla:4});
  assert.deepStrictEqual(conf.grupos.map(g => g.length), [7,6]);
  assert.ok(conf.grupos[1].includes('Club9'), 'respeta el fijado');
  assert.strictEqual(conf.rotas.length, 0);
  assert.ok(!junto(conf.grupos,'Club3','Club4'));
  // sin derbis que lo impidan, los de 5 estrellas van mitad y mitad
  const libre = C.sorteoEquilibrado(nom, [7,6], {estrellas, semilla:4});
  const cinco = libre.grupos.map(g => g.filter(n => estrellas[n] === 5).length);
  assert.deepStrictEqual(cinco, [2,2], 'los 5 estrellas se reparten');
  const copa = C.sorteoEquilibrado(nom, [4,3,3,3], {estrellas, derbis, sorteo:'copa', semilla:4});
  assert.strictEqual(copa.rotas.length, 0);
  assert.ok(junto(copa.grupos,'Club1','Club2') && !junto(copa.grupos,'Club3','Club4') && !junto(copa.grupos,'Club5','Club6'));
  const mal = C.sorteoEquilibrado(nom, [7,6], {derbis:[['Club1','Club2','competitivo']], fijos:{Club1:0, Club2:0}, semilla:1});
  assert.strictEqual(mal.rotas.length, 1, 'avisa de la regla imposible');
  const cruzado = C.sorteoEquilibrado(nom, [7,6], {derbis, fijos:{Club1:0, Club2:1, Club5:0, Club6:1}, semilla:1});
  assert.strictEqual(cruzado.rotas.length, 0, 'local e historico valen entre conferencias');
  ok('sorteo equilibrado: estrellas, derbis y fijos');
}
