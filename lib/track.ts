// Envia eventos anônimos (sem IP, sem cookie) para public/api/evento.php.
export function track(data: Record<string, string | number | boolean>) {
  try {
    const body = JSON.stringify(data);
    if (navigator.sendBeacon) navigator.sendBeacon("/api/evento.php", new Blob([body], { type: "application/json" }));
    else fetch("/api/evento.php", { method: "POST", body, keepalive: true, headers: { "Content-Type": "application/json" } });
  } catch {
    /* sem rede: ignora */
  }
}
