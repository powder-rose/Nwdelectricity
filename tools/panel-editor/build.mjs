import { build } from 'esbuild';
import { fileURLToPath } from 'node:url';
import { basename, dirname, resolve } from 'node:path';
const here = dirname(fileURLToPath(import.meta.url));
const check = process.argv.includes('--check');
const result = await build({
  entryPoints: process.argv.includes('--editor-only') ? {editor: resolve(here,'src/main.tsx')} : { editor: resolve(here,'src/main.tsx'), documents: resolve(here,'src/public/documents.ts') },
  outdir: resolve(here,'../../redaktsiya/assets'),
  write: !check,
  bundle: true, minify: true, format: 'esm', target: 'es2020',
  supported: { 'template-literal': false },
  jsx: 'automatic', alias: {'@':resolve(here,'src')},
  define: {'process.env.NODE_ENV':'"production"'},
  legalComments: 'eof', charset: 'utf8',
});
// The quality gate must not overwrite committed or locally modified assets.
if (check) {
  const expected = process.argv.includes('--editor-only')
    ? ['editor.js', 'editor.css'] : ['editor.js', 'editor.css', 'documents.js', 'documents.css'];
  const present = new Set(result.outputFiles.map(file => basename(file.path)));
  if (!expected.every(name => present.has(name))) {
    throw new Error('Editor build is missing an expected entry point');
  }
  if (result.outputFiles.some(file => !file.contents.length)) {
    throw new Error('Editor build produced an empty asset');
  }
  console.log('EDITOR_BUILD_CHECK_OK');
}
