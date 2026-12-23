import { characteristicGroups, filterPointsByCategory, type FilterablePoint } from '@/utils/mapPointFilter';
import { describe, expect, it } from 'vitest';

const measure = (id: string, name: string, category_id: string, category_name: string) => ({
    id,
    name,
    category_id,
    category_name,
    color: null,
    icon_path: null,
});

const battery = measure('battery', 'Speicher', 'solar', 'Solar');
const gate = measure('gate', 'Igeltor', 'garden', 'Garten');
const deadwood = measure('deadwood', 'Totholz', 'garden', 'Garten');

const pointsByCategory: Record<string, Array<FilterablePoint & { id: string }>> = {
    solar: [
        { id: 'running', status: { is_closed: false }, characteristics: [battery] },
        { id: 'closed', status: { is_closed: true }, characteristics: [battery] },
    ],
    garden: [
        { id: 'plain', status: null, characteristics: [] },
        { id: 'wild', status: null, characteristics: [deadwood, gate] },
    ],
};

function shownIds(onlyCurrent: boolean, characteristicIds: Array<string>): Array<string> {
    return Object.values(filterPointsByCategory(pointsByCategory, { onlyCurrent, characteristicIds }))
        .flat()
        .map((point) => point.id);
}

describe('filterPointsByCategory', () => {
    it('shows all points without a filter', () => {
        expect(shownIds(false, [])).toEqual(['running', 'closed', 'plain', 'wild']);
    });

    it('hides only points with a closed status, not those without status', () => {
        expect(shownIds(true, [])).toEqual(['running', 'plain', 'wild']);
    });

    it('shows points with any of the checked characteristics', () => {
        expect(shownIds(false, ['battery', 'gate'])).toEqual(['running', 'closed', 'wild']);
        expect(shownIds(true, ['battery'])).toEqual(['running']);
    });
});

describe('characteristicGroups', () => {
    it('lists each characteristic once, grouped by its category and sorted by name', () => {
        const groups = characteristicGroups(Object.values(pointsByCategory).flat());

        expect(groups.map((group) => [group.categoryName, group.characteristics.map((characteristic) => characteristic.name)])).toEqual([
            ['Garten', ['Igeltor', 'Totholz']],
            ['Solar', ['Speicher']],
        ]);
    });
});
