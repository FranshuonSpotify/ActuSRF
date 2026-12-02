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

