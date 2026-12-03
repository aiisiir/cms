// Copies the built Jodit editor (public/admin/vendor/jodit) and the Lucide icon sprite (public/admin/vendor/lucide)
// from node_modules into public/ (self-hosted: no CDN).
// Usage: npm install && npm run editor:install   (then commit public/admin/vendor/jodit)
import { cpSync, existsSync, mkdirSync } from 'node:fs';

const source = 'node_modules/jodit/es2021';
const target = 'public/admin/vendor/jodit';

if (!existsSync(source)) {
    console.error('Run "npm install" first.');
    process.exit(1);
}

mkdirSync(target, { recursive: true });
const script = existsSync(`${source}/jodit.fat.min.js`) ? 'jodit.fat.min.js' : 'jodit.min.js'; // fat = all plugins in one file
cpSync(`${source}/${script}`, `${target}/jodit.min.js`);
cpSync(`${source}/jodit.min.css`, `${target}/jodit.min.css`);
cpSync('node_modules/jodit/LICENSE.txt', `${target}/LICENSE.txt`);
if (script === 'jodit.min.js' && existsSync(`${source}/plugins`)) {
    cpSync(`${source}/plugins`, `${target}/plugins`, { recursive: true });
}

// Lucide (ISC licence): one SVG sprite, drawn by <x-admin.icon> with <use href="/admin/vendor/lucide/sprite.svg#name">.
const icons = 'node_modules/lucide-static';
if (!existsSync(`${icons}/sprite.svg`)) {
    console.error('lucide-static has no sprite.svg: run "npm install" first.');
    process.exit(1);
}
mkdirSync('public/admin/vendor/lucide', { recursive: true });
cpSync(`${icons}/sprite.svg`, 'public/admin/vendor/lucide/sprite.svg');
cpSync(`${icons}/LICENSE`, 'public/admin/vendor/lucide/LICENSE');
console.log('Lucide sprite copied to public/admin/vendor/lucide.');
console.log(`Jodit copied to ${target} (${script}).`);
