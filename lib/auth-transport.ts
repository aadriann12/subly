// Match the HTTPS requirement enforced by the Symfony Auth client.
export function validAuthOrigin(value?: string) {
  if (!value) return false;
  try {
    const url = new URL(value);
    return (
      url.protocol === "https:" &&
      (value === url.origin || value === url.origin + "/")
    );
  } catch {
    return false;
  }
}

export const authFetch: typeof fetch = (resource, options) => {
  const timeout = AbortSignal.timeout(12000);
  const signal = options?.signal;
  return fetch(resource, {
    ...options,
    cache: "no-store",
    redirect: "error",
    signal: signal ? AbortSignal.any([signal, timeout]) : timeout,
  });
};
