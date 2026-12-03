import { useEffect, useState } from 'react';

/**
 * `open`, held back for the first frame after mounting. A dialog loaded on
 * demand mounts already open on the first click, and base-ui skips the
 * entrance of a dialog mounted open, so it opens one frame later and fades in
 * like the later openings.
 */
export function useOpenAfterMount(open: boolean): boolean {
  const [mounted, setMounted] = useState(false);
  useEffect(() => {
    const frame = requestAnimationFrame(() => setMounted(true));
    return () => cancelAnimationFrame(frame);
  }, []);
  return open && mounted;
}
