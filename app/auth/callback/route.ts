// Retired OAuth links never exchange codes or forward query parameters.
export function GET() {
  return new Response(null, {
    status: 303,
    headers: {
      Location: "/auth/login",
      "Cache-Control": "private, no-store",
      "Referrer-Policy": "no-referrer",
    },
  });
}
