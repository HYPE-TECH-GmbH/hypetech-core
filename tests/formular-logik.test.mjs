// Formular-Logik: JS (assets/formular-logik.js) und PHP (includes/forms.php) gegen dieselben Fälle.
// `npm test` im Kern-Repo. Die PHP-Seite läuft im Docker-Container php:8.2-cli-alpine (wird übersprungen, wenn Docker fehlt).
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

const KERN = join(dirname(fileURLToPath(import.meta.url)), '..');
const daten = JSON.parse(readFileSync(join(KERN, 'tests/formular-logik.json'), 'utf8'));

// Datei so laden wie im Browser (klassisches Skript, kein Modul).
const ctx = vm.createContext({});
vm.runInContext(readFileSync(join(KERN, 'assets/formular-logik.js'), 'utf8'), ctx);
const L = ctx.hypetechFormLogik;
const plain = (x) => JSON.parse(JSON.stringify(x)); // Objekte aus dem vm-Kontext vergleichbar machen

test('JS: liste', () => {
	for (const f of daten.liste) assert.deepEqual(plain(L.liste(f.wert)), f.erwartet, JSON.stringify(f.wert));
});

test('JS: bedingung', () => {
	for (const f of daten.bedingungen) assert.equal(L.bedingung(f.wenn, f.werte), f.erwartet, f.titel);
});

test('JS: sichtbar', () => {
	for (const f of daten.sichtbar) {
		const ist = plain(L.sichtbar(daten.formular, f.werte));
		assert.deepEqual(ist.schritte, f.schritte, `${f.titel} – Schritte`);
		assert.deepEqual(ist.felder, f.felder, `${f.titel} – Felder`);
	}
});

test('PHP: gleiche Fälle + Normalisierung (Docker)', (t) => {
	const r = spawnSync('docker', ['run', '--rm', '-v', `${KERN}:/app:ro`, 'php:8.2-cli-alpine', 'php', '/app/tests/formular-logik.php'], {
		encoding: 'utf8',
		env: { ...process.env, MSYS_NO_PATHCONV: '1' },
	});
	if (r.error || (r.status !== 0 && !/PHP-Prüfungen/.test(r.stdout))) {
		t.skip(`Docker nicht verfügbar: ${r.error?.message || r.stderr.trim().split('\n').pop()}`);
		return;
	}
	assert.equal(r.status, 0, r.stdout + r.stderr);
});
