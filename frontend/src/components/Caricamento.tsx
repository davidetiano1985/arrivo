/**
 * Schermata di caricamento usata dalle pagine che leggono dati dal backend PHP.
 * variant="dark" per l'area admin, "light" per le pagine pubbliche.
 */
export default function Caricamento({
  variant = 'light',
  testo = 'Caricamento…',
  pieno = true,
}: {
  variant?: 'light' | 'dark'
  testo?: string
  /** true = occupa tutta l'altezza dello schermo */
  pieno?: boolean
}) {
  const dark = variant === 'dark'
  return (
    <div
      className={`flex w-full items-center justify-center ${pieno ? 'min-h-[60vh]' : 'py-16'} ${
        dark ? 'text-white/50' : 'text-black/45'
      }`}
      role="status"
      aria-live="polite"
    >
      <span
        className={`mr-3 inline-block h-5 w-5 animate-spin rounded-full border-2 ${
          dark ? 'border-white/15 border-t-[#ff6b00]' : 'border-black/10 border-t-[#ff6b00]'
        }`}
      />
      <span className="text-sm font-bold">{testo}</span>
    </div>
  )
}
