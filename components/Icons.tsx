// Ícones desenhados (traço 2px, herdam a cor do texto). Regra de design: nada de emoji no lugar de ícone.
type P = { size?: number; className?: string };
const base = (size: number, className = "icon") => ({
  className, width: size, height: size, viewBox: "0 0 24 24", fill: "none", stroke: "currentColor",
  strokeWidth: 2, strokeLinecap: "round" as const, strokeLinejoin: "round" as const, "aria-hidden": true,
});

/** Marca do Código SMD BR: chip visto de cima. */
export function LogoMark({ size = 32 }: { size?: number }) {
  return (
    <svg className="logo-mark" width={size} height={size} viewBox="0 0 32 32" aria-hidden="true">
      <rect x="1" y="1" width="30" height="30" rx="8" fill="var(--brand)" />
      <rect x="9.5" y="10.5" width="13" height="11" rx="2" fill="none" stroke="#fff" strokeWidth="2" />
      <path d="M13 10.5V7M19 10.5V7M16 21.5V25" stroke="#fff" strokeWidth="2" strokeLinecap="round" />
      <circle cx="13" cy="14" r="1.2" fill="#fff" />
    </svg>
  );
}
export function IconSun({ size = 18, className }: P) {
  return <svg {...base(size, className)}><circle cx="12" cy="12" r="4" /><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" /></svg>;
}
export function IconMoon({ size = 18, className }: P) {
  return <svg {...base(size, className)}><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z" /></svg>;
}
export function IconAuto({ size = 18, className }: P) {
  return <svg {...base(size, className)}><rect x="3" y="4" width="18" height="13" rx="2" /><path d="M8 21h8M12 17v4" /></svg>;
}
export function IconMessage({ size = 18, className }: P) {
  return <svg {...base(size, className)}><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20.5l1.4-4.9A8 8 0 1 1 21 12z" /><path d="M8.5 12h.01M12 12h.01M15.5 12h.01" /></svg>;
}
export function IconLock({ size = 16, className }: P) {
  return <svg {...base(size, className)}><rect x="4" y="11" width="16" height="10" rx="2" /><path d="M8 11V7a4 4 0 0 1 8 0v4" /></svg>;
}
export function IconArrow({ size = 16, className }: P) {
  return <svg {...base(size, className)}><path d="M7 17L17 7M8 7h9v9" /></svg>;
}
export function IconSearch({ size = 20, className }: P) {
  return <svg {...base(size, className)}><circle cx="11" cy="11" r="7" /><path d="M20 20l-4-4" /></svg>;
}
