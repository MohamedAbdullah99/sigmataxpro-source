type Props = React.ImgHTMLAttributes<HTMLImageElement> & {
  mediaSizes?: Record<string, { width: number | null; height: number | null }>;
};

function resolveSize(src: string | undefined, mediaSizes: Props["mediaSizes"], width: string | number | undefined, height: string | number | undefined): { width: number | undefined; height: number | undefined } {
  const w = typeof width === "string" ? parseInt(width) : width;
  const h = typeof height === "string" ? parseInt(height) : height;
  if (w != null && h != null) return { width: w, height: h };
  if (typeof src !== "string" || !mediaSizes) return { width: undefined, height: undefined };
  const hit = mediaSizes[src];
  if (hit) return { width: hit.width ?? undefined, height: hit.height ?? undefined };
  const filename = src.split("/").pop()?.split("?")[0] || "";
  const sf = mediaSizes[filename];
  return { width: sf?.width ?? undefined, height: sf?.height ?? undefined };
}

export default function Image({ src, alt = "", mediaSizes, width, height, loading, fetchPriority, sizes, ...rest }: Props) {
  const resolved = resolveSize(typeof src === "string" ? src : undefined, mediaSizes, width, height);
  if (!src) return null;
  return (
    <img
      src={src}
      alt={alt}
      decoding="async"
      loading={fetchPriority === "high" ? "eager" : loading || "lazy"}
      fetchPriority={fetchPriority}
      sizes={sizes}
      width={resolved.width}
      height={resolved.height}
      {...rest}
    />
  );
}