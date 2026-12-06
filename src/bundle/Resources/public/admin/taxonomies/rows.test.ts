import assert from 'node:assert/strict';
import { test } from 'node:test';

import { canMoveTo, dragId, editAddress, newAddress, dropId, entryOfDrag, nameOf, parentOptions, placeOfDrop, slugify, subtreeIds, visibleEntries } from './rows.ts';
import type { EntryDto } from './types.ts';

function entry(id: number, identifier: string, parentId: number | null, level: number, name = identifier): EntryDto {
    return { id, identifier, names: { 'eng-GB': name }, mainLanguage: 'eng-GB', parentId, level, icon: null, color: null, usages: 0 };
}

const tree = [entry(1, 'a', null, 1, 'Alpha'), entry(2, 'a1', 1, 2, 'Child'), entry(3, 'a11', 2, 3, 'Grandchild'), entry(4, 'b', null, 1, 'Bravo')];

test('the name falls back to the main language, then the identifier', () => {
    assert.equal(nameOf(tree[0], 'fre-FR'), 'Alpha');
    assert.equal(nameOf({ ...tree[0], names: {} }, 'fre-FR'), 'a');
});

test('the subtree is the entry and all below it', () => {
    assert.deepEqual([...subtreeIds(tree, 1)].sort(), [1, 2, 3]);
    assert.deepEqual([...subtreeIds(tree, 4)], [4]);
});

test('a search keeps the ancestors of a match', () => {
    assert.deepEqual(visibleEntries(tree, 'grand', 'eng-GB').map((e) => e.id), [1, 2, 3]);
    assert.deepEqual(visibleEntries(tree, '', 'eng-GB').length, 4);
    assert.deepEqual(visibleEntries(tree, 'zzz', 'eng-GB'), []);
});

test('an entry cannot move into itself or below itself', () => {
    assert.deepEqual(parentOptions(tree, 1, 'eng-GB').map((o) => o.value), ['4']);
    assert.deepEqual(parentOptions(tree, null, 'eng-GB').length, 4);
    assert.equal(parentOptions(tree, 4, 'eng-GB')[2].label, '— — Grandchild');
});

test('a name makes an identifier', () => {
    assert.equal(slugify('  Énergie & Climat '), 'energie-climat');
});

test('a drop is refused on the entry itself, below it, or where it already is', () => {
    assert.equal(canMoveTo(tree, 1, 1), false);
    assert.equal(canMoveTo(tree, 1, 3), false);
    assert.equal(canMoveTo(tree, 2, 1), false);
    assert.equal(canMoveTo(tree, 1, null), false);
    assert.equal(canMoveTo(tree, 3, 4), true);
    assert.equal(canMoveTo(tree, 2, null), true);
});

test('drag and drop ids read back', () => {
    assert.equal(entryOfDrag(dragId(7)), 7);
    assert.equal(entryOfDrag('into-7'), null);
    assert.equal(placeOfDrop(dropId(7)), 7);
    assert.equal(placeOfDrop(dropId(null)), null);
    assert.equal(placeOfDrop('entry-7'), undefined);
});

test('the create address carries the parent, the edit address carries the id', () => {
    assert.equal(newAddress('/taxonomies/tags/new', null), '/taxonomies/tags/new');
    assert.equal(newAddress('/taxonomies/tags/new', 7), '/taxonomies/tags/new?parent=7');
    assert.equal(editAddress('/taxonomies/entries/0/edit', 12), '/taxonomies/entries/12/edit');
});
