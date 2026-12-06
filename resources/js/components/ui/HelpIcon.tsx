import * as Tooltip from "@radix-ui/react-tooltip";
import { Info } from "lucide-react";
import { useTapTooltip } from "@/components/ui/tooltip";
import { useEffect, useState } from "react";

interface Props {
  text: string;
  pulseKey?: string;
}

const PULSE_DURATION = 30 * 60 * 1000; // 30 min

export default function HelpIcon({ text, pulseKey }: Props) {
  const [shouldPulse, setShouldPulse] = useState(false);
  const tap = useTapTooltip();

  useEffect(() => {
    if (!pulseKey || typeof window === "undefined") return;

    const storageKey = `helpPulse_${pulseKey}`;
    const now = Date.now();
    const storedTime = window.localStorage.getItem(storageKey);

    if (!storedTime) {
      window.localStorage.setItem(storageKey, now.toString());
      setShouldPulse(true);
      return;
    }

    const elapsed = now - parseInt(storedTime, 10);

    if (elapsed < PULSE_DURATION) {
      setShouldPulse(true);
    } else {
      setShouldPulse(false);
    }
  }, [pulseKey]);

  return (
    <Tooltip.Provider delayDuration={200}>
      <Tooltip.Root {...tap.root}>
        <Tooltip.Trigger asChild {...tap.trigger}>
          {/* span con rol de botón (puede estar dentro de otro botón o enlace); abre con toque y con teclado.
              El área táctil crece con ::after sin cambiar el tamaño visible */}
          <span
            role="button"
            tabIndex={0}
            aria-label={text}
            data-touch-exempt
            className={`
              relative after:absolute after:-inset-3 after:content-['']
              inline-flex items-center justify-center shrink-0
              w-5 h-5
              rounded-full
              bg-[#D5F3FB]
              text-[#0A4E61]
              hover:bg-[#1CBCE8]
              hover:text-white
              transition
              cursor-help
              opacity-80 hover:opacity-100
              ${shouldPulse ? "animate-bounce" : ""}
            `}
          >
            <Info size={12} />
          </span>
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
