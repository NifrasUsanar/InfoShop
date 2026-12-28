import { useCallback, useState } from 'react';

/**
 * useState that is remembered in localStorage (JSON encoded).
 *
 * Falls back to `defaultValue` when storage is unavailable or holds invalid
 * data, and keeps working in memory if writing fails (private mode / quota).
 *
 * Usage:
 *   const [layout, setLayout] = useLocalStorage('pos_layout', 'grid');
 */
export function useLocalStorage(key, defaultValue) {
    const [value, setValue] = useState(() => {
        try {
            const stored = window.localStorage.getItem(key);
            return stored === null ? defaultValue : JSON.parse(stored);
        } catch {
            return defaultValue;
        }
    });

    const setStoredValue = useCallback((nextValue) => {
        setValue((prev) => {
            const resolved = typeof nextValue === 'function' ? nextValue(prev) : nextValue;
            try {
                window.localStorage.setItem(key, JSON.stringify(resolved));
            } catch {
                // Storage unavailable - keep the value in memory only
            }
            return resolved;
        });
    }, [key]);

    return [value, setStoredValue];
}

export default useLocalStorage;
