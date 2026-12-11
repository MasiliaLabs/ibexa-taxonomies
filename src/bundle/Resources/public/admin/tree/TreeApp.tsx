import React, { useEffect, useMemo, useState } from 'react';

import { AdminProviders, Alert, Muted, Spinner } from '@masilia-admin-kit';

import { createApi } from './api';
import { TaxonomyTree } from './TaxonomyTree';
import { ancestorsOf, clampWidth, parentsOf, ROOT, WIDTH_COOKIE, widthFromCookie } from './treeModel';
import type { Seed } from './useEntries';
import { t } from './messages';
import type { TreeConfig } from './types';

/**
 * The taxonomy tree of a page: loads the top level and the way to the entry the page shows, in the language chosen, then draws the tree.
 * The language switch refetches everything (the names are in the language); the width of the tree is dragged and kept in a cookie.
 */
export function TreeApp({ config }: { config: TreeConfig }): React.ReactElement {
    const api = useMemo(() => createApi((input, init) => window.fetch(input, init), t('tree.failed'), config.api), [config.api]);
    const [language, setLanguage] = useState(config.language);
    const [seed, setSeed] = useState<Seed | null>(null);
    const [expanded, setExpanded] = useState<string[]>([]);
    const [failed, setFailed] = useState(false);
    const [width, setWidth] = useState<number | null>(() => widthFromCookie(document.cookie));

    useEffect(() => {
        let cancelled = false;
        setSeed(null);
        void (async () => {
            const root = await api.root(config.taxonomy, language);
            const way = config.current > 0 ? await api.subtree(config.taxonomy, [config.current], language) : null;
            if (cancelled) {
                return;
            }
            if (!root.ok) {
                setFailed(true);

                return;
            }
            const levels = way !== null && way.ok ? way.data.levels : {};
            const parents = parentsOf(levels);
            setExpanded([...ancestorsOf(config.current, parents), ...(config.current > 0 && (levels[String(config.current)] ?? []).length > 0 ? [config.current] : [])].map(String));
            setSeed({ root: root.data, levels: { ...levels, [ROOT]: root.data.nodes } });
        })();

        return () => {
            cancelled = true;
        };
    }, [api, config.taxonomy, config.current, language]);

    const resize = (event: React.PointerEvent<HTMLDivElement>): void => {
        const frame = event.currentTarget.parentElement;
        if (frame === null) {
            return;
        }
        const start = event.clientX;
        const from = frame.getBoundingClientRect().width;
        const rtl = getComputedStyle(frame).direction === 'rtl';
        const move = (next: PointerEvent): void => setWidth(clampWidth(from + (rtl ? start - next.clientX : next.clientX - start)));
        const stop = (): void => {
            window.removeEventListener('pointermove', move);
            window.removeEventListener('pointerup', stop);
            document.cookie = `${WIDTH_COOKIE}=${Math.round(frame.getBoundingClientRect().width)}; path=/; max-age=31536000; SameSite=Lax`;
        };
        window.addEventListener('pointermove', move);
        window.addEventListener('pointerup', stop);
    };

    let body: React.ReactElement;
    if (failed) {
        body = <Alert type="error" title={t('tree.load_failed')} />;
    } else if (seed === null) {
        body = <p role="status"><Muted><Spinner label={t('tree.loading')} /> {t('tree.loading')}</Muted></p>;
    } else {
        body = <TaxonomyTree key={language} api={api} config={config} seed={seed} language={language} expanded={expanded} />;
    }

    return (
        <AdminProviders t={t} className="masilia-taxonomy-react">
            <div className="masilia-taxonomy-frame" style={width === null ? undefined : { width }}>
                <div className="masilia-taxonomy-frame__head">
                    <h2 className="masilia-taxonomy-frame__title">{config.label}</h2>
                    {config.languages.length > 1 ? (
                        <select className="ibexa-input ibexa-input--select form-control masilia-taxonomy-frame__language" aria-label={t('tree.language')} value={language} onChange={(event) => setLanguage(event.target.value)}>
                            {config.languages.map((item) => <option key={item.code} value={item.code}>{item.name}</option>)}
                        </select>
                    ) : null}
                </div>
                {body}
                <div className="masilia-taxonomy-frame__resize" role="separator" aria-orientation="vertical" aria-label={t('tree.resize')} onPointerDown={resize} />
            </div>
        </AdminProviders>
    );
}
