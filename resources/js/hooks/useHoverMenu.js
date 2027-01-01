import { useCallback, useEffect, useMemo, useRef, useState } from "react";

const DEFAULT_CLOSE_DELAY = 220;

/**
 * Opens an anchored menu on hover as well as on click.
 *
 * A menu opened by hover closes shortly after the pointer leaves both the
 * trigger and the menu, so the pointer can travel across the gap between them.
 * A menu opened by click keeps the normal MUI behaviour and stays open until
 * the user closes it.
 *
 * The returned slotProps make the menu non-modal to pointer events: MUI's
 * modal root normally covers the page, which makes a hovered trigger receive
 * mouseleave while the pointer is still on it and the menu opens and closes in
 * a loop. The trigger stays hoverable instead, while the menu paper still
 * receives pointer events. A document pointerdown listener closes the menu when
 * the user clicks outside it.
 */
export default function useHoverMenu({
    closeDelay = DEFAULT_CLOSE_DELAY,
    onClose,
} = {}) {
    const [anchorEl, setAnchorEl] = useState(null);
    const [openedByHover, setOpenedByHover] = useState(false);
    const closeTimer = useRef(null);
    const onCloseRef = useRef(onClose);
    onCloseRef.current = onClose;

    const clearCloseTimer = useCallback(() => {
        if (closeTimer.current) {
            clearTimeout(closeTimer.current);
            closeTimer.current = null;
        }
    }, []);

    const close = useCallback(() => {
        clearCloseTimer();
        setAnchorEl(null);
        setOpenedByHover(false);
        onCloseRef.current?.();
    }, [clearCloseTimer]);

    const openOnClick = useCallback(
        (anchor) => {
            clearCloseTimer();
            setAnchorEl(anchor);
            setOpenedByHover(false);
        },
        [clearCloseTimer]
    );

    const openOnHover = useCallback(
        (anchor) => {
            clearCloseTimer();
            setAnchorEl(anchor);
            setOpenedByHover(true);
        },
        [clearCloseTimer]
    );

    const scheduleClose = useCallback(() => {
        if (!openedByHover) {
            return;
        }

        clearCloseTimer();
        closeTimer.current = setTimeout(() => {
            closeTimer.current = null;
            setAnchorEl(null);
            setOpenedByHover(false);
            onCloseRef.current?.();
        }, closeDelay);
    }, [clearCloseTimer, closeDelay, openedByHover]);

    const cancelClose = useCallback(() => {
        clearCloseTimer();
    }, [clearCloseTimer]);

    useEffect(() => () => clearCloseTimer(), [clearCloseTimer]);

    useEffect(() => {
        if (!anchorEl) {
            return undefined;
        }

        const handlePointerDown = (event) => {
            if (anchorEl.contains(event.target)) {
                return;
            }

            if (
                event.target instanceof Element &&
                event.target.closest("[data-hover-menu]")
            ) {
                return;
            }

            close();
        };

        document.addEventListener("pointerdown", handlePointerDown, true);

        return () =>
            document.removeEventListener("pointerdown", handlePointerDown, true);
    }, [anchorEl, close]);

    const slotProps = useMemo(
        () => ({
            root: {
                sx: {
                    pointerEvents: "none",
                },
            },
            paper: {
                "data-hover-menu": "true",
                sx: {
                    pointerEvents: "auto",
                },
                onMouseEnter: cancelClose,
                onMouseLeave: scheduleClose,
            },
        }),
        [cancelClose, scheduleClose]
    );

    return {
        anchorEl,
        open: Boolean(anchorEl),
        openedByHover,
        openOnClick,
        openOnHover,
        close,
        scheduleClose,
        cancelClose,
        slotProps,
    };
}
