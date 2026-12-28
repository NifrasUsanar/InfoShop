import React, { useCallback, useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { Badge, Box, CircularProgress, IconButton, Tooltip } from '@mui/material';
import SyncIcon from '@mui/icons-material/Sync';
import CloudOffIcon from '@mui/icons-material/CloudOff';
import axios from 'axios';
import Swal from 'sweetalert2';

import { usePosMode } from '@/hooks/usePosMode';

/**
 * How often the counter asks the master how things stand, in milliseconds.
 *
 * The icon has to tell the truth. A cashier who has just sold something
 * wants to know at once whether the master has it - not what the icon said
 * when the page was loaded.
 */
const REFRESH_EVERY = 15000;

/**
 * The state of the replication, in the top bar of the POS.
 *
 * A single sync icon keeps the bar quiet: the badge counts what is still
 * waiting (or what the master refused), and clicking it starts a sync by
 * hand so the cashier does not have to wait for the next round.
 */
export default function SyncStatusBar({ sx }) {
    const { isClient } = usePosMode();
    const page = usePage();

    const [status, setStatus] = useState(page.props.posSync ?? null);
    const [busy, setBusy] = useState(false);

    /**
     * Ask the counter what it knows about the replication.
     */
    const refresh = useCallback(async () => {
        try {
            const response = await axios.get('/pos-sync/status');

            setStatus(response.data.data ?? null);
        } catch (error) {
            // The counter keeps the answer it had: a master that cannot be
            // reached right now does not change what the icon said a
            // moment ago.
        }
    }, []);

    // The icon asks again and again, and again the moment the cashier comes
    // back to the window - the counter may have been selling all along.
    useEffect(() => {
        if (!isClient) {
            return;
        }

        const timer = setInterval(refresh, REFRESH_EVERY);

        window.addEventListener('focus', refresh);

        return () => {
            clearInterval(timer);
            window.removeEventListener('focus', refresh);
        };
    }, [isClient, refresh]);

    if (!isClient) {
        return null;
    }

    const configured = Boolean(status?.configured);

    const pending =
        (status?.pending_sales ?? 0) +
        (status?.pending_contacts ?? 0) +
        (status?.pending_cash_logs ?? 0);

    const failed = status?.failed_sales ?? 0;

    const badgeCount = failed > 0 ? failed : pending;
    const badgeColor = failed > 0 ? 'error' : 'warning';

    const syncNow = async () => {
        setBusy(true);

        try {
            const response = await axios.post('/pos-sync/sync');

            setStatus(response.data.sync ?? null);

            const pulled = response.data.data?.pull?.counts ?? {};
            const pushed = response.data.data?.push;

            Swal.fire({
                title:
                    `Synced. ${Object.values(pulled).reduce((a, b) => a + (b || 0), 0)} received, ` +
                    `${(pushed?.sales?.pushed ?? 0) +
                        (pushed?.contacts?.pushed ?? 0) +
                        (pushed?.cash_logs?.pushed ?? 0)} sent.`,
                icon: 'success',
                timer: 2500,
                timerProgressBar: true,
                showConfirmButton: false,
                toast: true,
                position: 'bottom-start',
            });
        } catch (error) {
            Swal.fire({
                title:
                    error.response?.data?.data?.pull?.error ??
                    error.response?.data?.data?.push?.error ??
                    'The master could not be reached.',
                icon: 'error',
                timer: 4000,
                timerProgressBar: true,
                showConfirmButton: false,
                toast: true,
                position: 'bottom-start',
            });
        } finally {
            setBusy(false);
        }
    };

    const tooltip = !configured
        ? 'No master configured'
        : status?.last_error
            ? `Last round failed: ${status.last_error}`
            : failed > 0
                ? `${failed} refused${pending > 0 ? `, ${pending} waiting` : ''} — click to sync now`
                : pending > 0
                    ? `${pending} waiting — click to sync now`
                    : status?.last_pull
                        ? `Synced · Last pulled ${new Date(status.last_pull).toLocaleString()} — click to sync now`
                        : 'Not synced yet — click to sync now';

    const ariaLabel = !configured
        ? 'No master configured'
        : busy
            ? 'Syncing'
            : failed > 0
                ? `Sync now — ${failed} refused`
                : pending > 0
                    ? `Sync now — ${pending} waiting`
                    : 'Sync now';

    return (
        <Box sx={{ display: 'flex', alignItems: 'center', ml: 'auto', ...sx }}>
            <Tooltip title={tooltip}>
                <span style={{ display: 'inline-flex' }}>
                    <IconButton
                        color="inherit"
                        onClick={syncNow}
                        disabled={busy || !configured}
                        aria-label={ariaLabel}
                        sx={{
                            p: '10px',
                            color: 'inherit',
                        }}
                    >
                        <Badge
                            badgeContent={badgeCount}
                            color={badgeColor}
                            invisible={badgeCount === 0}
                            overlap="circular"
                            sx={{
                                '& .MuiBadge-badge': {
                                    fontSize: '0.65rem',
                                    minWidth: 16,
                                    height: 16,
                                    padding: '0 4px',
                                },
                            }}
                        >
                            {busy ? (
                                <CircularProgress size={22} color="inherit" />
                            ) : configured ? (
                                <SyncIcon sx={{ fontSize: 28 }} />
                            ) : (
                                <CloudOffIcon sx={{ fontSize: 28 }} />
                            )}
                        </Badge>
                    </IconButton>
                </span>
            </Tooltip>
        </Box>
    );
}
