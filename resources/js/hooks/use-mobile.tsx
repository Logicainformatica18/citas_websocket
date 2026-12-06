import { useEffect, useState } from 'react';

// Celular y tablet vertical: menú lateral como panel con botón hamburguesa (hasta 1023 px)
const MOBILE_BREAKPOINT = 1024;
// Tablet horizontal: menú colapsado a íconos (1024–1279 px); desde 1280 px, menú completo
const DESKTOP_BREAKPOINT = 1280;

function useMediaQuery(query: string, fallback = false) {
    const [matches, setMatches] = useState<boolean>(() =>
        typeof window === 'undefined' ? fallback : window.matchMedia(query).matches,
    );

    useEffect(() => {
        const mql = window.matchMedia(query);
        const onChange = () => setMatches(mql.matches);
        mql.addEventListener('change', onChange);
        onChange();
        return () => mql.removeEventListener('change', onChange);
    }, [query]);

    return matches;
}

export function useIsMobile() {
    return useMediaQuery(`(max-width: ${MOBILE_BREAKPOINT - 1}px)`);
}

export function useIsTablet() {
    return useMediaQuery(`(min-width: ${MOBILE_BREAKPOINT}px) and (max-width: ${DESKTOP_BREAKPOINT - 1}px)`);
}

/** Pantallas angostas (celular, < 640 px): leyendas debajo, ejes abreviados. */
export function useIsNarrow() {
    return useMediaQuery('(max-width: 639px)');
}
