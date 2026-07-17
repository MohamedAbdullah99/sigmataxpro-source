type Props = React.ImgHTMLAttributes<HTMLImageElement> & {
  mediaSizes?: Record<string, { width: number | null; height: number | null }>;
};

function resolveSize(src: string | undefined, mediaSizes: Props["mediaSizes"], width: number | undefined, height: number | undefined): { width: number | undefined; height: number | undefined } {
  if (width != null && height != null) return { width, height };
  if (typeof src !== "string" || !mediaSizes) return { width: undefined, height: undefined };
  const hit = mediaSizes[src];
  if (hit) return { width: hit.width ?? undefined, height: hit.height ?? undefined };
  const filename = src.split("/").pop()?.split("?")[0] || "";
  const sf = mediaSizes[filename];
  return { width: sf?.width ?? undefined, height: sf?.height ?? undefined };
}

export default function Image({ src, alt = "", mediaSizes, width, height, loading, fetchPriority, sizes, ...rest }: Props) {
  const resolved = resolveSize(src, mediaSizes, width, height);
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