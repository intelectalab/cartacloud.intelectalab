import { execFileSync } from 'node:child_process';

const soloEnLaRaiz =
  /^(docs\/|Documentación\/|prototipos\/|plantillas\/|backlog-jira\.csv$|CAMBIOS\.md$|README\.md$)/i;
const enCualquierCarpeta =
  /(^|\/)(CLAUDE\.md$|AGENTS\.md$|\.claude\/|\.agents\/|\.env$|\.env\.(?!example$)[^/]+$)/i;

export function archivosProhibidos(rutas) {
  return rutas.filter((ruta) => {
    const normalizada = ruta.normalize('NFC');
    return soloEnLaRaiz.test(normalizada) || enCualquierCarpeta.test(normalizada);
  });
}

if (import.meta.main) {
  const rutas = execFileSync('git', ['ls-files', '-z'], { encoding: 'utf8' }).split('\0');
  const hallazgos = archivosProhibidos(rutas);
  if (hallazgos.length > 0) {
    console.error(`Estos archivos no deben subirse a git:\n${hallazgos.join('\n')}`);
    process.exitCode = 1;
  }
}
