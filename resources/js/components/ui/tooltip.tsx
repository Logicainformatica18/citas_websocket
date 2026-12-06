import * as React from "react"
import * as TooltipPrimitive from "@radix-ui/react-tooltip"

import { cn } from "@/lib/utils"

function TooltipProvider({
  delayDuration = 0,
  ...props
}: React.ComponentProps<typeof TooltipPrimitive.Provider>) {
  return (
    <TooltipPrimitive.Provider
      data-slot="tooltip-provider"
      delayDuration={delayDuration}
      {...props}
    />
  )
}

function Tooltip({
  ...props
}: React.ComponentProps<typeof TooltipPrimitive.Root>) {
  return (
    <TooltipProvider>
      <TooltipPrimitive.Root data-slot="tooltip" {...props} />
    </TooltipProvider>
  )
}

function TooltipTrigger({
  ...props
}: React.ComponentProps<typeof TooltipPrimitive.Trigger>) {
  return <TooltipPrimitive.Trigger data-slot="tooltip-trigger" {...props} />
}

function TooltipContent({
  className,
  sideOffset = 4,
  children,
  ...props
}: React.ComponentProps<typeof TooltipPrimitive.Content>) {
  return (
    <TooltipPrimitive.Portal>
      <TooltipPrimitive.Content
        data-slot="tooltip-content"
        sideOffset={sideOffset}
        className={cn(
          "bg-primary text-primary-foreground animate-in fade-in-0 zoom-in-95 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=closed]:zoom-out-95 data-[side=bottom]:slide-in-from-top-2 data-[side=left]:slide-in-from-right-2 data-[side=right]:slide-in-from-left-2 data-[side=top]:slide-in-from-bottom-2 z-50 max-w-sm rounded-md px-3 py-1.5 text-xs",
          className
        )}
        {...props}
      >
        {children}
        <TooltipPrimitive.Arrow className="bg-primary fill-primary z-50 size-2.5 translate-y-[calc(-50%_-_2px)] rotate-45 rounded-[2px]" />
      </TooltipPrimitive.Content>
    </TooltipPrimitive.Portal>
  )
}

/**
 * Tooltips que también abren con toque (celular y tablet), sin cambiar el hover del escritorio.
 * Uso: const tap = useTapTooltip(); <Tooltip {...tap.root}><TooltipTrigger asChild {...tap.trigger}>…
 * Un toque abre o cierra; tocar fuera lo cierra (Radix). Con skipInteractive, si el disparador es un botón o
 * enlace con acción propia, el toque ejecuta esa acción y no abre el tooltip.
 */
function useTapTooltip({ skipInteractive = false }: { skipInteractive?: boolean } = {}) {
  const [open, setOpen] = React.useState(false)
  const touch = React.useRef(false)

  return {
    root: { open, onOpenChange: setOpen },
    trigger: {
      onPointerDown: (e: React.PointerEvent) => {
        touch.current = e.pointerType !== "mouse"
      },
      // Solo el foco con teclado abre el tooltip (no el foco automático al abrir un modal)
      onFocus: (e: React.FocusEvent) => {
        if (!(e.currentTarget as Element).matches(":focus-visible")) e.preventDefault()
      },
      onClick: (e: React.MouseEvent) => {
        if (!touch.current) return
        const hit = (e.target as Element).closest("a, button, input, select, textarea, [role=button], [role=link]")
        if (skipInteractive && hit && (e.currentTarget as Element).contains(hit)) return
        e.preventDefault() // evita que Radix lo cierre en el mismo toque
        e.stopPropagation() // el ⓘ dentro de una tarjeta clicable no abre la tarjeta
        setOpen((o) => !o)
      },
    },
  }
}

export { Tooltip, TooltipTrigger, TooltipContent, TooltipProvider, useTapTooltip }
