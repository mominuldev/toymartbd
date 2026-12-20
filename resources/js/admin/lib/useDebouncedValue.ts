import { useEffect, useState } from 'react';

/**
 * `value`, settled: it changes only after `ms` without a newer value (search boxes, live
 * previews). One hook for the whole admin (AUDIT F-8); each caller keeps its own delay.
 */
export function useDebouncedValue<T>(value: T, ms: number): T {
    const [debounced, setDebounced] = useState(value);
    useEffect(() => {
        const id = window.setTimeout(() => setDebounced(value), ms);
        return () => window.clearTimeout(id);
    }, [value, ms]);
    return debounced;
}
