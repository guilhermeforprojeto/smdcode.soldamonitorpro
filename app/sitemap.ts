import type { MetadataRoute } from "next";
import { getCodes } from "@/lib/data";
import { abs } from "@/lib/site";

export const dynamic = "force-static";

export default function sitemap(): MetadataRoute.Sitemap {
  const now = new Date().toISOString().slice(0, 10);
  const pages = ["/", "/identificar/", "/codigo-smd/", "/diodo-smd/", "/transistor-smd/", "/calculadora-resistor-smd/", "/calculadora-capacitor-smd/", "/pro/", "/sobre/", "/privacidade/", "/termos/"];
  return [
    ...pages.map((p) => ({ url: abs(p), lastModified: now })),
    ...getCodes().map((c) => ({ url: abs(`/codigo-smd/${c.slug}/`), lastModified: c.verified_at })),
  ];
}
