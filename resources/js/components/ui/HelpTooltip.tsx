import * as Tooltip from "@radix-ui/react-tooltip";
import { ReactNode } from "react";
import { useTapTooltip } from "@/components/ui/tooltip";

interface Props {
  text: string;
  children: ReactNode;
}

export default function HelpTooltip({ text, children }: Props) {
  // Con toque abre; si el contenido es un botón con acción, el toque ejecuta la acción
  const tap = useTapTooltip({ skipInteractive: true });
  return (
    <Tooltip.Provider delayDuration={200}>
      <Tooltip.Root {...tap.root}>
        <Tooltip.Trigger asChild {...tap.trigger}>
          {children}
        </Tooltip.Trigger>

        <Tooltip.Content
          side="top"
          align="center"
          collisionPadding={12}
          className="
            z-50
            max-w-[min(20rem,calc(100vw-24px))]
            bg-[#0A4E61]
            text-white
            text-xs
            px-3 py-2
            rounded-lg
            shadow-lg
          "
        >
          {text}
          <Tooltip.Arrow className="fill-[#0A4E61]" />
        </Tooltip.Content>
      </Tooltip.Root>
    </Tooltip.Provider>
  );
}
