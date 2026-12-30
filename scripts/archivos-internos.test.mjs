import assert from 'node:assert/strict';
import { test } from 'node:test';
import { archivosProhibidos } from './archivos-internos.mjs';

test('rechaza archivos internos', () => {
  const internos = [
    'CLAUDE.md',
    'apps/api/CLAUDE.md',
    'AGENTS.md',
    '.claude/a.md',
    '.agents/skills/a/SKILL.md',
    'docs/a.md',
    'Documentación/Avances/a.md',
    'Documentación/a.md'.normalize('NFD'),
    'prototipos/a.html',
    'plantillas/a.php',
    'backlog-jira.csv',
    'CAMBIOS.md',
    'README.md',
    '.env',
    'apps/api/.env',
    '.env.production',
  ];
  assert.deepEqual(archivosProhibidos(internos), internos);
});

test('acepta archivos del proyecto', () => {
  const permitidos = [
    'apps/api/.env.example',
    'core/auth/README.md',
    'package.json',
    'pos/docs.php',
  ];
  assert.deepEqual(archivosProhibidos(permitidos), []);
});
