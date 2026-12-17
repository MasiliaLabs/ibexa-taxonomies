import assert from 'node:assert/strict';
import { test } from 'node:test';

import { ancestorsOf, clampWidth, collapsedFromStorage, defaultScope, dropsIntoItself, fill, moveRequestFor, parentsOf, ROOT, searchTerm, typeIconName, widthFromCookie } from './treeModel.ts';
import type { NodeDto } from './types.ts';

const children = (map: Record<string, string[]>) => (id: string): string[] => map[id] ?? [];

test('dropped on an item, the entries go under it; on the root, to the top level', () => {
    assert.deepEqual(moveRequestFor([5, 6], { itemId: '3' }, children({})), { ids: [5, 6], parentId: 3 });
    assert.deepEqual(moveRequestFor([5], { itemId: ROOT }, children({})), { ids: [5], parentId: null });
});

test('dropped between two items, they go before the one that follows', () => {
    const request = moveRequestFor([9], { itemId: '3', insertionIndex: 1 }, children({ 3: ['4', '5', '6'] }));
    assert.deepEqual(request, { ids: [9], parentId: 3, siblingId: 5, position: 'prev' });
});

test('the dragged entries are counted out of the siblings (the library counts after they left)', () => {
    // 4 5 6 under 3, 4 is dragged to the index 1 of what is left (5 6): before 6
    const request = moveRequestFor([4], { itemId: '3', insertionIndex: 1 }, children({ 3: ['4', '5', '6'] }));
    assert.deepEqual(request, { ids: [4], parentId: 3, siblingId: 6, position: 'prev' });
});

test('dropped at the end, they go after the last sibling, in reverse so that the order they were dragged in is kept', () => {
    const request = moveRequestFor([8, 9], { itemId: ROOT, insertionIndex: 5 }, children({ root: ['1', '2'] }));
    assert.deepEqual(request, { ids: [9, 8], parentId: null, siblingId: 2, position: 'next' });
});

test('dropped between the items of an empty level, they go under that level', () => {
    assert.deepEqual(moveRequestFor([8], { itemId: '3', insertionIndex: 0 }, children({})), { ids: [8], parentId: 3 });
});

test('an entry cannot be dropped on itself or under itself', () => {
    const parents = new Map<number, number | null>([[1, null], [2, 1], [3, 2], [4, null]]);
    assert.equal(dropsIntoItself([1], '3', parents), true);
    assert.equal(dropsIntoItself([2], '2', parents), true);
    assert.equal(dropsIntoItself([3], '1', parents), false);
    assert.equal(dropsIntoItself([1], '4', parents), false);
    assert.equal(dropsIntoItself([1], ROOT, parents), false);
});

test('a search needs two characters', () => {
    assert.equal(searchTerm(' a '), null);
    assert.equal(searchTerm(' ab '), 'ab');
});

test('the ancestors to open and the parents of the levels the server sent', () => {
    const node = (id: number, parentId: number | null): NodeDto => ({ id, identifier: `e${id}`, name: `E${id}`, names: {}, mainLanguage: 'eng-GB', parentId, level: 1, hidden: false, childCount: 0, locationId: id * 10 });
    const parents = parentsOf({ root: [node(1, null)], 1: [node(2, 1)], 2: [node(3, 2)] });
    assert.deepEqual(ancestorsOf(3, parents), [1, 2]);
    assert.deepEqual(ancestorsOf(1, parents), []);
});

test('placeholders of an address are filled', () => {
    assert.equal(fill('/c/__CONTENT__/full/1/__LOCATION__', { content: 3, location: 30 }), '/c/3/full/1/30');
});

test('the width of the tree is read from the cookie and kept between the limits', () => {
    assert.equal(widthFromCookie('a=1; masilia_taxonomy_tree_width=400; b=2'), 400);
    assert.equal(widthFromCookie('masilia_taxonomy_tree_width=9999'), 640);
    assert.equal(widthFromCookie('other=1'), null);
    assert.equal(clampWidth(10), 220);
});

test('the tree opens on the site of the page when the user may read it, else on the first site they may read', () => {
    const sites = [{ scope: 'site_a' }, { scope: 'site_b' }];
    assert.equal(defaultScope(sites, 'site_b'), 'site_b');
    assert.equal(defaultScope(sites, 'site_c'), 'site_a', 'a site the user may not read is not chosen');
    assert.equal(defaultScope(sites, null), 'site_a');
    assert.equal(defaultScope([], 'site_b'), '', 'a taxonomy without sites has none');
});

test('the panel is folded only when the stored value says so', () => {
    assert.equal(collapsedFromStorage('1'), true);
    assert.equal(collapsedFromStorage('0'), false);
    assert.equal(collapsedFromStorage(null), false);
    assert.equal(collapsedFromStorage(undefined), false);
});

test('the icon of a content type is the name in the address Ibexa gives, else the fallback', () => {
    const lookup = (id: string): string | null => (id === 'folder' ? '/bundles/ibexaadminui/img/ibexa-icons.svg#folder' : id === 'broken' ? '/x.svg' : null);
    assert.equal(typeIconName('folder', 'file', lookup), 'folder');
    assert.equal(typeIconName('taxonomy_entry_topics', 'file', lookup), 'file', 'an unknown type has the fallback');
    assert.equal(typeIconName('broken', 'file', lookup), 'file', 'an address without a name has the fallback');
    assert.equal(typeIconName('folder', 'file'), 'file', 'without Ibexa\'s helper (a test, a page without it) the fallback');
});
