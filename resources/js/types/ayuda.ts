// RF-SIS-11: props de la pantalla Ayuda.
export type SeccionAyuda = {
    titulo: string;
    texto: string | null;
    pasos: string[];
};

export type Ayuda = {
    intro: string;
    secciones: SeccionAyuda[];
};
