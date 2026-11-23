"use client";
import { useState } from "react";
import { type Decoded, decodeCapacitor, decodeResistor, formatFarads, formatOhms } from "@/lib/calc";

export default function Calculator({ kind }: { kind: "resistor" | "capacitor" }) {
  const [code, setCode] = useState(kind === "resistor" ? "103" : "104");
  const r: (Decoded & { voltage?: string }) | null = kind === "resistor" ? decodeResistor(code) : decodeCapacitor(code);
  const value = r ? (kind === "resistor" ? formatOhms(r.value) : formatFarads(r.value)) : null;
  return (
    <div className="card">
      <label htmlFor="code">Código impresso</label>
      <div className="search">
        <input
          id="code"
          value={code}
          onChange={(e) => setCode(e.target.value)}
          placeholder={kind === "resistor" ? "Ex.: 103, 4R7, 01C" : "Ex.: 104, 106C"}
          autoComplete="off"
          spellCheck={false}
          maxLength={8}
        />
      </div>
      <div aria-live="polite" style={{ marginTop: 14 }}>
        {r ? (
          <>
            <div className="out">{value}</div>
            <p className="small" style={{ margin: "6px 0 0" }}>
              Formato: <b>{r.format}</b>
              {r.tolerance && <> · tolerância {r.tolerance}</>}
              {r.voltage && <> · tensão {r.voltage}</>}
            </p>
            <p className="small muted">{r.explain}</p>
          </>
        ) : (
          <p className="muted">{code.trim() ? "Código não reconhecido. Confira os formatos abaixo." : "Digite o código."}</p>
        )}
      </div>
    </div>
  );
}
