// Test-only resolver: lets extensionless relative imports (the webpack/TypeScript convention) load .ts files in Node, and maps the
// Encore alias "@masilia-admin-kit" to the sources of the kit (the sibling package of the monorepo, or MASILIA_ADMIN_KIT): a module
// of the kit (`@masilia-admin-kit/lib`, `/testing`) is a folder with an index.ts.
import { existsSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const ALIAS = '@masilia-admin-kit';
const kit = process.env.MASILIA_ADMIN_KIT
    ?? path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../../../../../../../ibexa-admin-kit/src/bundle/Resources/public/admin');

export async function resolve(specifier, context, nextResolve) {
    if (specifier === ALIAS || specifier.startsWith(`${ALIAS}/`)) {
        const base = path.join(kit, specifier.slice(ALIAS.length));
        const file = [`${base}.ts`, path.join(base, 'index.ts')].find((candidate) => existsSync(candidate));

        return nextResolve(pathToFileURL(file ?? `${base}.ts`).href, context);
    }
    try {
        return await nextResolve(specifier, context);
    } catch (error) {
        const hasExtension = /\.[cm]?[jt]sx?$/.test(specifier);
        if (['ERR_MODULE_NOT_FOUND', 'ERR_UNSUPPORTED_DIR_IMPORT'].includes(error?.code) && specifier.startsWith('.') && !hasExtension) {
            try {
                return await nextResolve(`${specifier}.ts`, context);
            } catch {
                return nextResolve(`${specifier.replace(/\/$/, '')}/index.ts`, context);
            }
        }
        throw error;
    }
}
