export type GroupRole = App.Enums.GroupRole;

export const GROUP_ROLES: Array<{ value: GroupRole; label: string; description: string }> = [
    { value: 'admin', label: 'Admin', description: 'Verwaltet die Initiative, vergibt Rollen und darf alles, was die anderen Rollen dürfen.' },
    { value: 'advisor', label: 'Beratung', description: 'Sieht und bearbeitet Beratungen.' },
    { value: 'mapper', label: 'Karte', description: 'Pflegt Kartenpunkte, Kategorien und Einbettungen und sieht deren Kontaktdaten.' },
];

/** Admin includes all other roles. */
export function includesRole(roles: GroupRole[], role: GroupRole): boolean {
    return roles.includes('admin') || roles.includes(role);
}
