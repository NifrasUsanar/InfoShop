import { useEffect, useLayoutEffect, useRef, useState } from "react";
import { Box } from "@mui/material";

/**
 * Fills the remaining viewport height for a DataGrid.
 *
 * The height is measured from where the table starts to the bottom of the
 * window, minus the space kept for the pagination or summary row below it.
 * This keeps the table flush with the viewport even when filters wrap or the
 * window is resized.
 */
export default function DataGridContainer({
    children,
    reserveBottom = 80,
    minHeight = 280,
    sx,
    ...props
}) {
    const ref = useRef(null);
    const [height, setHeight] = useState(null);

    const measure = () => {
        if (typeof window === "undefined" || !ref.current) {
            return;
        }

        const top = ref.current.getBoundingClientRect().top + window.scrollY;
        const available = Math.floor(window.innerHeight - top - reserveBottom);
        setHeight(Math.max(minHeight, available));
    };

    useLayoutEffect(() => {
        measure();
    });

    useEffect(() => {
        window.addEventListener("resize", measure);
        return () => window.removeEventListener("resize", measure);
    });

    return (
        <Box
            ref={ref}
            sx={[
                {
                    display: "grid",
                    gridTemplateColumns: "1fr",
                    width: "100%",
                    mt: 1,
                    height: height ? `${height}px` : "calc(100vh - 200px)",
                    minHeight: 0,
                },
                ...(Array.isArray(sx) ? sx : sx ? [sx] : []),
            ]}
            {...props}
        >
            {children}
        </Box>
    );
}
