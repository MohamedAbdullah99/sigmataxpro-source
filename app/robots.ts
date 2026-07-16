import type { MetadataRoute } from "next";

export const dynamic = "force-static";

export default function robots(): MetadataRoute.Robots {
  const isProduction = process.env.NEXT_PUBLIC_ENV === "production";

  return {
    rules: {
      userAgent: "*",
      ...(isProduction ? { allow: "/" } : { disallow: "/" }),
    },
    sitemap: isProduction
      ? "https://sigmataxpro.com/sitemap.xml"
      : "https://new.sigmataxpro.com/sitemap.xml",
  };
}
