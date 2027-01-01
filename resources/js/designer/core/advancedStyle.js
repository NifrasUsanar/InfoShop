function numericValue(value, fallback) {
    if (value === "" || value === null || value === undefined) return fallback;
    const parsed = Number(value);
    return Number.isFinite(parsed) ? parsed : fallback;
}

function hasNumeric(style, key) {
    return style[key] !== undefined && style[key] !== "";
}

/**
 * Converts the shared Advanced inspector style keys into CSS properties
 * understood by every document renderer.
 */
export function advancedStyle(style = {}) {
    const result = {};

    if (hasNumeric(style, "width")) {
        result.width = `${Math.max(0, numericValue(style.width, 0))}px`;
    }
    if (hasNumeric(style, "max_width")) {
        result.maxWidth = `${Math.max(0, numericValue(style.max_width, 0))}px`;
    }
    if (hasNumeric(style, "min_height")) {
        result.minHeight = `${Math.max(0, numericValue(style.min_height, 0))}px`;
    }
    if (hasNumeric(style, "opacity")) {
        result.opacity = Math.min(100, Math.max(0, numericValue(style.opacity, 100))) / 100;
    }
    if (style.box_shadow_enabled) {
        const x = numericValue(style.box_shadow_x, 0);
        const y = numericValue(style.box_shadow_y, 2);
        const blur = Math.max(0, numericValue(style.box_shadow_blur, 8));
        const spread = numericValue(style.box_shadow_spread, 0);
        const color = style.box_shadow_color || "#000000";
        result.boxShadow = `${x}px ${y}px ${blur}px ${spread}px ${color}`;
    }
    if (style.background_image && String(style.background_image).trim() !== "") {
        result.backgroundImage = `url("${String(style.background_image).replace(/"/g, '\\"')}")`;
        result.backgroundSize = style.background_size || "cover";
        result.backgroundPosition = style.background_position || "center";
        result.backgroundRepeat = "no-repeat";
    }

    return result;
}
