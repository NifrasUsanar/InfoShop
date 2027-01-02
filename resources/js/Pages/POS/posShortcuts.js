export const POS_SHORTCUTS = {
    browse: "F2",
    cash: "F3",
    payments: "F4",
};

export const hasOpenDialog = () => {
    if (typeof document === "undefined") return false;

    return Boolean(
        document.querySelector(
            '[role="dialog"], [role="alertdialog"], .swal2-container'
        )
    );
};

export const isPosShortcut = (event, key) =>
    !event.repeat &&
    !event.ctrlKey &&
    !event.altKey &&
    !event.metaKey &&
    event.key === key;

export const focusPosSearch = () => {
    if (typeof document === "undefined") return;

    window.setTimeout(() => {
        const input = document.getElementById("searchBox");
        if (!input) return;
        input.focus();
        input.select?.();
    }, 0);
};
