import { readFile, writeFile } from 'node:fs/promises';

const bundlePath = new URL('../public/admin-assets/tiptap-editor.js', import.meta.url);
const source = await readFile(bundlePath, 'utf8');
const lines = source.split(/\r?\n/);
const cleaned = lines.map((line, index) => {
    const trimmed = line.replace(/[\t ]+$/, '');
    if (trimmed !== line && !trimmed.endsWith('`')) {
        throw new Error(`Unexpected trailing whitespace in generated editor bundle at line ${index + 1}`);
    }
    return trimmed;
}).join('\n');

await writeFile(bundlePath, cleaned, 'utf8');
