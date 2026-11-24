import type { MetadataRoute } from "next";
import { abs } from "@/lib/site";

export const dynamic = "force-static";

export default function robots(): MetadataRoute.Robots {
  return {
    rules: [{ userAgent: "*", allow: "/", disallow: ["/buscar/", "/api/"] }],
    sitemap: [abs("/sitemap.xml"), abs("/sitemap-codigos.xml")],
  };
}
