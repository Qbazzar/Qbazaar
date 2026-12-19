const loading = new Map<string, Promise<void>>();

/** Adds a script tag once per URL; a failed load is forgotten so a later intent can retry. */
export function loadScript(src: string): Promise<void> {
  const existing = loading.get(src);
  if (existing) return existing;

  const promise = new Promise<void>((resolve, reject) => {
    const script = document.createElement('script');
    script.src = src;
    script.async = true;
    script.onload = () => resolve();
    script.onerror = () => {
      loading.delete(src);
      script.remove();
      reject(new Error('social_script_failed'));
    };
    document.head.appendChild(script);
  });
  loading.set(src, promise);
  return promise;
}
