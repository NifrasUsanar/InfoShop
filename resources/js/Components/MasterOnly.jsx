import { usePosMode } from '@/hooks/usePosMode';

/**
 * Renders its children only on a master installation.
 *
 * Wrap the buttons that change master-owned data - create, edit, delete -
 * so a client shows the data without offering to change it. The server
 * refuses those writes anyway; this keeps the pages honest about it.
 */
export default function MasterOnly({ children, fallback = null }) {
    const { isClient } = usePosMode();

    if (isClient) {
        return fallback;
    }

    return children;
}
