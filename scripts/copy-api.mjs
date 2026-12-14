import { cpSync, rmSync } from 'node:fs';

rmSync('dist/api', { recursive: true, force: true });
// data files and tests stay out of the build; only data/.htaccess goes along
cpSync('api', 'dist/api', {
  recursive: true,
  filter: (s) => { const p = s.replace(/\\/g, '/'); return !(p.includes('api/data/') && !p.endsWith('.htaccess')) && !p.endsWith('tests.php') && !p.includes('api/tests'); },
});
