/**
 * Cédula como la guarda el servidor (RN-06): solo dígitos y sin ceros a la izquierda. Sirve para
 * no repetir la verificación de la misma cédula escrita distinto y para copiarla (RF-REF-10).
 */
export function normalizarCedula(valor: string): string {
    return valor.replace(/\D/g, '').replace(/^0+/, '');
}

/** RF-REF-04: se verifica al salir del campo con 3 dígitos o más y si no es la última verificada. */
export function debeVerificar(valor: string, ultima: string | null): boolean {
    const cedula = normalizarCedula(valor);

    return cedula.length >= 3 && cedula !== ultima;
}
