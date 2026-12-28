import { usePage } from '@inertiajs/react';

/**
 * The POS mode of this installation.
 *
 * A "master" owns its data. A "client" mirrors a master: it shows the
 * master's products, charges, settings, users, purchases, expenses and
 * collections, but it may not change them - so their edit buttons are
 * hidden and the server refuses the writes.
 *
 * Two things a client does create: sales, and the contacts that go with
 * them - a walk-in customer of a sale.
 */
export function usePosMode() {
    const page = usePage();

    const posMode = page.props.posMode ?? 'master';
    const posConfigured = page.props.posConfigured ?? true;
    const masterOnlySections = page.props.posMasterOnlySections ?? [];

    return {
        posMode,
        posConfigured,
        masterOnlySections,
        isClient: posMode === 'client',
        isMaster: posMode !== 'client',
        // Is this section one only a master has? A client does not show it
        // in its navigation - on the master itself every section is there.
        isMasterOnly: (section) => posMode === 'client' && masterOnlySections.includes(section),
    };
}

export default usePosMode;
