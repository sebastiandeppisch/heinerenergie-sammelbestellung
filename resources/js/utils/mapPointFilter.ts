type Characteristic = Pick<App.Data.MapPointCharacteristicData, 'id' | 'name' | 'category_id' | 'category_name' | 'color' | 'icon_path'>;

export interface FilterablePoint {
    status: Pick<App.Data.MapPointStatusData, 'is_closed'> | null;
    characteristics: Array<Characteristic>;
}

export interface MapPointFilter {
    /** Hides points with a closed status. Points without status are never closed. */
    onlyCurrent: boolean;
    /** Points need any of them. Without any, all points are shown. */
    characteristicIds: Array<string>;
}

export interface CharacteristicGroup {
    categoryId: string;
    categoryName: string;
    characteristics: Array<Characteristic>;
}

export function isClosed(point: Pick<FilterablePoint, 'status'>): boolean {
    return point.status?.is_closed === true;
}

export function matchesFilter(point: FilterablePoint, filter: MapPointFilter): boolean {
    if (filter.onlyCurrent && isClosed(point)) {
        return false;
    }

    return (
        filter.characteristicIds.length === 0 || point.characteristics.some((characteristic) => filter.characteristicIds.includes(characteristic.id))
    );
}

export function filterPointsByCategory<T extends FilterablePoint>(
    pointsByCategory: Record<string, Array<T>>,
    filter: MapPointFilter,
): Record<string, Array<T>> {
    return Object.fromEntries(
        Object.entries(pointsByCategory).map(([categoryId, points]) => [categoryId, points.filter((point) => matchesFilter(point, filter))]),
    );
}

/** The characteristics the points have, grouped by the category offering them. */
export function characteristicGroups(points: Array<FilterablePoint>): Array<CharacteristicGroup> {
    const groups = new Map<string, CharacteristicGroup>();
    const characteristics = new Map(points.flatMap((point) => point.characteristics).map((characteristic) => [characteristic.id, characteristic]));
    const byName = (a: string, b: string) => a.localeCompare(b, 'de');

    for (const characteristic of characteristics.values()) {
        const group = groups.get(characteristic.category_id) ?? {
            categoryId: characteristic.category_id,
            categoryName: characteristic.category_name,
            characteristics: [],
        };
        group.characteristics.push(characteristic);
        groups.set(characteristic.category_id, group);
    }

    return [...groups.values()]
        .map((group) => ({ ...group, characteristics: group.characteristics.sort((a, b) => byName(a.name, b.name)) }))
        .sort((a, b) => byName(a.categoryName, b.categoryName));
}
