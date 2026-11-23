import type { NextConfig } from "next";

// Export estático: o cPanel serve só arquivos (Apache), sem Node.
const config: NextConfig = {
  output: "export",
  trailingSlash: true,
  images: { unoptimized: true },
  poweredByHeader: false,
};

export default config;
