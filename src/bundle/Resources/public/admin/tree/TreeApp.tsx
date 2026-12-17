import React, { useEffect, useMemo, useState } from 'react';

import { AdminProviders, Alert, DropdownField, Muted, Spinner } from '@masilia-admin-kit';

import { createApi } from './api';
import { TaxonomyTree } from './TaxonomyTree';
import { TreeHeader } from './TreeShell';
import { ancestorsOf, clampWidth, COLLAPSED_KEY, collapsedFromStorage, defaultScope, parentsOf, ROOT, WIDTH_COOKIE, widthFromCookie } from './treeModel';
import type { Seed } from './useEntries';
import { t } from './messages';
import type { SiteOption, TreeConfig } from './types';

/**
 * The taxonomy tree of a page: loads the top level and the way to the entry the page shows, in the language chosen, then draws the tree.
 * The language switch refetches everything (the names are in the language); so does the site switch, shown when the user may read the
 * entries of several sites; the width of the tree is dragged and kept in a cookie.
 */
export function TreeApp({ config }: { config: TreeConfig }): React.ReactElement {
    const [scope, setScope] = useState(config.scope ?? '');
    const [sites, setSites] = useState<SiteOption[]>([]);
    const api = useMemo(() => createApi((input, init) => window.fetch(input, init), t('tree.failed'), config.api, scope), [config.api, scope]);
    const [language, setLanguage] = useState(config.language);
    const [seed, setSeed] = useState<Seed | null>(null);
    const [expanded, setExpanded] = useState<string[]>([]);
    const [failed, setFailed] = useState(false);
    const [width, setWidth] = useState<number | null>(() => widthFromCookie(document.cookie));
    const [collapsed, setCollapsed] = useState<boolean>(() => {
        try {
            return collapsedFromStorage(window.localStorage.getItem(COLLAPSED_KEY));
        } catch {
            return false;
        }
    });

    const toggle = (): void => {
        const next = !collapsed;
        setCollapsed(next);
        try {
            window.localStorage.setItem(COLLAPSED_KEY, next ? '1' : '0');
        } catch {
            // storage is off: the panel simply opens again on the next page
        }
    };

    useEffect(() => {
        let cancelled = false;
        setSeed(null);
        void (async () => {
            const root = await api.root(config.taxonomy, language);
            if (cancelled) {
                return;
            }
            if (!root.ok) {
                setFailed(true);

                return;
            }
            setSites(root.data.sites);
            const first = scope === '' ? defaultScope(root.data.sites, config.scope) : scope;
            if (first !== scope) {
                // A taxonomy with sites is shown one site at a time: the page's, or the first the user may read.
                setScope(first);

                return;
            }
            // The entry of the page is opened only in the site it is in.
            const way = config.current > 0 && (config.scope ?? '') === scope ? await api.subtree(config.taxonomy, [config.current], language) : null;
            if (cancelled) {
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
    }, [api, scope, config.taxonomy, config.current, config.scope, language]);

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

    const header = (
        <TreeHeader label={config.label} collapsed={false} onToggle={toggle} collapseLabel={t('tree.panel.collapse')} expandLabel={t('tree.panel.expand')} />
    );
    // The switches of language and site, under the search (the tree draws them there once it is loaded).
    const controls = (
        <>
            {config.languages.length > 1 ? (
                <div className="masilia-taxonomy-frame__language">
                    <DropdownField label={t('tree.language')} hideLabel value={language} options={config.languages.map((item) => ({ value: item.code, label: item.name }))} onChange={setLanguage} />
                </div>
            ) : null}
            {sites.length > 1 ? (
                <div className="masilia-taxonomy-frame__language">
                    <DropdownField label={t('tree.site')} hideLabel value={scope} options={sites.map((item) => ({ value: item.scope, label: item.label }))} onChange={setScope} />
                </div>
            ) : null}
        </>
    );

    if (collapsed) {
        return (
            <AdminProviders t={t} className="masilia-taxonomy-react">
                <div className="masilia-taxonomy-frame masilia-taxonomy-frame--collapsed">
                    <TreeHeader label={config.label} collapsed onToggle={toggle} collapseLabel={t('tree.panel.collapse')} expandLabel={t('tree.panel.expand')} />
                </div>
            </AdminProviders>
        );
    }

    let body: React.ReactElement;
    if (failed) {
        body = <>{header}{controls}<Alert type="error" title={t('tree.load_failed')} /></>;
    } else if (seed === null) {
        body = <>{header}{controls}<p role="status"><Muted><Spinner label={t('tree.loading')} /> {t('tree.loading')}</Muted></p></>;
    } else {
        body = <TaxonomyTree key={`${language}:${scope}`} api={api} config={config} seed={seed} language={language} expanded={expanded} scope={scope} controls={controls} onCollapse={toggle} />;
    }

    return (
        <AdminProviders t={t} className="masilia-taxonomy-react">
            <div className="masilia-taxonomy-frame" style={width === null ? undefined : { width }}>
                {body}
                <div className="masilia-taxonomy-frame__resize" role="separator" aria-orientation="vertical" aria-label={t('tree.resize')} onPointerDown={resize} />
            </div>
        </AdminProviders>
    );
}
