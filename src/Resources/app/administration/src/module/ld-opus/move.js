/**
 * Props für `ldd-move` bzw. `ldd-station-actions :move` (DESIGN.md 7.51) aus der Ordo-Position (Vertrag 0.31.1, `ordoPositionId`).
 * null = kein Knopf: der Auftrag liegt nicht hier, hat keine Ordo-Position (Ersatz) oder darf nur angesehen werden.
 */
export function moveProps(positionId, number, canWork) {
    return canWork && positionId ? { positionIds: [positionId], labels: { [positionId]: number } } : null;
}
