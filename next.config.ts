import type { NextConfig } from "next";

const nextConfig: NextConfig = {
  output: "export",
  trailingSlash: true,
  staticPageGenerationTimeout: 180,

};

export default nextConfig;
