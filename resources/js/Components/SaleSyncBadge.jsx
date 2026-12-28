import React from 'react';
import { Chip, Tooltip } from '@mui/material';
import CheckCircleIcon from '@mui/icons-material/CheckCircle';
import CloudUploadIcon from '@mui/icons-material/CloudUpload';
import ErrorOutlineIcon from '@mui/icons-material/ErrorOutlined';

import { usePosMode } from '@/hooks/usePosMode';

/**
 * Whether the master has a sale yet.
 *
 * A counter sells while the master may be out of reach. The cashier has to
 * see at a glance whether a sale is already in the master's books or still
 * on its way up - and when the master refused it, why.
 *
 * The three states:
 *
 *  - synced:   the master has it.
 *  - waiting:  the counter made it and the master has not taken it yet.
 *  - refused:  the master said no, and said why.
 *
 * A master owns its sales, so there is nothing to show there.
 *
 * A sale only waits when the counter made it: a sale carries a sync id from
 * the moment it is written on a counter. A sale without one is the master's
 * own - the counter holds a copy of it, or it is an old sale from before the
 * counter synced at all - and the master has it by definition. That is the
 * same rule the sync page counts its waiting list by, so the two never
 * disagree.
 */
export default function SaleSyncBadge({ sale, size = 'small' }) {
    const { isClient } = usePosMode();

    if (!isClient || !sale) {
        return null;
    }

    // The master refused it, and said why.
    if (sale.sync_state === 'failed') {
        return (
            <Tooltip title={sale.sync_error || 'The master did not take this sale.'}>
                <Chip
                    size={size}
                    color="error"
                    variant="outlined"
                    icon={<ErrorOutlineIcon />}
                    label="Refused"
                />
            </Tooltip>
        );
    }

    // The counter made it and the master has not taken it yet. This is the
    // same rule the sync page counts its waiting list by, so the two never
    // disagree.
    if (sale.sync_id && !sale.synced_at) {
        return (
            <Tooltip title="This sale is still on its way to the master.">
                <Chip
                    size={size}
                    color="warning"
                    variant="outlined"
                    icon={<CloudUploadIcon />}
                    label="Waiting"
                />
            </Tooltip>
        );
    }

    // The master has it: the counter pushed it and the master took it, or
    // the sale is the master's own and the counter only holds a copy of it.
    return (
        <Tooltip title="The master has this sale.">
            <Chip
                size={size}
                color="success"
                variant="outlined"
                icon={<CheckCircleIcon />}
                label="Synced"
            />
        </Tooltip>
    );
}
