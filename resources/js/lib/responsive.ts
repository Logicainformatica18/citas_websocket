/**
 * Tablas de administración con scroll horizontal dentro de su contenedor: la primera columna queda fija a la
 * izquierda. Fondo opaco para que las filas no se vean por debajo al desplazar. Se agrega al className del <table>.
 */
export const stickyFirstCol = [
    '[&_th:first-child]:sticky [&_th:first-child]:left-0 [&_th:first-child]:z-[1]',
    '[&_td:first-child]:sticky [&_td:first-child]:left-0 [&_td:first-child]:z-[1]',
    '[&_td:first-child]:bg-white dark:[&_td:first-child]:bg-gray-900',
    // cabecera celeste del módulo (en modo oscuro, el celeste al 20 % sobre el fondo oscuro)
    '[&_th:first-child]:bg-[#1CBCE8] dark:[&_th:first-child]:bg-[#123b48]',
    '[&_td:first-child]:shadow-[1px_0_0_rgba(0,0,0,0.06)] [&_th:first-child]:shadow-[1px_0_0_rgba(0,0,0,0.06)]',
    // mantiene el resaltado de fila al pasar el mouse
    '[&_tr:hover>td:first-child]:bg-[#E7F9FD] dark:[&_tr:hover>td:first-child]:bg-[#16323d]',
].join(' ');

/**
 * Amplía el área de toque de enlaces de texto e íconos pequeños solo en pantallas táctiles (pointer: coarse),
 * con un ::after transparente: el aspecto no cambia y en escritorio no hay ningún efecto.
 */
export const tapArea = "relative pointer-coarse:after:absolute pointer-coarse:after:-inset-x-3 pointer-coarse:after:-inset-y-4 pointer-coarse:after:content-['']";

/** Igual, con más margen para checkboxes nativos (13 px): se pone en el <label> que envuelve al input. */
export const tapAreaCheckbox = "relative inline-flex align-middle pointer-coarse:after:absolute pointer-coarse:after:-inset-4 pointer-coarse:after:content-['']";

/** Como stickyFirstCol, para tablas con cabecera gris clara. */
export const stickyFirstColGray = stickyFirstCol
    .replace('[&_th:first-child]:bg-[#1CBCE8] dark:[&_th:first-child]:bg-[#123b48]', '[&_th:first-child]:bg-gray-100 dark:[&_th:first-child]:bg-gray-800');
