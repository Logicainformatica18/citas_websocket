import axios from "axios";
import Swal from "sweetalert2";
import { useState } from "react";
import { Save, X } from "lucide-react";
import { type Prompt } from "./shared";
import { Info, btnPrimary, btnSecondary, muted } from "./ui";

export const RECLASSIFY_NOTE =
    "Los cambios se aplican solo a lo que se clasifique desde que actives la versión. Lo ya clasificado no cambia: para reclasificar lo anterior con la nueva versión, usa la opción «Reclasificar con esta versión» que ejecuta el equipo técnico (ver Detalles técnicos).";

/** Editor de un borrador nuevo a partir de un texto. Guarda y devuelve la lista de prompts actualizada. */
export default function PromptEditor({ kind, initial, models, onSaved, onCancel }: {
    kind: "offers" | "trends"; initial: { body: string; model: string }; models: string[];
    onSaved: (prompts: Prompt[], id: number) => void; onCancel: () => void;
}) {
    const [body, setBody] = useState(initial.body);
    const [note, setNote] = useState("");
    const [saving, setSaving] = useState(false);
    const model = models.includes(initial.model) ? initial.model : models[0];

    const save = async () => {
        if (!note.trim()) {
            Swal.fire({ icon: "info", title: "Falta la nota", text: "Escribe en una línea qué cambiaste y por qué: así el historial se entiende." });
            return;
        }
        const ok = await Swal.fire({
            icon: "warning", title: "Guardar como borrador",
            html: `<p>El borrador <b>no se usa</b> hasta que lo actives. Antes, pruébalo en «Probar versión».</p><p style="margin-top:8px">${RECLASSIFY_NOTE}</p>`,
            showCancelButton: true, confirmButtonText: "Guardar borrador", cancelButtonText: "Seguir editando", confirmButtonColor: "#2dd4bf",
        });
        if (!ok.isConfirmed) return;
        setSaving(true);
        try {
            const { data } = await axios.post("/ai-classification/prompts", { kind, body, model, note });
            Swal.fire({ icon: "success", title: "Borrador guardado", timer: 1800, showConfirmButton: false });
            onSaved(data.prompts, data.id);
        } catch (e: any) {
            Swal.fire({ icon: "error", title: "No se pudo guardar", text: e.response?.data?.message ?? e.message });
        } finally { setSaving(false); }
    };

    return (
        <div className="space-y-3">
            <label className="block space-y-1">
                <span className="inline-flex items-center gap-1 text-sm font-semibold">¿Qué cambias y por qué?
                    <Info text="Una línea que se verá en el historial de versiones. Ejemplo: «Los instructores de SAP cuentan como TI»." /></span>
                <input value={note} onChange={(e) => setNote(e.target.value)} maxLength={500} placeholder="Ejemplo: los técnicos de campo de telecomunicaciones son de TI"
                    className="w-full rounded-xl border bg-white px-3 py-2 text-sm dark:bg-[#0A2540] dark:border-[#1E3A4A]" />
            </label>
            <label className="block space-y-1">
                <span className="text-sm font-semibold">Instrucciones para la IA</span>
                <textarea value={body} onChange={(e) => setBody(e.target.value)} rows={22}
                    className="w-full rounded-xl border bg-white p-3 text-sm leading-relaxed dark:bg-[#0A2540] dark:border-[#1E3A4A]" />
            </label>
            <p className={`text-xs ${muted}`}>Cambia las reglas o los ejemplos. No cambies la última parte («SALIDA»): es el formato en que responde la IA y el sistema lo necesita tal cual.</p>
            <div className="flex flex-wrap gap-2">
                <button onClick={save} disabled={saving} className={btnPrimary}><Save className="h-4 w-4" />Guardar borrador</button>
                <button onClick={onCancel} className={btnSecondary}><X className="h-4 w-4" />Cancelar</button>
            </div>
        </div>
    );
}
